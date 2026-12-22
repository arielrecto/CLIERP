<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Sales\Models\Receipt;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A customer payment clears its invoices at once. Cash and checks then wait in "payments to deposit" (11120)
 * until they are deposited, and the bank reconciliation matches the deposit.
 */
class ReceiptService
{
    public const CASH = '11110';

    public function __construct(private DocumentNumberGenerator $numbers, private Ledger $ledger, private ActivityLogger $log) {}

    /** @param  array<int, array<string, mixed>>  $allocations  each: invoice_id, amount */
    public function record(Company $company, User $user, int $contactId, CarbonImmutable $date, ?int $methodId, ?string $reference, array $allocations): Receipt
    {
        $method = $methodId ? PaymentMethod::withoutGlobalScopes()->where('company_id', $company->id)->find($methodId) : null;
        if ($methodId && (! $method || ! in_array($method->direction, PaymentMethod::DIRECTIONS, true))) {
            throw new SalesException('Choose a payment method that can receive money.');
        }
        $account = $method?->account_code ?: self::CASH;

        $rows = [];
        $total = '0.00';
        foreach ($allocations as $a) {
            $amount = SalesMath::decimal($a['amount'] ?? 0, 2);
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }
            $invoice = SalesInvoice::withoutGlobalScopes()->where('company_id', $company->id)->find((int) ($a['invoice_id'] ?? 0));
            if (! $invoice || $invoice->contact_id !== $contactId || $invoice->status !== SalesInvoice::POSTED) {
                throw new SalesException('Pick posted invoices of this customer.');
            }
            if (bccomp($amount, $invoice->balance(), 2) > 0) {
                throw new SalesException("{$invoice->number} is only owed ₱".number_format((float) $invoice->balance(), 2).'.');
            }
            $rows[] = ['invoice' => $invoice, 'amount' => $amount];
            $total = bcadd($total, $amount, 2);
        }
        if ($rows === []) {
            throw new SalesException('Enter how much of each invoice this payment covers.');
        }
        $undeposited = in_array($account, [self::CASH, Receipt::UNDEPOSITED], true);
        $holding = $undeposited ? Receipt::UNDEPOSITED : $account;

        return DB::transaction(function () use ($company, $user, $contactId, $date, $method, $reference, $rows, $total, $holding, $undeposited) {
            $receipt = Receipt::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'OR', $date), 'contact_id' => $contactId, 'receipt_date' => $date->toDateString(),
                'payment_method_id' => $method?->id, 'account_code' => $holding, 'reference' => $reference, 'amount' => $total,
                'status' => $undeposited ? Receipt::TO_DEPOSIT : Receipt::BANKED, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $receipt->allocations()->create(['sales_invoice_id' => $r['invoice']->id, 'amount' => $r['amount']]);
                $r['invoice']->update(['paid_amount' => bcadd((string) $r['invoice']->paid_amount, $r['amount'], 2)]);
            }
            $number = $this->ledger->post($company, $date, "Receipt {$receipt->number}", [
                ['account' => $holding, 'debit' => $total, 'memo' => $reference ?? $receipt->number],
                ['account' => Ledger::RECEIVABLE, 'credit' => $total, 'memo' => $receipt->number],
            ], 'receipt', "receipt:{$receipt->id}", $user->id);
            $receipt->update(['journal_number' => $number]);
            $this->log->log('receipt.created', "Recorded {$receipt->number}", $receipt, company: $company, userId: $user->id);

            return $receipt;
        });
    }

    /** Takes cash and checks to the bank: payments to deposit down, the bank account up. */
    public function deposit(Company $company, User $user, Receipt $receipt, string $bankAccount, CarbonImmutable $date): void
    {
        if ($receipt->status !== Receipt::TO_DEPOSIT) {
            throw new SalesException('Only a payment waiting to be deposited can be deposited.');
        }
        if (! preg_match('/^111\d\d$/', $bankAccount) || in_array($bankAccount, [self::CASH, Receipt::UNDEPOSITED], true)) {
            throw new SalesException('Choose a bank account.');
        }
        DB::transaction(function () use ($company, $user, $receipt, $bankAccount, $date) {
            $this->ledger->post($company, $date, "Deposit of {$receipt->number}", [
                ['account' => $bankAccount, 'debit' => (string) $receipt->amount, 'memo' => $receipt->number],
                ['account' => Receipt::UNDEPOSITED, 'credit' => (string) $receipt->amount, 'memo' => $receipt->number],
            ], 'deposit', "deposit:{$receipt->id}", $user->id);
            $receipt->update(['status' => Receipt::DEPOSITED, 'deposited_on' => $date->toDateString()]);
        });
    }
}
