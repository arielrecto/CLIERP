<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Takes part of a posted invoice back: sales returns up, output VAT down, receivable down. */
class CreditNoteService
{
    public function __construct(private DocumentNumberGenerator $numbers, private Ledger $ledger, private ActivityLogger $log) {}

    /** @param  array<int, array<string, mixed>>  $lines  each: invoice_line_id, quantity */
    public function create(Company $company, User $user, SalesInvoice $invoice, CarbonImmutable $date, string $reason, array $lines): CreditNote
    {
        if ($invoice->status !== SalesInvoice::POSTED) {
            throw new SalesException('Only a posted invoice can be credited.');
        }
        $invoice->loadMissing('lines');
        $rows = [];
        foreach ($lines as $input) {
            $qty = SalesMath::decimal($input['quantity'] ?? 0);
            if (bccomp($qty, '0', 4) <= 0) {
                continue;
            }
            $line = $invoice->lines->firstWhere('id', (int) ($input['invoice_line_id'] ?? 0));
            if (! $line) {
                throw new SalesException('That line is not on this invoice.');
            }
            $left = bcsub(SalesMath::decimal($line->quantity), SalesMath::decimal($line->credited_quantity), 4);
            if (bccomp($qty, $left, 4) > 0) {
                throw new SalesException('You can credit at most '.rtrim(rtrim($left, '0'), '.')." of line {$line->id}.");
            }
            $rows[] = ['line' => $line, 'quantity' => $qty] + SalesMath::line($qty, SalesMath::decimal($line->unit_price), SalesMath::decimal($line->tax_rate));
        }
        if ($rows === []) {
            throw new SalesException('Enter the quantity to credit on at least one line.');
        }
        $totals = SalesMath::totals($rows);
        if (bccomp($totals['total'], $invoice->balance(), 2) > 0) {
            throw new SalesException('This credit is more than the customer still owes (₱'.number_format((float) $invoice->balance(), 2).'). Refund what was already paid separately.');
        }

        return DB::transaction(function () use ($company, $user, $invoice, $date, $reason, $rows, $totals) {
            $note = CreditNote::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'CN', $date), 'sales_invoice_id' => $invoice->id,
                'note_date' => $date->toDateString(), 'reason' => $reason, ...$totals, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $note->lines()->create(['sales_invoice_line_id' => $r['line']->id, 'quantity' => $r['quantity'], 'amount' => $r['amount'], 'tax' => $r['tax']]);
                $r['line']->update(['credited_quantity' => bcadd(SalesMath::decimal($r['line']->credited_quantity), $r['quantity'], 4)]);
            }
            $invoice->update(['credited_amount' => bcadd((string) $invoice->credited_amount, $totals['total'], 2)]);
            $number = $this->ledger->post($company, $date, "Credit note {$note->number} for {$invoice->number}", [
                ['account' => Ledger::RETURNS, 'debit' => $totals['subtotal'], 'memo' => $reason],
                ['account' => Ledger::OUTPUT_VAT, 'debit' => $totals['tax_total'], 'memo' => 'Output VAT reversed'],
                ['account' => Ledger::RECEIVABLE, 'credit' => $totals['total'], 'memo' => $note->number],
            ], 'credit_note', "credit_note:{$note->id}", $user->id);
            $note->update(['journal_number' => $number]);
            $this->log->log('credit_note.created', "Created {$note->number} against {$invoice->number}", $note, company: $company, userId: $user->id);

            return $note;
        });
    }
}
