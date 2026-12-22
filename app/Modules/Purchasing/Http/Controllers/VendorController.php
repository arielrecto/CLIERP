<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use Inertia\Inertia;
use Inertia\Response;

/** The vendors Purchasing deals with: who they are here, and how much is open with each. Profiles are kept in Contacts. */
class VendorController extends Controller
{
    use ResolvesCompany;

    public function __invoke(): Response
    {
        $this->company();
        $vendors = Contact::where('is_vendor', true)->orderBy('name')->get(['id', 'name', 'tin', 'withholding_atc', 'payment_term_id', 'is_active']);
        $open = PurchaseOrder::whereIn('status', [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED])->selectRaw('vendor_id, count(*) as n, sum(total) as value')->groupBy('vendor_id')->toBase()->get()->keyBy('vendor_id');
        $invoiced = PurchaseInvoice::where('status', PurchaseInvoice::POSTED)->selectRaw('vendor_id, sum(net_payable) as value')->groupBy('vendor_id')->toBase()->get()->keyBy('vendor_id');
        $last = PurchaseOrder::selectRaw('vendor_id, max(order_date) as d')->groupBy('vendor_id')->toBase()->get()->keyBy('vendor_id');

        $rows = $vendors->map(fn (Contact $v) => [
            'id' => $v->id, 'name' => $v->name, 'tin' => $v->tin, 'atc' => $v->withholding_atc, 'active' => $v->is_active,
            'open_orders' => (int) ($open[$v->id]->n ?? 0), 'open_value' => number_format((float) ($open[$v->id]->value ?? 0), 2, '.', ''),
            'payable' => number_format((float) ($invoiced[$v->id]->value ?? 0), 2, '.', ''), 'last_order' => $last[$v->id]->d ?? null,
        ])->values();

        return Inertia::render('purchasing/Vendors', [
            'vendors' => $rows,
            'totals' => [
                'active' => $vendors->where('is_active', true)->count(),
                'with_tin' => $vendors->where('is_active', true)->filter(fn (Contact $v): bool => $v->tin !== null && $v->tin !== '')->count(),
                'payable' => number_format((float) $rows->sum('payable'), 2, '.', ''),
                'open_orders' => $rows->sum('open_orders'),
            ],
        ]);
    }
}
