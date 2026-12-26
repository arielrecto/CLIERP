<?php

namespace App\Modules\Sales\Services;

use App\Modules\Foundation\Contracts\StockReservations;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Sales\Models\SalesOrder;

/** Stock promised to approved sales orders, until it is delivered. Inventory reads this to work out what is available. */
class OrderReservations implements StockReservations
{
    public function __construct(private CompanyModules $modules) {}

    public function reserved(Company $company): array
    {
        if (! $this->modules->isEnabled($company, 'sales')) {
            return [];
        }
        $out = [];
        $orders = SalesOrder::withoutGlobalScopes()->with(['lines.product', 'customer'])->where('company_id', $company->id)
            ->whereIn('status', SalesOrder::OPEN)->whereNotNull('warehouse_id')->orderBy('delivery_date')->orderBy('id')->get();
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                if (! $line->product?->is_stocked || $order->warehouse_id === null) {
                    continue;
                }
                $left = bcsub($line->baseQuantity(), SalesMath::decimal($line->delivered_quantity), 4);
                if (bccomp($left, '0', 4) > 0) {
                    $out[] = [
                        'product_id' => $line->product_id, 'warehouse_id' => $order->warehouse_id, 'quantity' => $left, 'reference' => $order->number,
                        'party' => $order->customer?->name, 'scheduled' => $order->delivery_date?->toDateString(), 'status' => $order->status, 'href' => "/sales/orders/{$order->id}",
                    ];
                }
            }
        }

        return $out;
    }
}
