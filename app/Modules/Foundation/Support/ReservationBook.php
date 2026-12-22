<?php

namespace App\Modules\Foundation\Support;

use App\Modules\Foundation\Contracts\StockReservations;
use App\Modules\Foundation\Models\Company;
use Illuminate\Contracts\Foundation\Application;

/**
 * Every module that promises stock (sales orders, deliveries) tags its reservations as 'stock.reservations';
 * this reads them all as one. With none installed there is simply nothing reserved.
 */
final class ReservationBook implements StockReservations
{
    public const TAG = 'stock.reservations';

    public function __construct(private Application $app) {}

    public function reserved(Company $company): array
    {
        $all = [];
        foreach ($this->app->tagged(self::TAG) as $source) {
            if ($source instanceof StockReservations) {
                array_push($all, ...$source->reserved($company));
            }
        }

        return $all;
    }
}
