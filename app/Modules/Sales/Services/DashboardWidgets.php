<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;

/** What Sales adds to the Dashboard. */
class DashboardWidgets
{
    /** @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>} */
    public function for(Company $company, User $user): array
    {
        $orders = SalesOrder::withoutGlobalScopes()->where('company_id', $company->id);
        $open = (clone $orders)->whereIn('status', SalesOrder::OPEN);
        $openValue = (string) (clone $open)->sum('total');
        $drafts = (clone $orders)->where('status', SalesOrder::DRAFT)->orderBy('id')->limit(5)->get(['number', 'total']);
        $accepted = Quotation::withoutGlobalScopes()->where(['company_id' => $company->id, 'status' => Quotation::ACCEPTED])->orderBy('id')->limit(5)->get(['number', 'total']);

        $attention = [];
        foreach ($accepted as $q) {
            $attention[] = ['title' => "{$q->number} was accepted", 'detail' => 'Turn it into a sales order · ₱'.number_format((float) $q->total, 2), 'status' => 'accepted', 'href' => '/sales/quotations'];
        }
        foreach ($drafts as $o) {
            $attention[] = ['title' => "{$o->number} is waiting for approval", 'detail' => 'Sales order · ₱'.number_format((float) $o->total, 2), 'status' => 'draft', 'href' => '/sales/orders?status=draft'];
        }

        return [
            'kpis' => [['label' => 'Open sales orders', 'value' => (string) (clone $open)->count(), 'note' => '₱'.number_format((float) $openValue, 2).' still to deliver', 'icon' => 'shopping-bag']],
            'attention' => $attention,
        ];
    }
}
