<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Support\LineSummary;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RequisitionService
{
    public function __construct(private LineBuilder $lines, private DocumentNumberGenerator $numbers, private ApprovalPolicy $policy, private ActivityLogger $log, private OrderService $orders) {}

    /** @param  array<string, mixed>  $data */
    public function create(Company $company, User $user, array $data): Requisition
    {
        $rows = $this->lines->build($company, (array) $data['lines'], false);

        return DB::transaction(function () use ($company, $user, $data, $rows) {
            $pr = Requisition::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'PR'), 'department' => (string) $data['department'], 'department_id' => $data['department_id'] ?? null,
                'requested_by' => $user->id, 'need_by' => $data['need_by'] ?? null, 'status' => Requisition::DRAFT,
                'total' => array_reduce($rows, fn (string $sum, array $r) => bcadd($sum, $r['amount'], 2), '0.00'), 'notes' => $data['notes'] ?? null,
            ]);
            foreach ($rows as $r) {
                $pr->lines()->create(['product_id' => $r['product_id'], 'quantity' => $r['quantity'], 'unit_id' => $r['unit_id'], 'factor' => $r['factor'], 'unit_price' => $r['unit_price']]);
            }
            $this->log->log('requisition.created', "Created {$pr->number}", $pr, company: $company, userId: $user->id);

            return $pr;
        });
    }

    /**
     * A draft can still change in full: department, date, notes and its item lines. Sending no lines keeps them.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Requisition $pr, User $user, array $data): void
    {
        $this->expect($pr, [Requisition::DRAFT], 'edited');
        $rows = isset($data['lines']) ? $this->lines->build(Company::findOrFail($pr->company_id), (array) $data['lines'], false) : null;

        DB::transaction(function () use ($pr, $data, $rows) {
            $header = ['department' => $data['department'], 'department_id' => $data['department_id'] ?? null, 'need_by' => $data['need_by'] ?? null, 'notes' => $data['notes'] ?? null];
            if ($rows !== null) {
                $before = LineSummary::of($pr->lines()->with('product:id,sku')->get());
                $pr->lines()->delete();
                foreach ($rows as $r) {
                    $pr->lines()->create(['product_id' => $r['product_id'], 'quantity' => $r['quantity'], 'unit_id' => $r['unit_id'], 'factor' => $r['factor'], 'unit_price' => $r['unit_price']]);
                }
                $header['total'] = array_reduce($rows, fn (string $sum, array $r) => bcadd($sum, $r['amount'], 2), '0.00');
                $this->log->itemsChanged($pr, $before, LineSummary::of($pr->lines()->with('product:id,sku')->get()));
            }
            $pr->update($header);
        });
    }

    public function submit(Requisition $pr, User $user): void
    {
        $this->expect($pr, [Requisition::DRAFT], 'submitted');
        $pr->update(['status' => Requisition::PENDING]);
        $this->log->log('requisition.submitted', "Submitted {$pr->number} for approval", $pr, userId: $user->id);
    }

    public function approve(Requisition $pr, Company $company, User $user, ?string $note = null): void
    {
        $this->expect($pr, [Requisition::PENDING], 'approved');
        if (! $this->policy->canApprove($user, $company, (string) $pr->total)) {
            $rule = $this->policy->requiredRule($company, (string) $pr->total);
            throw new PurchasingException('This amount needs approval by: '.($rule->label ?? 'an approver').'.');
        }
        $pr->update(['status' => Requisition::APPROVED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->log->log('requisition.approved', "Approved {$pr->number}", $pr, userId: $user->id);
    }

    public function reject(Requisition $pr, Company $company, User $user, string $note): void
    {
        $this->expect($pr, [Requisition::PENDING], 'rejected');
        if (! $this->policy->canApprove($user, $company, (string) $pr->total)) {
            throw new PurchasingException('You cannot decide a requisition of this amount.');
        }
        $pr->update(['status' => Requisition::REJECTED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->log->log('requisition.rejected', "Rejected {$pr->number}", $pr, userId: $user->id);
    }

    /** An approved requisition becomes a draft purchase order for the chosen vendor. */
    public function convert(Requisition $pr, Company $company, User $user, int $vendorId): PurchaseOrder
    {
        $this->expect($pr, [Requisition::APPROVED], 'converted');

        return DB::transaction(function () use ($pr, $company, $user, $vendorId) {
            $po = $this->orders->create($company, $user, [
                'vendor_id' => $vendorId, 'order_date' => CarbonImmutable::now($company->timezone)->toDateString(), 'requisition_id' => $pr->id,
                'notes' => "From {$pr->number}",
                'lines' => $pr->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => (string) $l->quantity, 'unit_id' => $l->unit_id, 'unit_price' => (string) $l->unit_price, 'tax_rate' => 12])->all(),
            ]);
            $pr->update(['status' => Requisition::CONVERTED]);
            $this->log->log('requisition.converted', "{$pr->number} became {$po->number}", $pr, userId: $user->id);

            return $po;
        });
    }

    /** Why a requisition cannot go back to draft, or null when it can. */
    public function reopenBlocker(Requisition $pr): ?string
    {
        if ($pr->status === Requisition::CONVERTED) {
            return 'It became a purchase order. Reset or cancel that order instead.';
        }

        return Rfq::query()->where('requisition_id', $pr->id)->exists() ? 'An RFQ was made from it. Close or delete the RFQ first.' : null;
    }

    public function reopen(Requisition $pr): void
    {
        $pr->update(['status' => Requisition::DRAFT, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null]);
    }

    /** @param  list<string>  $allowed */
    private function expect(Requisition $pr, array $allowed, string $action): void
    {
        if (! in_array($pr->status, $allowed, true)) {
            throw new PurchasingException("A {$pr->status} requisition cannot be {$action}.");
        }
    }
}
