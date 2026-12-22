<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Sales\Models\Commission;
use App\Modules\Sales\Models\CommissionLine;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\Salesperson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Commission is earned on invoiced sales, less credit notes, and released once the customer has paid the invoice.
 * A month's statement collects everything that became payable by the end of that month and was not counted before.
 * The sales manager approves it before it is booked and paid.
 */
class CommissionService
{
    public const EXPENSE = '72260';

    public const PAYABLE = '21290';

    public const CASH = '11110';

    public function __construct(private CommissionPlans $plans, private Ledger $ledger, private ActivityLogger $log) {}

    public function generate(Company $company, User $user, Salesperson $person, CarbonImmutable $month): Commission
    {
        $plan = $person->plan ?? throw new SalesException("{$person->name} has no commission plan.");
        $cutoff = $month->endOfMonth()->toDateString();
        $first = $month->startOfMonth()->toDateString();
        $existing = Commission::withoutGlobalScopes()->where(['salesperson_id' => $person->id])->whereDate('month', $first)->first();
        if ($existing && $existing->status !== Commission::DRAFT) {
            throw new SalesException('This month has already been approved. Anything newly payable goes into next month.');
        }

        return DB::transaction(function () use ($company, $user, $person, $plan, $cutoff, $first, $existing) {
            $existing?->lines()->delete();
            $rows = [];
            $counted = CommissionLine::query()->pluck('sales_invoice_id')->filter()->all();
            $invoices = SalesInvoice::withoutGlobalScopes()->with('lines')->where(['company_id' => $company->id, 'salesperson_id' => $person->id, 'status' => SalesInvoice::POSTED])
                ->whereDate('invoice_date', '<=', $cutoff)->whereNotIn('id', $counted)->get()->filter(fn (SalesInvoice $i) => bccomp($i->balance(), '0', 2) <= 0);
            foreach ($invoices as $i) {
                $rows[] = ['sales_invoice_id' => $i->id, 'net_sales' => SalesMath::decimal($i->subtotal, 2), 'units' => SalesMath::decimal($i->lines->sum('quantity'))];
            }
            $commissioned = array_merge($counted, $invoices->pluck('id')->all());
            $creditedLines = CommissionLine::query()->pluck('credit_note_id')->filter()->all();
            $notes = CreditNote::withoutGlobalScopes()->with('lines')->where('company_id', $company->id)->whereDate('note_date', '<=', $cutoff)->whereNotIn('id', $creditedLines)
                ->whereIn('sales_invoice_id', $commissioned)->get();
            foreach ($notes as $n) {
                $rows[] = ['credit_note_id' => $n->id, 'net_sales' => bcmul(SalesMath::decimal($n->subtotal, 2), '-1', 2), 'units' => bcmul(SalesMath::decimal($n->lines->sum('quantity')), '-1', 4)];
            }
            // Credit notes on invoices counted in earlier months are not double counted: those invoices are in $counted, so they pass the filter above.
            $net = '0.00';
            $units = '0.0000';
            foreach ($rows as $r) {
                $net = bcadd($net, $r['net_sales'], 2);
                $units = bcadd($units, $r['units'], 4);
            }
            $amount = $this->plans->amount($plan, $net, $units, SalesMath::decimal($person->monthly_target, 2));
            $commission = $existing ?? new Commission(['company_id' => $company->id, 'salesperson_id' => $person->id, 'month' => $first]);
            $commission->forceFill(['net_sales' => $net, 'units' => $units, 'amount' => $amount, 'status' => Commission::DRAFT])->save();
            foreach ($rows as $r) {
                $commission->lines()->create($r);
            }
            $this->log->log('commission.generated', "Worked out commission for {$person->name}, {$first}", $commission, company: $company, userId: $user->id);

            return $commission;
        });
    }

    public function approve(Company $company, User $user, Commission $commission): void
    {
        if ($commission->status !== Commission::DRAFT) {
            throw new SalesException('Only a draft commission can be approved.');
        }
        DB::transaction(function () use ($company, $user, $commission) {
            $number = bccomp((string) $commission->amount, '0', 2) > 0 ? $this->ledger->post($company, CarbonImmutable::parse($commission->month)->endOfMonth()->startOfDay(), 'Commission for '.$commission->month->format('F Y'), [
                ['account' => self::EXPENSE, 'debit' => (string) $commission->amount, 'memo' => 'Commission'],
                ['account' => self::PAYABLE, 'credit' => (string) $commission->amount, 'memo' => 'Commission payable'],
            ], 'commission', "commission:{$commission->id}", $user->id) : null;
            $commission->update(['status' => Commission::APPROVED, 'journal_number' => $number, 'approved_by' => $user->id, 'approved_at' => now()]);
            $this->log->log('commission.approved', 'Approved commission '.$commission->month->format('Y-m'), $commission, company: $company, userId: $user->id);
        });
    }

    public function pay(Company $company, User $user, Commission $commission, CarbonImmutable $date, string $account): void
    {
        if ($commission->status !== Commission::APPROVED) {
            throw new SalesException('Only an approved commission can be paid.');
        }
        if (! preg_match('/^111\d\d$/', $account)) {
            throw new SalesException('Pay from a cash or bank account.');
        }
        DB::transaction(function () use ($company, $user, $commission, $date, $account) {
            if (bccomp((string) $commission->amount, '0', 2) > 0) {
                $this->ledger->post($company, $date, 'Commission paid for '.$commission->month->format('F Y'), [
                    ['account' => self::PAYABLE, 'debit' => (string) $commission->amount, 'memo' => 'Commission'],
                    ['account' => $account, 'credit' => (string) $commission->amount, 'memo' => 'Commission'],
                ], 'commission_payment', "commission_payment:{$commission->id}", $user->id);
            }
            $commission->update(['status' => Commission::PAID, 'paid_on' => $date->toDateString()]);
        });
    }
}
