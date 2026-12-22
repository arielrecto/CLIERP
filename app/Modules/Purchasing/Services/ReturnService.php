<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Events\GoodsReturned;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Services\PeriodGuard;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\VendorReturn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Goods sent back to a vendor. A return is requested, then approved; approval takes the goods out of stock,
 * reverses what was invoiced with a debit memo, and reopens the backorder so the vendor can replace them.
 */
class ReturnService
{
    public function __construct(
        private DocumentNumberGenerator $numbers, private PeriodGuard $periods, private ActivityLogger $log, private ReceivingService $receiving,
    ) {}

    /**
     * @param  list<array{line_id: int|string, quantity: mixed}>  $lines
     */
    public function request(Company $company, PurchaseOrder $po, array $lines, CarbonImmutable $date, string $reason, ?int $warehouseId, User $user): VendorReturn
    {
        if (! in_array($po->status, [PurchaseOrder::PARTIALLY_RECEIVED, PurchaseOrder::RECEIVED], true)) {
            throw new PurchasingException('Only goods that were received can be returned.');
        }
        if (trim($reason) === '') {
            throw new PurchasingException('Say why the goods are going back.');
        }
        $warehouseId = $this->receiving->resolveWarehouse($company, $warehouseId);
        $orderLines = PurchaseOrderLine::where('purchase_order_id', $po->id)->get()->keyBy('id');

        $entries = [];
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $orderLine = $orderLines->get((int) $line['line_id']);
            if (! $orderLine) {
                throw new PurchasingException("Line {$n} is not on {$po->number}.");
            }
            $qty = DocumentMath::decimal($line['quantity'] ?? 0);
            if (bccomp($qty, '0', 4) === 0) {
                continue;
            }
            if (bccomp($qty, '0', 4) < 0 || bccomp($qty, (string) $orderLine->accepted_quantity, 4) > 0) {
                throw new PurchasingException("Line {$n}: you can return at most {$orderLine->accepted_quantity}, what was accepted and not yet returned.");
            }
            $entries[] = [$orderLine, $qty];
        }
        if ($entries === []) {
            throw new PurchasingException('Enter a quantity to return on at least one line.');
        }

