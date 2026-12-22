<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Contracts\WithholdingRates;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\PeriodGuard;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records a vendor's bill and matches it three ways: ordered, received (accepted) and invoiced quantities, plus the
 * agreed price. A matching invoice posts at once; one that does not is held until someone with the override permission
 * releases it. The vendor cannot bill the same invoice number twice.
 */
class InvoiceService
{
    public const CLEARING = '21290';

    public const INPUT_VAT = '12110';

    public const PAYABLE = '21210';

    public const WITHHOLDING = '21340';

    public const PURCHASES = '51110';

    public const EXPENSE = '73520';

    public function __construct(private PeriodGuard $periods, private ActivityLogger $log) {}

    /**
     * @param  list<array{line_id: int|string, quantity: numeric-string|int|float, unit_price: numeric-string|int|float}>  $lines
     */
    public function record(Company $company, PurchaseOrder $po, string $vendorInvoiceNo, CarbonImmutable $date, array $lines, ?string $ewtRate, User $user): PurchaseInvoice
    {
        if (! in_array($po->status, [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED, PurchaseOrder::RECEIVED], true)) {
            throw new PurchasingException('Only an approved order can be invoiced.');
        }
        $vendorInvoiceNo = trim($vendorInvoiceNo);
        $duplicate = PurchaseInvoice::withoutGlobalScopes()->where(['company_id' => $company->id, 'vendor_id' => $po->vendor_id, 'vendor_invoice_no' => $vendorInvoiceNo])->exists();
        if ($duplicate) {
            throw new PurchasingException("Invoice {$vendorInvoiceNo} from this vendor is already recorded.");
        }
        $this->periods->assertPostable($company, $date, $user);

        $orderLines = PurchaseOrderLine::where('purchase_order_id', $po->id)->get()->keyBy('id');
        $rows = [];
        $issues = [];
        $subtotal = $vat = '0.00';
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $orderLine = $orderLines->get((int) $line['line_id']);
            if (! $orderLine) {
                throw new PurchasingException("Line {$n} is not on {$po->number}.");
            }
            $quantity = $this->number($line['quantity'], 4);
            $price = $this->number($line['unit_price'], 4);
            if (bccomp($quantity, '0', 4) <= 0) {
                continue;
            }
            $sku = $orderLine->product->sku;
            if (bccomp(bcadd((string) $orderLine->invoiced_quantity, $quantity, 4), (string) $orderLine->accepted_quantity, 4) > 0) {
                $issues[] = "{$sku}: invoiced quantity is more than the {$orderLine->accepted_quantity} received and accepted.";
            }
            if (bccomp($price, (string) $orderLine->unit_price, 4) !== 0) {
                $issues[] = "{$sku}: price {$price} differs from the order price {$orderLine->unit_price}.";
            }
            $math = DocumentMath::line($quantity, $price, (string) $orderLine->tax_rate);
            $subtotal = bcadd($subtotal, $math['amount'], 2);
            $vat = bcadd($vat, $math['tax'], 2);
            $rows[] = ['purchase_order_line_id' => $orderLine->id, 'quantity' => $quantity, 'unit_price' => $price, 'tax_rate' => (string) $orderLine->tax_rate] + $math;
        }
        if ($rows === []) {
            throw new PurchasingException('Enter a quantity for at least one line.');
        }

        $vendor = Contact::withoutGlobalScopes()->findOrFail($po->vendor_id);
        $rate = $ewtRate !== null && $ewtRate !== '' ? $this->number($ewtRate, 4) : $this->defaultWithholding($company, $vendor);
        $ewt = DocumentMath::round(bcmul($subtotal, bcdiv($rate, '100', 8), 8)); // on the VAT-exclusive amount
        $total = bcadd($subtotal, $vat, 2);

        return DB::transaction(function () use ($company, $po, $vendorInvoiceNo, $date, $rows, $rate, $ewt, $subtotal, $vat, $total, $issues, $user) {
            $invoice = PurchaseInvoice::create([
                'company_id' => $company->id, 'vendor_invoice_no' => $vendorInvoiceNo, 'vendor_id' => $po->vendor_id, 'purchase_order_id' => $po->id,
                'invoice_date' => $date->toDateString(), 'due_date' => $this->dueDate($po, $date), 'status' => $issues === [] ? PurchaseInvoice::POSTED : PurchaseInvoice::ON_HOLD,
                'subtotal' => $subtotal, 'vat' => $vat, 'total' => $total, 'ewt_rate' => $rate, 'ewt_amount' => $ewt, 'net_payable' => bcsub($total, $ewt, 2),
                'match_issues' => $issues ?: null, 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $invoice->lines()->create($r);
            }
            if ($issues === []) {
                $this->post($company, $invoice, $user);
            } else {
                $this->log->log('purchase_invoice.held', "Held invoice {$invoice->vendor_invoice_no}: ".implode(' ', $issues), $invoice, company: $company, userId: $user->id);
            }

            return $invoice;
        });
    }

