<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use App\Modules\Purchasing\Models\VendorQuotation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ask several vendors for a price, compare what comes back, and turn the winner into a purchase order. */
class RfqService
{
    public function __construct(private DocumentNumberGenerator $numbers, private OrderService $orders, private ActivityLogger $log) {}

    /** @param  array<string, mixed>  $data */
    public function create(Company $company, User $user, array $data): Rfq
    {
        $vendorIds = array_values(array_unique(array_map('intval', (array) ($data['vendor_ids'] ?? []))));
        if (count($vendorIds) < 1) {
            throw new PurchasingException('Invite at least one vendor.');
        }
        $vendors = Contact::withoutGlobalScopes()->where('company_id', $company->id)->where(['is_vendor' => true, 'is_active' => true])->whereIn('id', $vendorIds)->pluck('id')->all();
        if (count($vendors) !== count($vendorIds)) {
            throw new PurchasingException('Every invited vendor must be an active vendor.');
        }

        $requisitionId = ($data['requisition_id'] ?? null) ? (int) $data['requisition_id'] : null;
        $lines = (array) ($data['lines'] ?? []);
        if ($requisitionId) {
            $pr = Requisition::withoutGlobalScopes()->where('company_id', $company->id)->with('lines')->find($requisitionId);
            if (! $pr || $pr->status !== Requisition::APPROVED) {
                throw new PurchasingException('Only an approved requisition can be sent out for quotation.');
            }
            $lines = $pr->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (string) $l->quantity])->all();
        }
        if ($lines === []) {
            throw new PurchasingException('Add at least one item to quote.');
        }
        foreach ($lines as $i => $l) {
            if (! is_numeric($l['quantity'] ?? null) || (float) $l['quantity'] <= 0) {
                throw new PurchasingException('Line '.($i + 1).': the quantity must be greater than zero.');
            }
        }

        return DB::transaction(function () use ($company, $user, $data, $vendors, $requisitionId, $lines) {
            $rfq = Rfq::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'RFQ'), 'requisition_id' => $requisitionId,
                'reply_by' => $data['reply_by'], 'status' => Rfq::OPEN, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($lines as $l) {
                $rfq->lines()->create(['product_id' => (int) $l['product_id'], 'quantity' => DocumentMath::decimal($l['quantity'])]);
            }
            foreach ($vendors as $vid) {
                $rfq->quotations()->create(['vendor_id' => $vid, 'status' => VendorQuotation::INVITED]);
            }
            $this->log->log('rfq.created', "Created {$rfq->number} for ".count($vendors).' vendors', $rfq, company: $company, userId: $user->id);

            return $rfq;
        });
    }

    /**
     * Records what a vendor offered. Prices are keyed by RFQ line id; every line must be priced.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordQuotation(Rfq $rfq, VendorQuotation $quotation, User $user, array $data): void
    {
        if ($rfq->status !== Rfq::OPEN) {
            throw new PurchasingException('This RFQ is no longer open.');
        }
        if ($quotation->rfq_id !== $rfq->id) {
            throw new PurchasingException('That vendor was not invited to this RFQ.');
        }
        $prices = (array) ($data['prices'] ?? []);
        DB::transaction(function () use ($rfq, $quotation, $data, $prices, $user) {
            $quotation->lines()->delete();
            foreach ($rfq->lines as $line) {
                $p = $prices[$line->id] ?? null;
                if (! is_numeric($p) || (float) $p < 0) {
                    throw new PurchasingException('Enter a price for every item.');
                }
                $quotation->lines()->create(['rfq_line_id' => $line->id, 'unit_price' => DocumentMath::decimal($p)]);
            }
            $quotation->update([
                'status' => VendorQuotation::RECEIVED, 'lead_time_days' => $data['lead_time_days'] ?? null, 'payment_term_id' => $data['payment_term_id'] ?? null,
                'tax_rate' => DocumentMath::decimal($data['tax_rate'] ?? 0), 'notes' => $data['notes'] ?? null,
            ]);
            $this->log->log('rfq.quotation_recorded', "Recorded a quotation on {$rfq->number}", $rfq, userId: $user->id);
        });
    }

    /** The chosen quotation becomes a draft purchase order at the quoted prices. */
    public function award(Rfq $rfq, VendorQuotation $quotation, Company $company, User $user): PurchaseOrder
    {
        if ($rfq->status !== Rfq::OPEN) {
            throw new PurchasingException('This RFQ is no longer open.');
        }
        if ($quotation->rfq_id !== $rfq->id || $quotation->status !== VendorQuotation::RECEIVED) {
            throw new PurchasingException('Only a quotation that has been received can be awarded.');
        }
        $quotation->load('lines');
        $price = $quotation->lines->keyBy('rfq_line_id');

        return DB::transaction(function () use ($rfq, $quotation, $company, $user, $price) {
            $po = $this->orders->create($company, $user, [
                'vendor_id' => $quotation->vendor_id, 'order_date' => CarbonImmutable::now($company->timezone)->toDateString(),
                'payment_term_id' => $quotation->payment_term_id, 'requisition_id' => $rfq->requisition_id, 'notes' => "From {$rfq->number}",
                'expected_date' => $quotation->lead_time_days ? CarbonImmutable::now($company->timezone)->addDays($quotation->lead_time_days)->toDateString() : null,
                'lines' => $rfq->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (string) $l->quantity, 'unit_price' => (string) $price[$l->id]->unit_price, 'tax_rate' => (string) $quotation->tax_rate])->all(),
            ]);
            $quotation->update(['status' => VendorQuotation::AWARDED]);
            $rfq->quotations()->whereKeyNot($quotation->id)->update(['status' => VendorQuotation::DECLINED]);
            $rfq->update(['status' => Rfq::AWARDED, 'purchase_order_id' => $po->id]);
            if ($rfq->requisition_id) {
                Requisition::withoutGlobalScopes()->whereKey($rfq->requisition_id)->where('status', Requisition::APPROVED)->update(['status' => Requisition::CONVERTED]);
            }
            $this->log->log('rfq.awarded', "{$rfq->number} awarded; created {$po->number}", $rfq, userId: $user->id);

            return $po;
        });
    }

    /**
     * While an RFQ is open, its reply-by date and notes can change; the items and invited vendors stay as sent.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Rfq $rfq, User $user, array $data): void
    {
        if ($rfq->status !== Rfq::OPEN) {
            throw new PurchasingException('This RFQ is no longer open.');
        }
        $rfq->update(['reply_by' => $data['reply_by'], 'notes' => $data['notes'] ?? null]);
        $this->log->log('rfq.updated', "Updated {$rfq->number}", $rfq, userId: $user->id);
    }

    public function close(Rfq $rfq, User $user): void
    {
        if ($rfq->status !== Rfq::OPEN) {
            throw new PurchasingException('This RFQ is no longer open.');
        }
        $rfq->update(['status' => Rfq::CLOSED]);
        $this->log->log('rfq.closed', "Closed {$rfq->number} without an award", $rfq, userId: $user->id);
    }

    /**
     * What a vendor would charge for the whole RFQ, before VAT.
     *
     * @return numeric-string
     */
    public function total(Rfq $rfq, VendorQuotation $quotation): string
    {
        $qty = $rfq->lines->keyBy('id');
        $sum = '0.00';
        foreach ($quotation->lines as $l) {
            $line = $qty->get($l->rfq_line_id);
            if ($line) {
                $sum = bcadd($sum, DocumentMath::line($line->quantity, $l->unit_price, '0')['amount'], 2);
            }
        }

        return $sum;
    }

    /** The cheapest of the quotations received so far, once there are at least two to compare. */
    public function lowestId(Rfq $rfq): ?int
    {
        $received = $rfq->quotations->where('status', '!=', VendorQuotation::INVITED);
        if ($received->count() < 2) {
            return null;
        }
        $bestId = null;
        $best = null;
        foreach ($received as $q) {
            $t = $this->total($rfq, $q);
            if ($best === null || bccomp($t, $best, 2) < 0) {
                $best = $t;
                $bestId = $q->id;
            }
        }

        return $bestId;
    }
}
