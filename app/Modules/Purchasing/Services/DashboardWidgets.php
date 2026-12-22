<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;

/** What Purchasing adds to the Dashboard. */
class DashboardWidgets
{
    /** @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>} */
    public function for(Company $company, User $user): array
    {
        $orders = PurchaseOrder::withoutGlobalScopes()->where('company_id', $company->id);
        $open = (clone $orders)->whereIn('status', [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED]);
        $openCount = (clone $open)->count();
        $openValue = (string) (clone $open)->sum('total');
        $forApproval = (clone $orders)->where('status', PurchaseOrder::FOR_APPROVAL)->orderBy('id')->limit(5)->get(['number', 'total']);
        $pendingReq = Requisition::withoutGlobalScopes()->where(['company_id' => $company->id, 'status' => Requisition::PENDING])->count();
        $held = PurchaseInvoice::withoutGlobalScopes()->where(['company_id' => $company->id, 'status' => PurchaseInvoice::ON_HOLD])->orderBy('id')->limit(5)->get(['vendor_invoice_no', 'total']);

        $attention = [];
        foreach ($forApproval as $po) {
            $attention[] = ['title' => "{$po->number} is waiting for approval", 'detail' => 'Purchase order · ₱'.number_format((float) $po->total, 2), 'status' => 'for_approval', 'href' => '/purchasing/orders?status=for_approval'];
        }
        foreach ($held as $inv) {
            $attention[] = ['title' => "Vendor invoice {$inv->vendor_invoice_no} is on hold", 'detail' => 'Three-way match failed · ₱'.number_format((float) $inv->total, 2), 'status' => 'on_hold', 'href' => '/purchasing/invoices'];
        }

        return [
            'kpis' => [
                ['label' => 'Open purchase orders', 'value' => (string) $openCount, 'note' => '₱'.number_format((float) $openValue, 2).' still to receive', 'icon' => 'shopping-cart'],
                ['label' => 'Requisitions pending', 'value' => (string) $pendingReq, 'note' => $pendingReq > 0 ? 'Awaiting a decision' : 'All decided', 'icon' => 'clipboard-list', 'warn' => $pendingReq > 0],
            ],
            'attention' => $attention,
        ];
    }
}
