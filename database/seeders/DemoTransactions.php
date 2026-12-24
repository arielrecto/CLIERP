<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Services\FixedAssetService;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Employees\Models\Department;
use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Logistics\Services\DeliveryService;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\InvoiceService as PurchaseInvoices;
use App\Modules\Purchasing\Services\OrderService as PurchaseOrders;
use App\Modules\Purchasing\Services\PaymentService;
use App\Modules\Purchasing\Services\ReceivingService;
use App\Modules\Purchasing\Services\RequisitionService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\CommissionService;
use App\Modules\Sales\Services\CreditNoteService;
use App\Modules\Sales\Services\InvoiceService as SalesInvoices;
use App\Modules\Sales\Services\OrderService as SalesOrders;
use App\Modules\Sales\Services\QuotationService;
use App\Modules\Sales\Services\ReceiptService;
use App\Modules\Tax\Models\TaxFiling;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * Real documents run through the same services the screens use, so every hand-off is genuine:
 * purchase to stock to ledger, and sales to stock to ledger. Nothing is written to a table directly.
 */
class DemoTransactions
{
    private CarbonImmutable $today;

    private User $admin;

    public function __construct(private Company $company) {}

    public function run(): void
    {
        $this->today = CarbonImmutable::now($this->company->timezone)->startOfDay();
        $this->admin = User::where('email', 'admin@clierp.test')->firstOrFail();
        Auth::login($this->admin);
        app(CurrentCompany::class)->set($this->company);

        $this->capital();
        $this->purchases();
        $this->sales();
        $this->accounting();
    }

    /** A date some days back, never before the first week of the year (periods exist for this year only). */
    private function ago(int $days): string
    {
        $floor = $this->today->startOfYear()->addDays(3);
        $date = $this->today->subDays($days);

        return ($date->lt($floor) ? $floor : $date)->toDateString();
    }

