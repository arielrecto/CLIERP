<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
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
     * A draft's validity and notes can still change; the lines and prices stay as quoted.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Quotation $q, array $data): void
    {
        $this->expect($q, [Quotation::DRAFT], 'Only a draft quotation can be changed.');
        $q->update(['valid_until' => $data['valid_until'], 'notes' => $data['notes'] ?? null]);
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
