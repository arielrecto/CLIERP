<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Support\LineSummary;
use App\Modules\Products\Models\Product;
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
            // The requisition is an optional link; its items are the starting point, and what was sent (maybe edited) wins.
            if ($lines === []) {
                $lines = $pr->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (string) $l->quantity, 'unit_id' => $l->unit_id])->all();
            }
        }
        $lines = $this->checkedLines($company->id, $lines);

        return DB::transaction(function () use ($company, $user, $data, $vendors, $requisitionId, $lines) {
            $rfq = Rfq::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'RFQ'), 'requisition_id' => $requisitionId,
                'reply_by' => $data['reply_by'], 'status' => Rfq::OPEN, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($lines as $l) {
                $rfq->lines()->create($l);
            }
            foreach ($vendors as $vid) {
                $rfq->quotations()->create(['vendor_id' => $vid, 'status' => VendorQuotation::INVITED]);
            }
            $this->log->log('rfq.created', "Created {$rfq->number} for ".count($vendors).(count($vendors) === 1 ? ' vendor' : ' vendors'), $rfq, company: $company, userId: $user->id);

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
            $this->log->log('rfq.quotation_recorded', "Recorded {$quotation->vendor?->name}'s quotation on {$rfq->number}", $rfq, userId: $user->id);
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
                'lines' => $rfq->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (string) $l->quantity, 'unit_id' => $l->unit_id, 'unit_price' => (string) $price[$l->id]->unit_price, 'tax_rate' => (string) $quotation->tax_rate])->all(),
            ]);
            $quotation->update(['status' => VendorQuotation::AWARDED]);
            // Only vendors who answered are declined; one who never quoted stays as invited, so it never counts as a quote.
            $rfq->quotations()->whereKeyNot($quotation->id)->where('status', VendorQuotation::RECEIVED)->update(['status' => VendorQuotation::DECLINED]);
            $rfq->update(['status' => Rfq::AWARDED, 'purchase_order_id' => $po->id]);
            if ($rfq->requisition_id) {
                Requisition::withoutGlobalScopes()->whereKey($rfq->requisition_id)->where('status', Requisition::APPROVED)->update(['status' => Requisition::CONVERTED]);
            }
            $this->log->log('rfq.awarded', "{$rfq->number} awarded; created {$po->number}", $rfq, userId: $user->id);

            return $po;
        });
    }

    /**
     * An open RFQ can still change: reply-by date, notes, who is invited and, until a vendor has quoted, its items.
     * A vendor who already quoted stays invited. Sending no lines or vendors keeps them as they are.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Rfq $rfq, User $user, array $data): void
    {
        if ($rfq->status !== Rfq::OPEN) {
            throw new PurchasingException('This RFQ is no longer open.');
        }
        $rfq->load(['quotations.vendor:id,name', 'lines.product:id,sku', 'lines.unit:id,abbreviation']);
        $quoted = $rfq->quotations->where('status', '!=', VendorQuotation::INVITED);
        $lines = isset($data['lines']) ? $this->checkedLines($rfq->company_id, (array) $data['lines']) : null;
        $same = $lines !== null && $this->sameLines($rfq, $lines);
        if ($lines !== null && ! $same && $quoted->isNotEmpty()) {
            throw new PurchasingException('A vendor has already quoted, so the items can no longer change.');
        }
        $vendorIds = isset($data['vendor_ids']) ? array_values(array_unique(array_map('intval', (array) $data['vendor_ids']))) : null;
        if ($vendorIds !== null) {
            if ($vendorIds === []) {
                throw new PurchasingException('Invite at least one vendor.');
            }
            if ($quoted->pluck('vendor_id')->diff($vendorIds)->isNotEmpty()) {
                throw new PurchasingException('A vendor who has quoted cannot be uninvited.');
            }
            // Newly invited vendors must be active vendors; those already invited stay as they are.
            $added = array_values(array_diff($vendorIds, $rfq->quotations->pluck('vendor_id')->all()));
            $valid = Contact::withoutGlobalScopes()->where('company_id', $rfq->company_id)->where(['is_vendor' => true, 'is_active' => true])->whereIn('id', $added)->count();
            if ($valid !== count($added)) {
                throw new PurchasingException('Every invited vendor must be an active vendor.');
            }
        }

        DB::transaction(function () use ($rfq, $data, $lines, $same, $vendorIds) {
            $rfq->update(['reply_by' => $data['reply_by'], 'notes' => $data['notes'] ?? null]);
            if ($lines !== null && ! $same) {
                $before = LineSummary::of($rfq->lines);
                $rfq->lines()->delete();
                foreach ($lines as $l) {
                    $rfq->lines()->create($l);
                }
                $this->log->itemsChanged($rfq, $before, LineSummary::of($rfq->lines()->with('product:id,sku', 'unit:id,abbreviation')->get()));
            }
            if ($vendorIds !== null) {
                $before = $rfq->quotations->map(fn (VendorQuotation $q) => (string) $q->vendor?->name)->sort()->values()->all();
                $rfq->quotations()->where('status', VendorQuotation::INVITED)->whereNotIn('vendor_id', $vendorIds)->delete();
                foreach (array_diff($vendorIds, $rfq->quotations->pluck('vendor_id')->all()) as $vid) {
                    $rfq->quotations()->create(['vendor_id' => $vid, 'status' => VendorQuotation::INVITED]);
                }
                $after = $rfq->quotations()->with('vendor:id,name')->get()->map(fn (VendorQuotation $q) => (string) $q->vendor?->name)->sort()->values()->all();
                $this->log->itemsChanged($rfq, array_values($before), array_values($after), 'vendors invited');
            }
        });
    }

    /**
     * Each line checked: an item that can be bought, a quantity, and one of the item's units (its purchase unit
     * when none is picked).
     *
     * @param  array<int, mixed>  $lines
     * @return list<array{product_id: int, quantity: numeric-string, unit_id: int, factor: numeric-string}>
     */
    private function checkedLines(int $companyId, array $lines): array
    {
        if ($lines === []) {
            throw new PurchasingException('Add at least one item to quote.');
        }
        $ids = array_map(fn ($l) => is_array($l) ? (int) ($l['product_id'] ?? 0) : 0, $lines);
        $products = Product::withoutGlobalScopes()->with(['baseUnit', 'purchaseUnit', 'salesUnit'])->where(['company_id' => $companyId, 'can_buy' => true])->whereIn('id', $ids)->get()->keyBy('id');
        $rows = [];
        foreach (array_values($lines) as $i => $l) {
            $l = is_array($l) ? $l : [];
            $n = $i + 1;
            if (! is_numeric($l['quantity'] ?? null) || (float) $l['quantity'] <= 0) {
                throw new PurchasingException("Line {$n}: the quantity must be greater than zero.");
            }
            $product = $products->get((int) ($l['product_id'] ?? 0)) ?? throw new PurchasingException("Line {$n}: choose an item that can be bought.");
            $unitId = is_numeric($l['unit_id'] ?? null) ? (int) $l['unit_id'] : $product->purchaseUnitId();
            $factor = $product->factorFor($unitId) ?? throw new PurchasingException("Line {$n}: {$product->sku} is not bought in that unit. Pick one of its units.");
            $rows[] = ['product_id' => $product->id, 'quantity' => DocumentMath::decimal($l['quantity']), 'unit_id' => $unitId, 'factor' => $factor];
        }

        return $rows;
    }

    /**
     * Whether the checked lines are the RFQ's lines as they stand (same items, quantities and units, in order).
     *
     * @param  list<array{product_id: int, quantity: numeric-string, unit_id: int, factor: numeric-string}>  $lines
     */
    private function sameLines(Rfq $rfq, array $lines): bool
    {
        $now = $rfq->lines->values();
        if ($now->count() !== count($lines)) {
            return false;
        }
        foreach ($lines as $i => $l) {
            $line = $now[$i];
            if ($line->product_id !== $l['product_id'] || bccomp((string) $line->quantity, $l['quantity'], 4) !== 0 || ($line->unit_id ?? $l['unit_id']) !== $l['unit_id']) {
                return false;
            }
        }

        return true;
    }

    public function close(Rfq $rfq, User $user): void
    {
        if ($rfq->status !== Rfq::OPEN) {
            throw new PurchasingException('This RFQ is no longer open.');
        }
        $rfq->update(['status' => Rfq::CLOSED]);
        $this->log->log('rfq.closed', "Closed {$rfq->number} without an award", $rfq, userId: $user->id);
    }

    /** Why the RFQ cannot be deleted, or null when it can: only an open RFQ no vendor has answered yet can go. */
    public function deleteBlocker(Rfq $rfq): ?string
    {
        if ($rfq->status !== Rfq::OPEN) {
            return 'Only an open RFQ can be deleted.';
        }
        if ($rfq->quotations()->where('status', '!=', VendorQuotation::INVITED)->exists()) {
            return "A vendor has already quoted on {$rfq->number}. Close it instead.";
        }

        return null;
    }

    /** Why a closed or awarded RFQ cannot take quotations again, or null when it can. */
    public function reopenBlocker(Rfq $rfq): ?string
    {
        $po = $rfq->purchase_order_id ? PurchaseOrder::query()->find($rfq->purchase_order_id) : null;
        if ($po !== null && $po->status !== PurchaseOrder::CANCELLED) {
            return "It became {$po->number}. Cancel or delete that order first.";
        }

        return null;
    }

    /** Open again: quotes given count again, the award is undone and its requisition is back to approved. */
    public function reopen(Rfq $rfq): void
    {
        foreach ($rfq->quotations()->with('lines')->get() as $q) {
            $q->update(['status' => $q->lines->isNotEmpty() ? VendorQuotation::RECEIVED : VendorQuotation::INVITED]);
        }
        $rfq->update(['status' => Rfq::OPEN, 'purchase_order_id' => null]);
        if ($rfq->requisition_id && ! PurchaseOrder::query()->where('requisition_id', $rfq->requisition_id)->where('status', '!=', PurchaseOrder::CANCELLED)->exists()) {
            Requisition::query()->whereKey($rfq->requisition_id)->where('status', Requisition::CONVERTED)->update(['status' => Requisition::APPROVED]);
        }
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
        $received = $rfq->quotations->filter(fn (VendorQuotation $q) => $q->hasQuoted());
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
