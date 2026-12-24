<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Support\LineSummary;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Rfq;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private LineBuilder $lines, private DocumentNumberGenerator $numbers, private ApprovalPolicy $policy, private ActivityLogger $log) {}

    /** @param  array<string, mixed>  $data */
    public function create(Company $company, User $user, array $data): PurchaseOrder
    {
        $vendor = Contact::withoutGlobalScopes()->where('company_id', $company->id)->find((int) $data['vendor_id']);
        if (! $vendor || ! $vendor->is_vendor || ! $vendor->is_active) {
            throw new PurchasingException('Choose an active vendor.');
        }
        $rows = $this->lines->build($company, (array) $data['lines'], true, $vendor->id, (string) $data['order_date']);

        return DB::transaction(function () use ($company, $user, $data, $vendor, $rows) {
            $subtotal = array_reduce($rows, fn (string $s, array $r) => bcadd($s, $r['amount'], 2), '0.00');
            $tax = array_reduce($rows, fn (string $s, array $r) => bcadd($s, $r['tax'], 2), '0.00');
            $po = PurchaseOrder::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'PO'), 'vendor_id' => $vendor->id,
                'requisition_id' => isset($data['requisition_id']) ? (int) $data['requisition_id'] : null,
                // Terms fill in from the vendor; a different choice on the document affects this document only.
                'payment_term_id' => (int) ($data['payment_term_id'] ?? 0) ?: $vendor->payment_term_id,
                'order_date' => $data['order_date'], 'expected_date' => $data['expected_date'] ?? null, 'status' => PurchaseOrder::DRAFT,
                'subtotal' => $subtotal, 'tax_total' => $tax, 'total' => bcadd($subtotal, $tax, 2), 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $po->lines()->create($r);
            }
            $this->log->log('purchase_order.created', "Created {$po->number} for {$vendor->name}", $po, company: $company, userId: $user->id);

            return $po;
        });
    }

    /**
     * A draft can still change in full: vendor, dates, terms, notes and its item lines. Sending no lines keeps
     * them as they are; sending lines replaces them and the totals follow.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $po, User $user, array $data): void
    {
        $this->expect($po, [PurchaseOrder::DRAFT], 'edited');
        $company = Company::findOrFail($po->company_id);
        $vendorId = isset($data['vendor_id']) ? (int) $data['vendor_id'] : $po->vendor_id;
        if ($vendorId !== $po->vendor_id) {
            $vendor = Contact::withoutGlobalScopes()->where('company_id', $company->id)->find($vendorId);
            if (! $vendor || ! $vendor->is_vendor || ! $vendor->is_active) {
                throw new PurchasingException('Choose an active vendor.');
            }
        }
        $date = (string) ($data['order_date'] ?? $po->order_date->toDateString());
        $rows = isset($data['lines']) ? $this->lines->build($company, (array) $data['lines'], true, $vendorId, $date) : null;

        DB::transaction(function () use ($po, $data, $vendorId, $date, $rows) {
            $header = [
                'vendor_id' => $vendorId, 'order_date' => $date, 'expected_date' => $data['expected_date'] ?? null,
                'payment_term_id' => (int) ($data['payment_term_id'] ?? 0) ?: null, 'notes' => $data['notes'] ?? null,
            ];
            if ($rows !== null) {
                $before = LineSummary::of($po->lines()->with('product:id,sku')->get());
                $po->lines()->delete();
                foreach ($rows as $r) {
                    $po->lines()->create($r);
                }
                $subtotal = array_reduce($rows, fn (string $s, array $r) => bcadd($s, $r['amount'], 2), '0.00');
                $tax = array_reduce($rows, fn (string $s, array $r) => bcadd($s, $r['tax'], 2), '0.00');
                $header += ['subtotal' => $subtotal, 'tax_total' => $tax, 'total' => bcadd($subtotal, $tax, 2)];
                $this->log->itemsChanged($po, $before, LineSummary::of($po->lines()->with('product:id,sku')->get()));
            }
            $po->update($header);
        });
    }

    public function submit(PurchaseOrder $po, User $user): void
    {
        $this->expect($po, [PurchaseOrder::DRAFT], 'submitted');
        $po->update(['status' => PurchaseOrder::FOR_APPROVAL]);
        $this->log->log('purchase_order.submitted', "Submitted {$po->number} for approval", $po, userId: $user->id);
    }

    public function approve(PurchaseOrder $po, Company $company, User $user, ?string $note = null): void
    {
        $this->expect($po, [PurchaseOrder::FOR_APPROVAL], 'approved');
        if (! $this->policy->canApprove($user, $company, (string) $po->total)) {
            throw new PurchasingException('This amount needs approval by: '.($this->policy->requiredRule($company, (string) $po->total)->label ?? 'an approver').'.');
        }
        $po->update(['status' => PurchaseOrder::APPROVED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->log->log('purchase_order.approved', "Approved {$po->number}", $po, userId: $user->id);
    }

    public function reject(PurchaseOrder $po, Company $company, User $user, string $note): void
    {
        $this->expect($po, [PurchaseOrder::FOR_APPROVAL], 'rejected');
        if (! $this->policy->canApprove($user, $company, (string) $po->total)) {
            throw new PurchasingException('You cannot decide an order of this amount.');
        }
        $po->update(['status' => PurchaseOrder::REJECTED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->log->log('purchase_order.rejected', "Rejected {$po->number}", $po, userId: $user->id);
    }

    /** Cancelling is allowed until goods arrive; after that the order is closed by receiving or returning. */
    public function cancel(PurchaseOrder $po, User $user): void
    {
        $this->expect($po, [PurchaseOrder::DRAFT, PurchaseOrder::FOR_APPROVAL, PurchaseOrder::APPROVED], 'cancelled');
        $po->update(['status' => PurchaseOrder::CANCELLED]);
        $this->log->log('purchase_order.cancelled', "Cancelled {$po->number}", $po, userId: $user->id);
    }

    /** Why the order cannot be deleted, or null when it can. */
    public function deleteBlocker(PurchaseOrder $po): ?string
    {
        if ($po->status !== PurchaseOrder::DRAFT) {
            return 'Only a draft order can be deleted. Cancel it instead.';
        }
        if ($po->requisition_id || Rfq::query()->where('purchase_order_id', $po->id)->exists()) {
            return "{$po->number} came from a requisition or RFQ. Cancel it instead.";
        }

        return null;
    }

    /** Why a submitted, decided or cancelled order cannot go back to draft, or null when it can. */
    public function reopenBlocker(PurchaseOrder $po): ?string
    {
        if (GoodsReceipt::query()->where('purchase_order_id', $po->id)->exists()) {
            return 'Goods were received on this order. Use a vendor return instead.';
        }

        return PurchaseInvoice::query()->where('purchase_order_id', $po->id)->exists() ? 'A bill was recorded on this order.' : null;
    }

    /** Back to draft, so it can change and go through approval again; the earlier decision stays in the history. */
    public function reopen(PurchaseOrder $po): void
    {
        $po->update(['status' => PurchaseOrder::DRAFT, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null]);
    }

    /** @param  list<string>  $allowed */
    private function expect(PurchaseOrder $po, array $allowed, string $action): void
    {
        if (! in_array($po->status, $allowed, true)) {
            throw new PurchasingException('A '.str_replace('_', ' ', $po->status)." order cannot be {$action}.");
        }
    }
}
