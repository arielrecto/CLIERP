<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Support\LineSummary;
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
     * A draft can still change in full: dates, notes and the billed lines. Lines come from its own order, and each
     * bills no more than was delivered and not invoiced elsewhere. Sending no lines keeps them.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SalesInvoice $invoice, array $data): void
    {
        if ($invoice->status !== SalesInvoice::DRAFT) {
            throw new SalesException('Only a draft invoice can be changed.');
        }
        $date = (string) ($data['invoice_date'] ?? $invoice->invoice_date->toDateString());
        if ((string) $data['due_date'] < $date) {
            throw new SalesException('The due date cannot come before the invoice date.');
        }
        $lines = isset($data['lines']) ? (array) $data['lines'] : null;

        DB::transaction(function () use ($invoice, $data, $date, $lines) {
            $header = ['invoice_date' => $date, 'due_date' => $data['due_date'], 'notes' => $data['notes'] ?? null];
            if ($lines !== null) {
                $invoice->load('lines.product:id,sku');
                $before = LineSummary::of($invoice->lines);
                // Put back what this draft billed, so the limits below count only other invoices.
                foreach ($invoice->lines as $old) {
                    $orderLine = SalesOrderLine::find($old->sales_order_line_id);
                    $orderLine?->update(['invoiced_quantity' => bcsub(SalesMath::decimal($orderLine->invoiced_quantity), SalesMath::decimal($old->quantity), 4)]);
                }
                $rows = [];
                foreach ($lines as $i => $l) {
                    $l = is_array($l) ? $l : [];
                    $n = $i + 1;
                    $orderLine = SalesOrderLine::with('product')->where('sales_order_id', $invoice->sales_order_id)->find((int) ($l['order_line_id'] ?? 0));
                    if (! $orderLine) {
                        throw new SalesException("Line {$n} is not on the order this invoice bills.");
                    }
                    $qty = SalesMath::decimal($l['quantity'] ?? null);
                    if (bccomp($qty, '0', 4) <= 0) {
                        throw new SalesException("Line {$n}: the quantity must be greater than zero.");
                    }
                    $open = $this->invoiceable($orderLine);
                    if (bccomp($qty, $open, 4) > 0) {
                        $sku = $orderLine->product->sku ?? '';
                        throw new SalesException("Line {$n}: only {$this->plain($open)} of {$sku} is delivered and not invoiced.");
                    }
                    $price = SalesMath::decimal($l['unit_price'] ?? $orderLine->unit_price);
                    $rate = SalesMath::decimal($orderLine->tax_rate);
                    $rows[] = ['order_line' => $orderLine, 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => $rate] + SalesMath::line($qty, $price, $rate);
                    $orderLine->update(['invoiced_quantity' => bcadd(SalesMath::decimal($orderLine->invoiced_quantity), $qty, 4)]);
                }
                if ($rows === []) {
                    throw new SalesException('An invoice needs at least one line.');
                }
                $invoice->lines()->delete();
                foreach ($rows as $r) {
                    $invoice->lines()->create(['sales_order_line_id' => $r['order_line']->id, 'product_id' => $r['order_line']->product_id, 'quantity' => $r['quantity'], 'unit_price' => $r['unit_price'], 'tax_rate' => $r['tax_rate'], 'amount' => $r['amount'], 'tax' => $r['tax'], 'credited_quantity' => '0']);
                }
                $header += SalesMath::totals($rows);
                $this->log->itemsChanged($invoice, $before, LineSummary::of($invoice->lines()->with('product:id,sku')->get()));
            }
            $invoice->update($header);
        });
    }

    private function plain(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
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
            $invoice->delete(); // archived with its lines, which no longer count as invoiced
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