    private function product(string $sku): Product
    {
        return Product::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'sku' => $sku])->firstOrFail();
    }

    private function contact(string $name): Contact
    {
        return Contact::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $name])->firstOrFail();
    }

    private function person(string $name): Salesperson
    {
        return Salesperson::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $name])->firstOrFail();
    }

    private function main(): Warehouse
    {
        return Warehouse::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'code' => 'MAIN'])->firstOrFail();
    }

    /** Members' share capital paid into the bank: the money everything else starts from. */
    private function capital(): void
    {
        app(GeneralLedger::class)->post($this->company, $this->today->startOfYear()->addDays(1), 'Members paid-up share capital', [
            ['account' => '11130', 'debit' => '3000000.00', 'memo' => 'Deposit'], ['account' => '30130', 'credit' => '3000000.00', 'memo' => '1,284 members'],
        ], 'opening', "demo-capital:{$this->company->id}", $this->admin->id);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: string}>  $items  sku, quantity, unit price
     */
    private function approvedOrder(string $vendor, array $items, int $daysAgo): PurchaseOrder
    {
        $orders = app(PurchaseOrders::class);
        $po = $orders->create($this->company, $this->admin, [
            'vendor_id' => $this->contact($vendor)->id, 'order_date' => $this->ago($daysAgo),
            'lines' => array_map(fn ($i) => ['product_id' => $this->product($i[0])->id, 'quantity' => $i[1], 'unit_price' => $i[2], 'tax_rate' => 12], $items),
        ]);
        $orders->submit($po, $this->admin);
        $orders->approve($po->fresh() ?? $po, $this->company, $this->admin, 'Approved for the demo');

        return $po->fresh() ?? $po;
    }

    private function receive(PurchaseOrder $po, int $daysAgo, ?int $quantity = null): void
    {
        $lines = [];
        foreach ($po->lines()->get() as $l) {
            $lines[] = ['line_id' => $l->id, 'received' => $quantity ?? $l->quantity, 'accepted' => $quantity ?? $l->quantity];
        }
        app(ReceivingService::class)->receive($this->company, $po, $lines, CarbonImmutable::parse($this->ago($daysAgo)), $this->main()->id, 'Received at the main warehouse', $this->admin);
    }

    private function bill(PurchaseOrder $po, string $number, int $daysAgo, ?string $ewt): PurchaseInvoice
    {
        $invoices = app(PurchaseInvoices::class);
        $lines = [];
        foreach ($po->lines()->get() as $l) {
            $lines[] = ['line_id' => $l->id, 'quantity' => $l->quantity, 'unit_price' => $l->unit_price];
        }
        $invoice = $invoices->record($this->company, $po, $number, CarbonImmutable::parse($this->ago($daysAgo)), $lines, $ewt, $this->admin);

        // A bill that matches the order and receipt is released on its own; a held one needs a person to release it.
        return $invoice->status === PurchaseInvoice::ON_HOLD ? $invoices->release($this->company, $invoice, $this->admin) : $invoice;
    }

    private function purchases(): void
    {
        // 1. Purchase to stock to books, paid in full with 1% withholding tax.
        $urea = $this->approvedOrder('Agri Supply Center', [['UREA-50', 150, '1600']], 40);
        $this->receive($urea, 38);
        $invoice = $this->bill($urea, 'INV-AS-8812', 36, '1');
        app(PaymentService::class)->pay($this->company, $this->admin, $invoice->vendor_id, CarbonImmutable::parse($this->ago(20)), null, 'CHK-004505', [['invoice_id' => $invoice->id, 'amount' => (string) $invoice->net_payable]]);

        // 2. Received and billed, still owed: shows in payables and aging.
        $feeds = $this->approvedOrder('Luzon Feeds Inc.', [['FEED-HOG', 100, '1320'], ['FEED-CHK', 60, '1250']], 25);
        $this->receive($feeds, 23);
        $this->bill($feeds, 'INV-77812', 21, '1');

        // 3. Part of an order received: the rest is still expected.
        $boxes = $this->approvedOrder('PackRight Corp.', [['BOX-S', 1500, '11']], 12);
        $this->receive($boxes, 8, 1000);

        // 4. Approved, nothing received yet: shows as incoming goods in Inventory.
        $this->approvedOrder('NutriRice Mills', [['RICE-25', 200, '980']], 5);

        // 5. A requisition waiting for approval, and an order waiting for an approver.
        $requisitions = app(RequisitionService::class);
        $pr = $requisitions->create($this->company, $this->admin, ['department' => 'Warehouse', 'department_id' => Department::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => 'Warehouse'])->value('id'), 'need_by' => $this->today->addDays(14)->toDateString(), 'lines' => [['product_id' => $this->product('UREA-50')->id, 'quantity' => '120', 'unit_price' => '1600']]]);
        $requisitions->submit($pr, $this->admin);
        $orders = app(PurchaseOrders::class);
        $pending = $orders->create($this->company, $this->admin, ['vendor_id' => $this->contact('Golden Grain Trading')->id, 'order_date' => $this->ago(1), 'lines' => [['product_id' => $this->product('SUGAR-1')->id, 'quantity' => 800, 'unit_price' => '74', 'tax_rate' => 12]]]);
        $orders->submit($pending, $this->admin);
    }

    /**
     * @param  list<array{0: string, 1: int}>  $items  sku, quantity
     */
    private function order(string $customer, string $seller, array $items, int $daysAgo): SalesOrder
    {
        $orders = app(SalesOrders::class);
        $order = $orders->create($this->company, $this->admin, [
            'contact_id' => $this->contact($customer)->id, 'salesperson_id' => $this->person($seller)->id, 'order_date' => $this->ago($daysAgo), 'warehouse_id' => $this->main()->id,
            'delivery_address' => "{$customer}, Nueva Ecija", 'lines' => array_map(fn ($i) => ['product_id' => $this->product($i[0])->id, 'quantity' => (string) $i[1]], $items),
        ]);
        $orders->approve($this->company, $this->admin, $order);

        return $order->fresh() ?? $order;
    }

    /** Sends the order to Logistics and runs the delivery all the way: stock leaves and cost of goods sold is booked. */
    private function deliver(SalesOrder $order, Vehicle $vehicle): void
    {
        $number = app(SalesOrders::class)->sendToLogistics($this->company, $this->admin, $order);
        $delivery = Delivery::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'number' => $number])->firstOrFail();
        $service = app(DeliveryService::class);
        $service->markReady($this->company, $delivery);
        $service->schedule($delivery, $vehicle, null, $this->today->toDateString(), '08:00');
        $service->startLoading($delivery->fresh() ?? $delivery);
        $service->dispatch($delivery->fresh() ?? $delivery);
        $service->complete($this->company, $this->admin, $delivery->fresh() ?? $delivery);
    }

    private function invoice(SalesOrder $order, int $daysAgo): SalesInvoice
    {
        $invoices = app(SalesInvoices::class);
        $invoice = $invoices->createFromOrder($this->company, $this->admin, $order->fresh() ?? $order, CarbonImmutable::parse($this->ago($daysAgo)));
        $invoices->post($this->company, $this->admin, $invoice);

        return $invoice->fresh() ?? $invoice;
    }

    private function collect(SalesInvoice $invoice, ?string $amount, int $daysAgo, bool $deposit): void
    {
        $receipts = app(ReceiptService::class);
        $receipt = $receipts->record($this->company, $this->admin, $invoice->contact_id, CarbonImmutable::parse($this->ago($daysAgo)), null, 'Demo payment', [['invoice_id' => $invoice->id, 'amount' => $amount ?? $invoice->balance()]]);
        if ($deposit) {
            $receipts->deposit($this->company, $this->admin, $receipt, '11130', CarbonImmutable::parse($this->ago($daysAgo)));
        }
    }

    private function vehicle(string $plate): Vehicle
    {
        return Vehicle::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'plate' => $plate])->firstOrFail();
    }

    private function sales(): void
    {
        $truck = $this->vehicle('NEX 2468');

        // 1. Full cycle: order, reserve, deliver, invoice, paid, deposited. Counts toward Jenny's commission.
        $rice = $this->order('Barangay Dagat Coop', 'Jenny Ocampo', [['RICE-25', 40]], 18);
        $this->deliver($rice, $truck);
        $paid = $this->invoice($rice, 16);
        $this->collect($paid, null, 10, true);

        // 2. Delivered and invoiced, customer has not paid: receivables.
        $feeds = $this->order('Hacienda Luntian', 'Jenny Ocampo', [['FEED-HOG', 30]], 14);
        $this->deliver($feeds, $truck);
        $owed = $this->invoice($feeds, 12);
        $line = $owed->lines()->firstOrFail();
        app(CreditNoteService::class)->create($this->company, $this->admin, $owed, CarbonImmutable::parse($this->ago(8)), 'Two sacks arrived torn', [['invoice_line_id' => $line->id, 'quantity' => '2']]);

        // 3. Part paid, and the payment is still waiting to be deposited.
        $sugar = $this->order('Mabini Grocers', 'Grace Tan', [['SUGAR-1', 300], ['OIL-1L', 100]], 9);
        $this->deliver($sugar, $this->vehicle('NDA 5678'));
        $partial = $this->invoice($sugar, 7);
        $this->collect($partial, '20000.00', 3, false);

        // 4. Approved and reserved, delivery not scheduled yet: stock is promised but still in the warehouse.
        $this->order('Golden Farm', 'Carlo Dizon', [['FEED-CHK', 25]], 2);

        // 5. A delivery scheduled but not yet out.
        $queued = $this->order('Sta. Rosa Bakery', 'Grace Tan', [['SUGAR-1', 120]], 1);
        $number = app(SalesOrders::class)->sendToLogistics($this->company, $this->admin, $queued);
        $delivery = Delivery::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'number' => $number])->firstOrFail();
        app(DeliveryService::class)->markReady($this->company, $delivery);
        app(DeliveryService::class)->schedule($delivery, $this->vehicle('NBC 1234'), null, $this->today->addDay()->toDateString(), '09:00');

        // 6. Quotations: one sent, one still a draft.
        $quotes = app(QuotationService::class);
        foreach ([['Ernesto Valdez', [['RICE-50', 6]]], ['Lourdes Pascual', [['OIL-1L', 24], ['SUGAR-1', 20]]]] as $i => [$customer, $items]) {
            $q = $quotes->create($this->company, $this->admin, ['contact_id' => $this->contact($customer)->id, 'quote_date' => $this->today->toDateString(), 'valid_until' => $this->today->addDays(14)->toDateString(),
                'lines' => array_map(fn ($it) => ['product_id' => $this->product($it[0])->id, 'quantity' => (string) $it[1]], $items)]);
            if ($i === 0) {
                $quotes->send($q);
            }
        }
        unset($quotes);
        $this->commission();
    }

    private function commission(): void
    {
        $service = app(CommissionService::class);
        $commission = $service->generate($this->company, $this->admin, $this->person('Jenny Ocampo'), $this->today->startOfMonth());
        if (bccomp((string) $commission->amount, '0', 2) > 0) {
            $service->approve($this->company, $this->admin, $commission);
        }
    }

    private function accounting(): void
    {
        $assets = app(FixedAssetService::class);
        foreach ([['Machinery', 'Rice mill and grain dryer', '1400000', '100000', 120, 'SN RM-88213', 300], ['Transportation Equipment', 'Isuzu Elf, 6-wheeler truck', '1050000', '105000', 60, 'Plate NBC 1234', 200], ['Furniture, Fixtures and Equipment', 'Office furniture', '240000', '0', 120, null, 150]] as [$cat, $name, $cost, $salvage, $life, $serial, $days]) {
            $category = AssetCategory::withoutGlobalScopes()->where('company_id', $this->company->id)->where('name', 'like', explode(',', $cat)[0].'%')->firstOrFail();
            $assets->register($this->company, $this->admin, $category, $name, CarbonImmutable::parse($this->ago($days)), $cost, $salvage, $life, $serial, '11130');
        }
        $assets->runThrough($this->company, $this->admin, $this->today->startOfMonth()->subDay());

        $period = $this->today->startOfMonth();
        TaxFiling::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'form' => '2550Q', 'period_start' => $period->subMonths(2)->toDateString(), 'period_end' => $period->endOfMonth()->toDateString(), 'due_date' => $period->addMonth()->endOfMonth()->toDateString(), 'status' => 'draft', 'created_by' => $this->admin->id]);
        TaxFiling::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'form' => '0619-E', 'period_start' => $period->subMonth()->toDateString(), 'period_end' => $period->subDay()->toDateString(), 'due_date' => $period->addDays(9)->toDateString(), 'status' => 'draft', 'created_by' => $this->admin->id]);
    }
}
