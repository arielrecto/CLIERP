<?php

namespace App\Modules\Sales\Services;

use App\Modules\Foundation\Contracts\TaxableTransactions;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Support\TaxableEntry;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;

/** Posted sales invoices and credit notes, for the sales list and the VAT return. */
class SalesTaxEntries implements TaxableTransactions
{
    public function between(Company $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = [];
        $invoices = SalesInvoice::withoutGlobalScopes()->with('customer:id,name,tin')->where(['company_id' => $company->id, 'status' => SalesInvoice::POSTED])
            ->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()])->get();
        foreach ($invoices as $i) {
            $entries[] = new TaxableEntry(TaxableEntry::SALES, CarbonImmutable::parse($i->invoice_date), 'Invoice', $i->number, $i->customer->name ?? '', $i->customer->tin ?? null, SalesMath::decimal($i->subtotal, 2), SalesMath::decimal($i->tax_total, 2));
        }
        $notes = CreditNote::withoutGlobalScopes()->with('invoice.customer:id,name,tin')->where('company_id', $company->id)
            ->whereBetween('note_date', [$from->toDateString(), $to->toDateString()])->get();
        foreach ($notes as $n) {
            $entries[] = new TaxableEntry(TaxableEntry::SALES, CarbonImmutable::parse($n->note_date), 'Credit note', $n->number, $n->invoice->customer->name ?? '', $n->invoice->customer->tin ?? null, bcmul(SalesMath::decimal($n->subtotal, 2), '-1', 2), bcmul(SalesMath::decimal($n->tax_total, 2), '-1', 2));
        }

        return $entries;
    }
}