    /** Accepts a held invoice despite the mismatch. The quantity billed counts as invoiced from now on. */
    public function release(Company $company, PurchaseInvoice $invoice, User $user): PurchaseInvoice
    {
        if ($invoice->status !== PurchaseInvoice::ON_HOLD) {
            throw new PurchasingException('Only a held invoice can be released.');
        }
        $this->periods->assertPostable($company, CarbonImmutable::parse($invoice->invoice_date), $user);

        return DB::transaction(function () use ($company, $invoice, $user) {
            $invoice->update(['status' => PurchaseInvoice::POSTED]);
            $this->post($company, $invoice, $user);
            $this->log->log('purchase_invoice.released', "Released held invoice {$invoice->vendor_invoice_no} despite: ".implode(' ', $invoice->match_issues ?? []), $invoice, company: $company, userId: $user->id);

            return $invoice;
        });
    }

    private function post(Company $company, PurchaseInvoice $invoice, User $user): void
    {
        $invoice->loadMissing('lines.orderLine.product');
        foreach ($invoice->lines as $line) {
            $line->orderLine->update(['invoiced_quantity' => bcadd((string) $line->orderLine->invoiced_quantity, (string) $line->quantity, 4)]);
        }

        if (! app()->bound(GeneralLedger::class) || ! app(GeneralLedger::class)->enabledFor($company)) {
            return;
        }
        $stockInInventory = app()->bound(WarehouseDirectory::class) && app(WarehouseDirectory::class)->enabledFor($company);
        $debits = [];
        foreach ($invoice->lines as $line) {
            $product = $line->orderLine->product;
            // Stocked goods were accrued when received; anything else is an expense of the period.
            $account = $product?->is_stocked ? ($stockInInventory ? self::CLEARING : self::PURCHASES) : self::EXPENSE;
            $debits[$account] = bcadd($debits[$account] ?? '0.00', (string) $line->amount, 2);
        }

        $lines = [];
        foreach ($debits as $account => $amount) {
            $lines[] = ['account' => (string) $account, 'debit' => $amount, 'memo' => "Invoice {$invoice->vendor_invoice_no}"];
        }
        if (bccomp((string) $invoice->vat, '0', 2) > 0) {
            $lines[] = ['account' => self::INPUT_VAT, 'debit' => (string) $invoice->vat, 'memo' => 'Input VAT'];
        }
        $lines[] = ['account' => self::PAYABLE, 'credit' => (string) $invoice->net_payable, 'memo' => "Invoice {$invoice->vendor_invoice_no}"];
        if (bccomp((string) $invoice->ewt_amount, '0', 2) > 0) {
            $lines[] = ['account' => self::WITHHOLDING, 'credit' => (string) $invoice->ewt_amount, 'memo' => 'Expanded withholding tax'];
        }

        $number = app(GeneralLedger::class)->post(
            $company, CarbonImmutable::parse($invoice->invoice_date), "Vendor invoice {$invoice->vendor_invoice_no}", $lines, 'purchase_invoice', "purchase_invoice:{$invoice->id}", $user->id,
        );
        $invoice->update(['journal_number' => $number]);
    }

    /** @return numeric-string */
    private function defaultWithholding(Company $company, Contact $vendor): string
    {
        $rate = app()->bound(WithholdingRates::class) ? app(WithholdingRates::class)->rateFor($company, $vendor->withholding_atc) : null;

        return $rate !== null ? bcadd($rate, '0', 4) : '0.0000';
    }

    private function dueDate(PurchaseOrder $po, CarbonImmutable $date): ?string
    {
        $term = $po->payment_term_id ? PaymentTerm::withoutGlobalScopes()->find($po->payment_term_id) : null;

        return $term ? $date->addDays($term->days)->toDateString() : null;
    }

    /** @return numeric-string */
    private function number(mixed $value, int $scale): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        if (! is_numeric($s) || bccomp($s, '0', $scale) < 0) {
            throw new PurchasingException('Quantities, prices and rates must be numbers of zero or more.');
        }

        return bcadd($s, '0', $scale);
    }
}
