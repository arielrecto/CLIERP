<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Invoices what has been delivered, then posts it: receivable up, sales and output VAT up. */
class InvoiceService
{
    public function __construct(private DocumentNumberGenerator $numbers, private Ledger $ledger, private ActivityLogger $log) {}

    /** A draft for everything on the order that has been delivered and not yet invoiced. */
    public function createFromOrder(Company $company, User $user, SalesOrder $order, CarbonImmutable $date): SalesInvoice
    {
        if (! in_array($order->status, [SalesOrder::APPROVED, SalesOrder::PARTIALLY_DELIVERED, SalesOrder::DELIVERED], true)) {
            throw new SalesException('Only an approved order can be invoiced.');
        }
        $order->loadMissing('lines.product', 'customer.paymentTerm');
        $rows = [];
        foreach ($order->lines as $line) {
            $qty = $this->invoiceable($line);
            if (bccomp($qty, '0', 4) > 0) {
                $price = SalesMath::decimal($line->unit_price);
                $rows[] = ['line' => $line, 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => SalesMath::decimal($line->tax_rate)] + SalesMath::line($qty, $price, SalesMath::decimal($line->tax_rate));
            }
        }
        if ($rows === []) {
            throw new SalesException('Nothing on this order has been delivered and left uninvoiced.');
        }
        $customer = $order->customer ?? throw new SalesException('The customer is missing.');
        $days = $customer->paymentTerm->days ?? 0;

        return DB::transaction(function () use ($company, $user, $order, $date, $rows, $customer, $days) {
            $invoice = SalesInvoice::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'SI', $date), 'contact_id' => $customer->id, 'salesperson_id' => $order->salesperson_id, 'sales_order_id' => $order->id,
                'invoice_date' => $date->toDateString(), 'due_date' => $date->addDays($days)->toDateString(), 'status' => SalesInvoice::DRAFT,
                ...SalesMath::totals($rows), 'paid_amount' => '0', 'credited_amount' => '0', 'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $invoice->lines()->create(['sales_order_line_id' => $r['line']->id, 'product_id' => $r['line']->product_id, 'quantity' => $r['quantity'], 'unit_price' => $r['unit_price'], 'tax_rate' => $r['tax_rate'], 'amount' => $r['amount'], 'tax' => $r['tax'], 'credited_quantity' => '0']);
                $r['line']->update(['invoiced_quantity' => bcadd(SalesMath::decimal($r['line']->invoiced_quantity), $r['quantity'], 4)]);
            }
            $this->log->log('sales_invoice.created', "Created {$invoice->number} for {$customer->name}", $invoice, company: $company, userId: $user->id);

            return $invoice;
        });
    }

    /**
     * A draft's due date and notes can still change; amounts always follow what was delivered.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SalesInvoice $invoice, array $data): void
    {
        if ($invoice->status !== SalesInvoice::DRAFT) {
            throw new SalesException('Only a draft invoice can be changed.');
        }
        $invoice->update(['due_date' => $data['due_date'], 'notes' => $data['notes'] ?? null]);
    }

    public function post(Company $company, User $user, SalesInvoice $invoice): void
    {
        if ($invoice->status !== SalesInvoice::DRAFT) {
            throw new SalesException('Only a draft invoice can be posted.');
        }
        DB::transaction(function () use ($company, $user, $invoice) {
            $number = $this->ledger->post($company, CarbonImmutable::parse($invoice->invoice_date), "Sales invoice {$invoice->number}", [
                ['account' => Ledger::RECEIVABLE, 'debit' => (string) $invoice->total, 'memo' => $invoice->number],
                ['account' => Ledger::SALES, 'credit' => (string) $invoice->subtotal, 'memo' => $invoice->number],
                ['account' => Ledger::OUTPUT_VAT, 'credit' => (string) $invoice->tax_total, 'memo' => 'Output VAT'],
            ], 'sales_invoice', "sales_invoice:{$invoice->id}", $user->id);
            $invoice->update(['status' => SalesInvoice::POSTED, 'journal_number' => $number]);
            $this->log->log('sales_invoice.posted', "Posted {$invoice->number}", $invoice, userId: $user->id);
        });
    }

    /** A draft nobody wants goes back to uninvoiced. */
    public function discard(SalesInvoice $invoice): void
    {
        if ($invoice->status !== SalesInvoice::DRAFT) {
            throw new SalesException('Only a draft invoice can be discarded. Issue a credit note for a posted one.');
        }
        DB::transaction(function () use ($invoice) {
            foreach ($invoice->lines as $line) {
                $orderLine = SalesOrderLine::find($line->sales_order_line_id);
                $orderLine?->update(['invoiced_quantity' => bcsub(SalesMath::decimal($orderLine->invoiced_quantity), SalesMath::decimal($line->quantity), 4)]);
            }
            $invoice->lines()->delete();
            $invoice->delete();
        });
    }

    /**
     * Sales units delivered (or, for services, ordered) and not invoiced yet.
     *
     * @return numeric-string
     */
    public function invoiceable(SalesOrderLine $line): string
    {
        $ceiling = SalesMath::decimal($line->quantity);
        if ($line->product?->is_stocked) {
            $delivered = bcdiv(SalesMath::decimal($line->delivered_quantity), SalesMath::decimal($line->factor), 4);
            $ceiling = bccomp($delivered, $ceiling, 4) < 0 ? $delivered : $ceiling;
        }

        return bcsub($ceiling, SalesMath::decimal($line->invoiced_quantity), 4);
    }

    /** Whether the customer is still active, for invoicing on credit. */
    public function customer(Company $company, int $id): Contact
    {
        return Contact::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($id);
    }
}
