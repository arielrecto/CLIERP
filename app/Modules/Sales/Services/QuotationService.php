<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Support\LineSummary;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Support\Facades\DB;

class QuotationService
{
    public function __construct(private SalesLineBuilder $lines, private DocumentNumberGenerator $numbers, private ActivityLogger $log, private OrderService $orders) {}

    /** @param  array<string, mixed>  $data */
    public function create(Company $company, User $user, array $data): Quotation
    {
        $customer = $this->customer($company, (int) $data['contact_id']);
        if ((string) $data['valid_until'] < (string) $data['quote_date']) {
            throw new SalesException('The quotation cannot expire before it is made.');
        }
        $rows = $this->lines->build($company, (array) $data['lines'], $customer->id, (string) $data['quote_date']);

        return DB::transaction(function () use ($company, $user, $data, $customer, $rows) {
            $q = Quotation::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'QT'), 'contact_id' => $customer->id,
                'quote_date' => $data['quote_date'], 'valid_until' => $data['valid_until'], 'status' => Quotation::DRAFT,
                ...SalesMath::totals($rows), 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $q->lines()->create($r);
            }
            $this->log->log('quotation.created', "Created {$q->number} for {$customer->name}", $q, company: $company, userId: $user->id);

            return $q;
        });
    }

    /**
     * A draft can still change in full: customer, dates, notes and its item lines, re-priced by the price rules.
     * Sending no lines keeps them.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Quotation $q, array $data): void
    {
        $this->expect($q, [Quotation::DRAFT], 'Only a draft quotation can be changed.');
        $company = Company::findOrFail($q->company_id);
        $customerId = isset($data['contact_id']) ? $this->customer($company, (int) $data['contact_id'])->id : $q->contact_id;
        $date = (string) ($data['quote_date'] ?? $q->quote_date->toDateString());
        if ((string) $data['valid_until'] < $date) {
            throw new SalesException('The quotation cannot expire before it is made.');
        }
        $rows = isset($data['lines']) ? $this->lines->build($company, (array) $data['lines'], $customerId, $date) : null;

        DB::transaction(function () use ($q, $data, $customerId, $date, $rows) {
            $header = ['contact_id' => $customerId, 'quote_date' => $date, 'valid_until' => $data['valid_until'], 'notes' => $data['notes'] ?? null];
            if ($rows !== null) {
                $before = LineSummary::of($q->lines()->with('product:id,sku')->get());
                $q->lines()->delete();
                foreach ($rows as $r) {
                    $q->lines()->create($r);
                }
                $header += SalesMath::totals($rows);
                $this->log->itemsChanged($q, $before, LineSummary::of($q->lines()->with('product:id,sku')->get()));
            }
            $q->update($header);
        });
    }

    public function send(Quotation $q): void
    {
        $this->expect($q, [Quotation::DRAFT], 'Only a draft can be sent.');
        $q->update(['status' => Quotation::SENT]);
    }

    public function accept(Quotation $q): void
    {
        $this->expect($q, [Quotation::SENT], 'Only a sent quotation can be accepted.');
        if ($q->valid_until->isPast() && ! $q->valid_until->isToday()) {
            throw new SalesException("{$q->number} has expired. Make a new quotation.");
        }
        $q->update(['status' => Quotation::ACCEPTED]);
    }

    public function decline(Quotation $q): void
    {
        $this->expect($q, [Quotation::DRAFT, Quotation::SENT], 'This quotation can no longer be declined.');
        $q->update(['status' => Quotation::DECLINED]);
    }

    public function reopenBlocker(Quotation $q): ?string
    {
        return $q->status === Quotation::CONVERTED ? 'It became a sales order. Cancel that order and make a new quotation instead.' : null;
    }

    public function reopen(Quotation $q): void
    {
        $q->update(['status' => Quotation::DRAFT]);
    }

    /** An accepted quotation becomes a draft sales order with the same lines and prices. */
    public function convert(Company $company, User $user, Quotation $q, ?int $warehouseId): SalesOrder
    {
        $this->expect($q, [Quotation::ACCEPTED], 'Only an accepted quotation can become an order.');

        return DB::transaction(function () use ($company, $user, $q, $warehouseId) {
            $rows = [];
            foreach ($q->lines as $l) {
                $rows[] = [
                    'product_id' => $l->product_id, 'quantity' => $this->n($l->quantity), 'free_quantity' => $this->n($l->free_quantity), 'unit_id' => $l->unit_id, 'factor' => $this->n($l->factor),
                    'unit_price' => $this->n($l->unit_price), 'tax_rate' => $this->n($l->tax_rate), 'amount' => $this->n($l->amount, 2), 'tax' => $this->n($l->tax, 2), 'rule_name' => $l->rule_name,
                ];
            }
            $order = $this->orders->createFromRows($company, $user, $q->customer ?? throw new SalesException('The customer is missing.'), [
                'order_date' => now($company->timezone)->toDateString(), 'delivery_date' => null, 'warehouse_id' => $warehouseId, 'delivery_address' => null, 'notes' => $q->notes, 'quotation_id' => $q->id,
            ], $rows);
            $q->update(['status' => Quotation::CONVERTED]);

            return $order;
        });
    }

    /** @return numeric-string */
    private function n(mixed $v, int $scale = 4): string
    {
        return SalesMath::decimal($v, $scale);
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
    private function expect(Quotation $q, array $statuses, string $message): void
    {
        if (! in_array($q->status, $statuses, true)) {
            throw new SalesException($message);
        }
    }
}
