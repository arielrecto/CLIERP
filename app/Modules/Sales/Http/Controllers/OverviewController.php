<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use Inertia\Inertia;
use Inertia\Response;

/** Sales' landing tab: the order-to-cash pipeline and the best customers. */
class OverviewController extends Controller
{
    use ResolvesCompany;

    public function __invoke(): Response
    {
        $company = $this->company();
        $year = now($company->timezone)->startOfYear()->toDateString();
        $q = Quotation::toBase()->selectRaw('status, count(*) as n')->where('company_id', $company->id)->groupBy('status')->pluck('n', 'status');
        $o = SalesOrder::toBase()->selectRaw('status, count(*) as n, sum(total) as value')->where('company_id', $company->id)->groupBy('status')->get()->keyBy('status');
        $orders = fn (string $s): int => (int) ($o[$s]->n ?? 0);
        $open = SalesOrder::whereIn('status', SalesOrder::OPEN);

        return Inertia::render('sales/Overview', [
            'kpis' => [
                'open_orders' => $orders(SalesOrder::APPROVED) + $orders(SalesOrder::PARTIALLY_DELIVERED),
                'open_value' => (string) (clone $open)->sum('total'),
                'quotations' => (int) ($q[Quotation::DRAFT] ?? 0) + (int) ($q[Quotation::SENT] ?? 0),
                'to_approve' => $orders(SalesOrder::DRAFT),
                'delivered_value' => (string) SalesOrder::where('status', SalesOrder::DELIVERED)->whereDate('order_date', '>=', $year)->sum('total'),
            ],
            'pipeline' => [
                ['label' => 'Quotations out', 'count' => (int) ($q[Quotation::DRAFT] ?? 0) + (int) ($q[Quotation::SENT] ?? 0), 'href' => '/sales/quotations'],
                ['label' => 'Accepted, to convert', 'count' => (int) ($q[Quotation::ACCEPTED] ?? 0), 'href' => '/sales/quotations', 'hot' => (int) ($q[Quotation::ACCEPTED] ?? 0) > 0],
                ['label' => 'Orders to approve', 'count' => $orders(SalesOrder::DRAFT), 'href' => '/sales/orders?status=draft', 'hot' => $orders(SalesOrder::DRAFT) > 0],
                ['label' => 'Approved, to deliver', 'count' => $orders(SalesOrder::APPROVED), 'href' => '/sales/orders?status=approved'],
                ['label' => 'Partly delivered', 'count' => $orders(SalesOrder::PARTIALLY_DELIVERED), 'href' => '/sales/orders?status=partially_delivered'],
                ['label' => 'Delivered', 'count' => $orders(SalesOrder::DELIVERED), 'href' => '/sales/orders?status=delivered'],
            ],
            'topCustomers' => SalesOrder::toBase()->where('company_id', $company->id)->whereNot('status', SalesOrder::CANCELLED)->whereNot('status', SalesOrder::DRAFT)->whereDate('order_date', '>=', $year)
                ->selectRaw('contact_id, sum(total) as value')->groupBy('contact_id')->orderByDesc('value')->limit(5)->get()
                ->map(fn ($r) => ['name' => Contact::withoutGlobalScopes()->whereKey($r->contact_id)->value('name'), 'value' => (string) $r->value]),
        ]);
    }
}
