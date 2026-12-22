<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\VendorPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Pays posted vendor invoices, in full or in part: accounts payable down, cash or bank down. */
class PaymentService
{
    public const CASH = '11110';

    public function __construct(private DocumentNumberGenerator $numbers, private ActivityLogger $log) {}

    /** @param  array<int, array<string, mixed>>  $allocations  each: invoice_id, amount */
    public function pay(Company $company, User $user, int $vendorId, CarbonImmutable $date, ?int $methodId, ?string $reference, array $allocations): VendorPayment
    {
        $method = $methodId ? PaymentMethod::withoutGlobalScopes()->where('company_id', $company->id)->find($methodId) : null;
        if ($methodId && (! $method || ! $method->is_active)) {
            throw new PurchasingException('Choose an active payment method.');
        }
        $account = $method?->account_code ?: self::CASH;

        $rows = [];
        $total = '0.00';
        foreach ($allocations as $a) {
            $amount = DocumentMath::decimal($a['amount'] ?? 0, 2);
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }
            $invoice = PurchaseInvoice::withoutGlobalScopes()->where('company_id', $company->id)->find((int) ($a['invoice_id'] ?? 0));
            if (! $invoice || $invoice->vendor_id !== $vendorId) {
                throw new PurchasingException('Pick invoices of this vendor.');
            }
            if ($invoice->status !== PurchaseInvoice::POSTED) {
                throw new PurchasingException("{$invoice->vendor_invoice_no} is on hold; release it before paying.");
            }
            if (bccomp($amount, $invoice->balance(), 2) > 0) {
                throw new PurchasingException('Only ₱'.number_format((float) $invoice->balance(), 2)." is still payable on {$invoice->vendor_invoice_no}.");
            }
            $rows[] = ['invoice' => $invoice, 'amount' => $amount];
            $total = bcadd($total, $amount, 2);
        }
        if ($rows === []) {
            throw new PurchasingException('Enter how much of each invoice this payment covers.');
        }

        return DB::transaction(function () use ($company, $user, $vendorId, $date, $method, $reference, $rows, $total, $account) {
            $payment = VendorPayment::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'CV', $date), 'vendor_id' => $vendorId, 'payment_date' => $date->toDateString(),
                'payment_method_id' => $method?->id, 'account_code' => $account, 'reference' => $reference, 'amount' => $total, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $payment->allocations()->create(['purchase_invoice_id' => $r['invoice']->id, 'amount' => $r['amount']]);
                $r['invoice']->update(['paid_amount' => bcadd((string) $r['invoice']->paid_amount, $r['amount'], 2)]);
            }
            if (app()->bound(GeneralLedger::class) && app(GeneralLedger::class)->enabledFor($company)) {
                $number = app(GeneralLedger::class)->post($company, $date, "Payment {$payment->number}", [
                    ['account' => InvoiceService::PAYABLE, 'debit' => $total, 'memo' => $payment->number],
                    ['account' => $account, 'credit' => $total, 'memo' => $reference ?? $payment->number],
                ], 'vendor_payment', "vendor_payment:{$payment->id}", $user->id);
                $payment->update(['journal_number' => $number]);
            }
            $this->log->log('vendor_payment.created', "Paid {$payment->number}", $payment, company: $company, userId: $user->id);

            return $payment;
        });
    }

    /**
     * What is owed to vendors, by how late it is: not yet due, 1–30, 31–60, 61–90 and over 90 days past due.
     *
     * @return array{totals: array<string, numeric-string>, rows: list<array{vendor_id: int, vendor: string, buckets: array<string, numeric-string>, total: numeric-string}>}
     */
    public function aging(Company $company, CarbonImmutable $asOf): array
    {
        $zero = array_fill_keys(['current', 'd1_30', 'd31_60', 'd61_90', 'over_90'], '0.00');
        $totals = $zero;
        $byVendor = [];
        $invoices = PurchaseInvoice::withoutGlobalScopes()->with('vendor:id,name')->where(['company_id' => $company->id, 'status' => PurchaseInvoice::POSTED])->get();
        foreach ($invoices as $inv) {
            $balance = $inv->balance();
            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }
            $late = $inv->due_date ? (int) $inv->due_date->diffInDays($asOf, false) : 0;
            $bucket = $late <= 0 ? 'current' : ($late <= 30 ? 'd1_30' : ($late <= 60 ? 'd31_60' : ($late <= 90 ? 'd61_90' : 'over_90')));
            $row = $byVendor[$inv->vendor_id] ?? ['vendor_id' => $inv->vendor_id, 'vendor' => $inv->vendor->name ?? '', 'buckets' => $zero, 'total' => '0.00'];
            $row['buckets'][$bucket] = bcadd($row['buckets'][$bucket], $balance, 2);
            $row['total'] = bcadd($row['total'], $balance, 2);
            $byVendor[$inv->vendor_id] = $row;
            $totals[$bucket] = bcadd($totals[$bucket], $balance, 2);
        }
        $rows = array_values($byVendor);
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2));

        return ['totals' => $totals, 'rows' => $rows];
    }
}
