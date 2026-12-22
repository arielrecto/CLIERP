<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use Inertia\Inertia;
use Inertia\Response;

/** The module's landing tab: where documents are in the procure-to-pay pipeline. */
class OverviewController extends Controller
{
    use ResolvesCompany;

    public function __invoke(): Response
    {
        $this->company();
        $po = fn (string ...$s) => PurchaseOrder::whereIn('status', $s)->count();
        $openValue = (string) PurchaseOrder::whereIn('status', [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED])->sum('total');
        $month = now()->startOfMonth()->toDateString();

        return Inertia::render('purchasing/Overview', [
            'flow' => [
                'requisitions' => Requisition::where('status', Requisition::PENDING)->count(),
                'forApproval' => $po(PurchaseOrder::FOR_APPROVAL),
                'toReceive' => $po(PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED),
                'receipts' => GoodsReceipt::whereDate('receipt_date', '>=', $month)->count(),
                'held' => PurchaseInvoice::where('status', PurchaseInvoice::ON_HOLD)->count(),
            ],
            'openValue' => number_format((float) $openValue, 2, '.', ''),
            'spendThisMonth' => number_format((float) PurchaseInvoice::where('status', PurchaseInvoice::POSTED)->whereDate('invoice_date', '>=', $month)->sum('total'), 2, '.', ''),
            'recent' => PurchaseOrder::with('vendor:id,name')->orderByDesc('id')->limit(6)->get()->map(fn (PurchaseOrder $o) => [
                'number' => $o->number, 'vendor' => $o->vendor?->name, 'date' => $o->order_date->toDateString(), 'total' => (string) $o->total, 'status' => $o->status,
            ]),
        ]);
    }
}
