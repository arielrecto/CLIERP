<?php

namespace App\Modules\Logistics\Services;

use App\Modules\Foundation\Contracts\StockReservations;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Logistics\Models\Delivery;

/** Stock promised to deliveries that have not left yet, as Inventory sees it. */
class DeliveryReservations implements StockReservations
{
    public function __construct(private CompanyModules $modules) {}

    public function reserved(Company $company): array
    {
        if (! $this->modules->isEnabled($company, 'logistics')) {
            return [];
        }
        $out = [];
        $deliveries = Delivery::withoutGlobalScopes()->with('lines')->where('company_id', $company->id)->whereIn('status', Delivery::RESERVING)->orderBy('scheduled_for')->orderBy('id')->get();
        foreach ($deliveries as $d) {
            foreach ($d->lines as $line) {
                $out[] = [
                    'product_id' => $line->product_id, 'warehouse_id' => $d->warehouse_id, 'quantity' => DeliveryMath::decimal($line->quantity),
                    'reference' => $d->number, 'party' => $d->customer_name, 'scheduled' => $d->scheduled_for->toDateString(), 'status' => $d->status, 'href' => '/logistics/deliveries',
                ];
            }
        }

        return $out;
    }
}
