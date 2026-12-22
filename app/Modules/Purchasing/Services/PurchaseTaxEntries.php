<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Contracts\TaxableTransactions;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Support\TaxableEntry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\VendorReturn;
use Carbon\CarbonImmutable;

/**
 * Posted vendor invoices (with the withholding taken) and approved returns, for the purchases list,
 * the VAT return and Form 2307. Returns reduce input VAT; their withholding reversal is not listed here.
 */
class PurchaseTaxEntries implements TaxableTransactions
{
    public function between(Company $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = [];
        $invoices = PurchaseInvoice::withoutGlobalScopes()->with('vendor:id,name,tin,withholding_atc')->where(['company_id' => $company->id, 'status' => PurchaseInvoice::POSTED])
            ->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()])->get();
        foreach ($invoices as $i) {
            $entries[] = new TaxableEntry(
                TaxableEntry::PURCHASES, CarbonImmutable::parse($i->invoice_date), 'Vendor invoice', $i->vendor_invoice_no, $i->vendor->name ?? '', $i->vendor->tin ?? null,
                DocumentMath::decimal($i->subtotal, 2), DocumentMath::decimal($i->vat, 2), bccomp(DocumentMath::decimal($i->ewt_amount, 2), '0', 2) > 0 ? $i->vendor->withholding_atc ?? null : null, DocumentMath::decimal($i->ewt_amount, 2),
            );
        }
        $returns = VendorReturn::withoutGlobalScopes()->with('vendor:id,name,tin')->where(['company_id' => $company->id, 'status' => VendorReturn::APPROVED])
            ->whereBetween('return_date', [$from->toDateString(), $to->toDateString()])->get();
        foreach ($returns as $r) {
            $entries[] = new TaxableEntry(TaxableEntry::PURCHASES, CarbonImmutable::parse($r->return_date), 'Debit memo', $r->debit_memo_number ?? $r->number, $r->vendor->name ?? '', $r->vendor->tin ?? null, bcmul(DocumentMath::decimal($r->amount, 2), '-1', 2), bcmul(DocumentMath::decimal($r->vat, 2), '-1', 2));
        }

        return $entries;
    }
}
