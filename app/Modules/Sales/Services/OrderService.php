<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Contracts\StockAvailability;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Events\GoodsDelivered;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Support\LineSummary;
use App\Modules\Sales\Models\CustomerProfile;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Draft → approved (stock and credit are set aside) → partially delivered → delivered, or cancelled.
 * Deliveries go through Logistics when it is on; without it, stock can be handed over straight from the order.
 */
class OrderService
{
    public const SOURCE = 'sales_order';

    public function __construct(
        private SalesLineBuilder $lines, private DocumentNumberGenerator $numbers, private ActivityLogger $log,
        private StockAvailability $stock, private WarehouseDirectory $warehouses, private DeliveryRequests $deliveries,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(Company $company, User $user, array $data): SalesOrder
    {
        $customer = $this->customer($company, (int) $data['contact_id']);
        $rows = $this->lines->build($company, (array) $data['lines'], $customer->id, (string) $data['order_date']);

        return $this->createFromRows($company, $user, $customer, $data, $rows);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, quantity: numeric-string, free_quantity: numeric-string, unit_id: int|null, factor: numeric-string, unit_price: numeric-string, tax_rate: numeric-string, amount: numeric-string, tax: numeric-string, rule_name: string|null}>  $rows
     */
    public function createFromRows(Company $company, User $user, Contact $customer, array $data, array $rows): SalesOrder
    {
        $warehouseId = isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
        if ($warehouseId !== null && ! collect($this->warehouses->active($company))->contains('id', $warehouseId)) {
            throw new SalesException('Choose a warehouse that is in use.');
        }

        return DB::transaction(function () use ($company, $user, $customer, $data, $rows, $warehouseId) {
            $order = SalesOrder::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'SO'), 'contact_id' => $customer->id, 'salesperson_id' => $data['salesperson_id'] ?? null,
                'quotation_id' => $data['quotation_id'] ?? null, 'order_date' => $data['order_date'], 'delivery_date' => $data['delivery_date'] ?? null,
                'warehouse_id' => $warehouseId, 'status' => SalesOrder::DRAFT, 'delivery_address' => $data['delivery_address'] ?? null,
                ...SalesMath::totals($rows), 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $order->lines()->create($r + ['delivered_quantity' => '0']);
            }
            $this->log->log('sales_order.created', "Created {$order->number} for {$customer->name}", $order, company: $company, userId: $user->id);

            return $order;
        });
    }

    /**
     * A draft can still change in full: customer, dates, delivery details and its item lines, re-priced by the
     * price rules. Sending no lines keeps them. Once approved, stock and credit are set aside against them.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SalesOrder $order, array $data): void
    {
        $this->expect($order, [SalesOrder::DRAFT], 'Only a draft order can be changed.');
        $company = Company::findOrFail($order->company_id);
        $customerId = isset($data['contact_id']) ? $this->customer($company, (int) $data['contact_id'])->id : $order->contact_id;
        $date = (string) ($data['order_date'] ?? $order->order_date->toDateString());
        $rows = isset($data['lines']) ? $this->lines->build($company, (array) $data['lines'], $customerId, $date) : null;
        $warehouseId = (int) ($data['warehouse_id'] ?? 0) ?: $order->warehouse_id;
        if ($warehouseId !== null && $warehouseId !== $order->warehouse_id && ! collect($this->warehouses->active($company))->contains('id', $warehouseId)) {
            throw new SalesException('Choose a warehouse that is in use.');
        }

        DB::transaction(function () use ($order, $data, $customerId, $date, $rows, $warehouseId) {
            $header = [
                'contact_id' => $customerId, 'order_date' => $date,
                'salesperson_id' => (int) ($data['salesperson_id'] ?? 0) ?: null, 'delivery_date' => $data['delivery_date'] ?? null,
                'warehouse_id' => $warehouseId, 'delivery_address' => $data['delivery_address'] ?? null, 'notes' => $data['notes'] ?? null,
            ];
            if ($rows !== null) {
                $before = LineSummary::of($order->lines()->with('product:id,sku')->get());
                $order->lines()->delete();
                foreach ($rows as $r) {
                    $order->lines()->create($r + ['delivered_quantity' => '0']);
                }
                $header += SalesMath::totals($rows);
                $this->log->itemsChanged($order, $before, LineSummary::of($order->lines()->with('product:id,sku')->get()));
            }
            $order->update($header);
        });
    }

    public function approve(Company $company, User $user, SalesOrder $order): void
    {
        $this->expect($order, [SalesOrder::DRAFT], 'Only a draft can be approved.');
        $customer = $this->customer($company, $order->contact_id);
        $this->checkCredit($company, $customer, $order);
        $stocked = $this->stockedNeeds($order);

        if ($stocked !== [] && $this->warehouses->enabledFor($company)) {
            if ($order->warehouse_id === null) {
                throw new SalesException('Choose the warehouse the goods will leave from.');
            }
            foreach ($stocked as $productId => $need) {
                $available = $this->stock->available($company, $productId, $order->warehouse_id);
                if (bccomp($available, $need, 4) < 0) {
                    $name = $order->lines->firstWhere('product_id', $productId)->product->name ?? 'An item';
                    throw new SalesException("{$name}: only ".rtrim(rtrim($available, '0'), '.').' available to promise, but the order needs '.rtrim(rtrim($need, '0'), '.').'.');
                }
            }
        }
        $order->update(['status' => $stocked === [] ? SalesOrder::DELIVERED : SalesOrder::APPROVED, 'approved_by' => $user->id, 'approved_at' => now()]);
        $this->log->log('sales_order.approved', "Approved {$order->number}", $order, userId: $user->id);
    }

    public function cancel(Company $company, SalesOrder $order): void
    {
        $this->expect($order, [SalesOrder::DRAFT, SalesOrder::APPROVED], 'This order can no longer be cancelled.');
        if ($order->lines->contains(fn (SalesOrderLine $l) => bccomp(SalesMath::decimal($l->delivered_quantity), '0', 4) > 0)) {
            throw new SalesException('Part of this order has been delivered, so it cannot be cancelled.');
        }
        if ($this->deliveries->open($company, self::SOURCE, $order->id) !== []) {
            throw new SalesException('A delivery is still open for this order. Cancel it in Logistics first.');
        }
        $order->update(['status' => SalesOrder::CANCELLED]);
    }

    /** Why the order cannot be deleted, or null when it can: one made from a quotation is cancelled instead, so the quotation stays explained. */
    public function deleteBlocker(SalesOrder $order): ?string
    {
        if ($order->status !== SalesOrder::DRAFT) {
            return 'Only a draft order can be deleted. Cancel it instead.';
        }

        return $order->quotation_id ? "{$order->number} came from a quotation. Cancel it instead." : null;
    }

    /** Why an approved or cancelled order cannot go back to draft, or null when it can. */
    public function reopenBlocker(Company $company, SalesOrder $order): ?string
    {
        if ($order->lines->contains(fn (SalesOrderLine $l) => bccomp(SalesMath::decimal($l->delivered_quantity), '0', 4) > 0)) {
            return 'Goods were delivered on this order.';
        }
        if (SalesInvoice::query()->where('sales_order_id', $order->id)->exists()) {
            return 'An invoice was made from this order.';
        }

        return $this->deliveries->open($company, self::SOURCE, $order->id) !== [] ? 'A delivery is still open for this order. Cancel it in Logistics first.' : null;
    }

    public function reopen(SalesOrder $order): void
    {
        $order->update(['status' => SalesOrder::DRAFT, 'approved_by' => null, 'approved_at' => null]);
    }

    /**
     * Puts what is still to be delivered on the delivery list in Logistics.
     *
     * @return string the delivery receipt number
     */
    public function sendToLogistics(Company $company, User $user, SalesOrder $order): string
    {
        $this->expect($order, SalesOrder::OPEN, 'Approve the order before it can be delivered.');
        if (! $this->deliveries->enabledFor($company)) {
            throw new SalesException('Logistics is not switched on. Use Deliver now instead.');
        }
        $lines = $this->remaining($company, $order, true);
        if ($lines === []) {
            throw new SalesException('Everything on this order is already delivered or on a delivery.');
        }
        $contact = $this->customer($company, $order->contact_id);
        $contact->loadMissing('addresses', 'parent.addresses');
        $address = $contact->addressFor('delivery');
        $text = $order->delivery_address ?: ($address ? trim(implode(', ', array_filter([$address->line1, $address->city, $address->province]))) : '');
        if ($text === '') {
            throw new SalesException('Add a delivery address to the order or to the customer.');
        }

        return $this->deliveries->request($company, $user, [
            'customer_name' => $contact->name, 'address' => $text, 'phone' => $contact->phone, 'reference' => $order->number,
            'warehouse_id' => $order->warehouse_id ?? throw new SalesException('Choose a warehouse on the order first.'),
            'scheduled_for' => ($order->delivery_date ?? CarbonImmutable::now($company->timezone))->toDateString(), 'notes' => null,
        ], $lines, self::SOURCE, $order->id);
    }

    /** Hands over everything still owed straight from the order, when there is no Logistics module to do it. */
    public function deliverNow(Company $company, User $user, SalesOrder $order): string
    {
        $this->expect($order, SalesOrder::OPEN, 'Approve the order before it can be delivered.');
        if ($this->deliveries->enabledFor($company)) {
            throw new SalesException('Deliveries are handled in Logistics. Use Send to Logistics.');
        }
        $lines = $this->remaining($company, $order, false);
        if ($lines === []) {
            throw new SalesException('Everything on this order is already delivered.');
        }
        $warehouseId = $order->warehouse_id ?? throw new SalesException('Choose a warehouse on the order first.');

        return DB::transaction(function () use ($company, $user, $order, $lines, $warehouseId) {
            $date = CarbonImmutable::now($company->timezone);
            $number = $this->numbers->next($company, 'DR', $date);
            foreach ($lines as $line) {
                event(new GoodsDelivered($company->id, $line['product_id'], $warehouseId, $line['quantity'], $date, $number, "{$number}:{$line['product_id']}", $user->id, self::SOURCE, $order->id));
            }

            return $number;
        });
    }

    /**
     * Called when stock for this order has left the warehouse.
     *
     * @param  numeric-string  $quantity  base units
     */
    public function recordDelivered(SalesOrder $order, int $productId, string $quantity): void
    {
        $line = $order->lines()->where('product_id', $productId)->first();
        if ($line) {
            $line->update(['delivered_quantity' => bcadd(SalesMath::decimal($line->delivered_quantity), $quantity, 4)]);
        }
        $order->load('lines.product');
        $stocked = $order->lines->filter(fn (SalesOrderLine $l): bool => $l->product !== null && $l->product->is_stocked);
        $done = $stocked->every(fn (SalesOrderLine $l) => bccomp(SalesMath::decimal($l->delivered_quantity), $l->baseQuantity(), 4) >= 0);
        $order->update(['status' => $done ? SalesOrder::DELIVERED : SalesOrder::PARTIALLY_DELIVERED]);
    }

    /**
     * What is still owed per product, in base units, less (optionally) what is already on an open delivery.
     *
     * @return list<array{product_id: int, quantity: numeric-string}>
     */
    private function remaining(Company $company, SalesOrder $order, bool $lessOpen): array
    {
        $open = $lessOpen ? $this->deliveries->open($company, self::SOURCE, $order->id) : [];
        $out = [];
        foreach ($this->stockedNeeds($order) as $productId => $need) {
            $left = bcsub(bcsub($need, $this->delivered($order, $productId), 4), $open[$productId] ?? '0', 4);
            if (bccomp($left, '0', 4) > 0) {
                $out[] = ['product_id' => $productId, 'quantity' => $left];
            }
        }

        return $out;
    }

    /** @return numeric-string */
    private function delivered(SalesOrder $order, int $productId): string
    {
        $sum = '0';
        foreach ($order->lines->where('product_id', $productId) as $l) {
            $sum = bcadd($sum, SalesMath::decimal($l->delivered_quantity), 4);
        }

        return $sum;
    }

    /**
     * Stocked items on the order and how much of each must be handed over, in base units.
     *
     * @return array<int, numeric-string>
     */
    private function stockedNeeds(SalesOrder $order): array
    {
        $order->loadMissing('lines.product');
        $need = [];
        foreach ($order->lines as $l) {
            if ($l->product?->is_stocked) {
                $need[$l->product_id] = bcadd($need[$l->product_id] ?? '0', $l->baseQuantity(), 4);
            }
        }

        return $need;
    }

    /** Credit: refused when on hold, or when open orders plus this one pass the customer's limit. */
    private function checkCredit(Company $company, Contact $customer, SalesOrder $order): void
    {
        $profile = CustomerProfile::withoutGlobalScopes()->where(['company_id' => $company->id, 'contact_id' => $customer->id])->first();
        if ($profile?->credit_hold) {
            throw new SalesException("{$customer->name} is on credit hold".($profile->hold_reason ? ": {$profile->hold_reason}" : '').'.');
        }
        $limit = SalesMath::decimal($customer->credit_limit, 2);
        if (bccomp($limit, '0', 2) > 0) {
            $open = SalesMath::decimal(SalesOrder::withoutGlobalScopes()->where(['company_id' => $company->id, 'contact_id' => $customer->id])->whereIn('status', SalesOrder::OPEN)->sum('total'), 2);
            if (bccomp(bcadd($open, (string) $order->total, 2), $limit, 2) > 0) {
                throw new SalesException("This order would take {$customer->name} over its credit limit of ₱".number_format((float) $limit, 2).' (open orders ₱'.number_format((float) $open, 2).').');
            }
        }
    }

    private function customer(Company $company, int $id): Contact
    {
        $c = Contact::withoutGlobalScopes()->where('company_id', $company->id)->find($id);
        if (! $c || ! $c->is_customer || ! $c->is_active) {
            throw new SalesException('Choose an active customer.');
        }

        return $c;
    }

    /** @param  list<string>  $statuses */
    private function expect(SalesOrder $order, array $statuses, string $message): void
    {
        if (! in_array($order->status, $statuses, true)) {
            throw new SalesException($message);
        }
    }
}