        return DB::transaction(function () use ($company, $po, $entries, $date, $reason, $warehouseId, $user) {
            $amount = '0.00';
            $vat = '0.00';
            foreach ($entries as [$orderLine, $qty]) {
                $math = DocumentMath::line($qty, (string) $orderLine->unit_price, (string) $orderLine->tax_rate);
                $amount = bcadd($amount, $math['amount'], 2);
                $vat = bcadd($vat, $math['tax'], 2);
            }
            $ret = VendorReturn::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'RTV', $date), 'vendor_id' => $po->vendor_id, 'purchase_order_id' => $po->id,
                'warehouse_id' => $warehouseId, 'return_date' => $date->toDateString(), 'reason' => $reason, 'status' => VendorReturn::PENDING,
                'amount' => $amount, 'vat' => $vat, 'created_by' => $user->id,
            ]);
            foreach ($entries as [$orderLine, $qty]) {
                $ret->lines()->create(['purchase_order_line_id' => $orderLine->id, 'quantity' => $qty]);
            }
            $this->log->log('vendor_return.requested', "Requested {$ret->number} against {$po->number}", $ret, company: $company, userId: $user->id);

            return $ret;
        });
    }

    public function approve(VendorReturn $ret, Company $company, User $user, ?string $note = null): void
    {
        $this->expectPending($ret, 'approved');
        $date = CarbonImmutable::parse($ret->return_date);
        $this->periods->assertPostable($company, $date, $user);
        $ret->load('lines.orderLine.product', 'order');
        $order = $ret->order;

        DB::transaction(function () use ($ret, $company, $user, $note, $date, $order) {
            $ewtRate = (string) (PurchaseInvoice::withoutGlobalScopes()->where(['company_id' => $company->id, 'purchase_order_id' => $order->id, 'status' => PurchaseInvoice::POSTED])->latest('id')->value('ewt_rate') ?? '0');
            $stockInInventory = app()->bound(WarehouseDirectory::class) && app(WarehouseDirectory::class)->enabledFor($company);
            $credits = [];
            $debitNet = '0.00';
            $debitVat = '0.00';

            foreach ($ret->lines as $line) {
                $ol = $line->orderLine;
                $qty = (string) $line->quantity;
                $accepted = (string) $ol->accepted_quantity;
                if (bccomp($qty, $accepted, 4) > 0) {
                    throw new PurchasingException("{$ol->product?->sku}: only {$accepted} is left that can be returned.");
                }
                // Goods not yet billed come back out of the receipt accrual; the rest reverses the invoice.
                $uninvoiced = bcsub($accepted, (string) $ol->invoiced_quantity, 4);
                $over = bcsub($qty, $uninvoiced, 4);
                $invoicedPart = bccomp($over, '0', 4) > 0 ? $over : '0.0000';

                $ol->update([
                    'accepted_quantity' => bcsub($accepted, $qty, 4),
                    'invoiced_quantity' => bcsub((string) $ol->invoiced_quantity, $invoicedPart, 4),
                    'returned_quantity' => bcadd((string) $ol->returned_quantity, $qty, 4),
                ]);
                event(new GoodsReturned(
                    $company->id, $ol->product_id, $ret->warehouse_id, bcmul($qty, (string) $ol->factor, 4), $date, $ret->number, "vendor_return_line:{$line->id}", $user->id,
                ));

                if (bccomp($invoicedPart, '0', 4) > 0) {
                    $math = DocumentMath::line($invoicedPart, (string) $ol->unit_price, (string) $ol->tax_rate);
                    $account = $ol->product?->is_stocked ? ($stockInInventory ? InvoiceService::CLEARING : InvoiceService::PURCHASES) : InvoiceService::EXPENSE;
                    $credits[$account] = bcadd($credits[$account] ?? '0.00', $math['amount'], 2);
                    $debitNet = bcadd($debitNet, $math['amount'], 2);
                    $debitVat = bcadd($debitVat, $math['tax'], 2);
                }
            }

            $memo = null;
            $journal = null;
            if (bccomp($debitNet, '0', 2) > 0) {
                $memo = $this->numbers->next($company, 'DM', $date);
                $ewt = DocumentMath::round(bcmul($debitNet, bcdiv($ewtRate, '100', 8), 8));
                if (app()->bound(GeneralLedger::class) && app(GeneralLedger::class)->enabledFor($company)) {
                    // The inverse of the vendor invoice, for the quantity that had been billed.
                    $lines = [['account' => InvoiceService::PAYABLE, 'debit' => bcsub(bcadd($debitNet, $debitVat, 2), $ewt, 2), 'memo' => "Debit memo {$memo}"]];
                    if (bccomp($ewt, '0', 2) > 0) {
                        $lines[] = ['account' => InvoiceService::WITHHOLDING, 'debit' => $ewt, 'memo' => 'Expanded withholding tax reversed'];
                    }
                    foreach ($credits as $account => $amount) {
                        $lines[] = ['account' => (string) $account, 'credit' => $amount, 'memo' => "Return {$ret->number}"];
                    }
                    if (bccomp($debitVat, '0', 2) > 0) {
                        $lines[] = ['account' => InvoiceService::INPUT_VAT, 'credit' => $debitVat, 'memo' => 'Input VAT reversed'];
                    }
                    $journal = app(GeneralLedger::class)->post($company, $date, "Debit memo {$memo} for {$ret->number}", $lines, 'vendor_return', "vendor_return:{$ret->id}", $user->id);
                }
            }

            $ret->update(['status' => VendorReturn::APPROVED, 'debit_memo_number' => $memo, 'journal_number' => $journal, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);

            // What went back is due again, so the order is not complete until it is replaced or closed.
            $order->load('lines');
            $done = $order->lines->every(fn (PurchaseOrderLine $l) => bccomp((string) $l->accepted_quantity, (string) $l->quantity, 4) >= 0);
            $order->update(['status' => $done ? PurchaseOrder::RECEIVED : PurchaseOrder::PARTIALLY_RECEIVED]);
            $this->log->log('vendor_return.approved', "Approved {$ret->number}".($memo ? "; debit memo {$memo}" : ''), $ret, userId: $user->id);
        });
    }

    public function reject(VendorReturn $ret, User $user, string $note): void
    {
        $this->expectPending($ret, 'rejected');
        $ret->update(['status' => VendorReturn::REJECTED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->log->log('vendor_return.rejected', "Rejected {$ret->number}", $ret, userId: $user->id);
    }

    private function expectPending(VendorReturn $ret, string $action): void
    {
        if ($ret->status !== VendorReturn::PENDING) {
            throw new PurchasingException("A {$ret->status} return cannot be {$action}.");
        }
    }
}
