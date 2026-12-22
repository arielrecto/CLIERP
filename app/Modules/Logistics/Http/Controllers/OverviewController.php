<?php

namespace App\Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use Inertia\Inertia;
use Inertia\Response;

/** Logistics' landing tab: what is moving today and the state of the fleet. */
class OverviewController extends Controller
{
    use ResolvesCompany;

    public function __invoke(): Response
    {
        $company = $this->company();
        $today = now($company->timezone)->toDateString();
        $month = now($company->timezone)->startOfMonth()->toDateString();
        $counts = Delivery::toBase()->selectRaw('status, count(*) as n')->where('company_id', $company->id)->groupBy('status')->pluck('n', 'status');
        $count = fn (string $s): int => (int) ($counts[$s] ?? 0);
        $vehicles = Vehicle::where('is_active', true)->orderBy('plate')->get();

        return Inertia::render('logistics/Overview', [
            'kpis' => [
                'today' => Delivery::whereDate('scheduled_for', $today)->whereIn('status', [Delivery::DRAFT, ...Delivery::RESERVING])->count(),
                'in_transit' => $count(Delivery::IN_TRANSIT),
                'to_load' => $count(Delivery::READY) + $count(Delivery::LOADING),
                'delivered' => Delivery::where('status', Delivery::DELIVERED)->whereDate('delivered_at', '>=', $month)->count(),
                'failed' => $count(Delivery::FAILED),
            ],
            'pipeline' => collect([Delivery::DRAFT, Delivery::READY, Delivery::LOADING, Delivery::IN_TRANSIT, Delivery::DELIVERED, Delivery::FAILED])->map(fn (string $s) => ['status' => $s, 'count' => $count($s)])->values(),
            'onRoad' => Delivery::with('vehicle:id,plate')->whereIn('status', [Delivery::LOADING, Delivery::IN_TRANSIT])->orderBy('scheduled_for')->orderBy('id')->limit(8)->get()->map(fn (Delivery $d) => [
                'number' => $d->number, 'customer' => $d->customer_name, 'address' => $d->address, 'vehicle' => $d->vehicle?->plate, 'driver' => $d->driver, 'status' => $d->status,
            ]),
            'fleet' => $vehicles->map(fn (Vehicle $v) => ['plate' => $v->plate, 'description' => $v->description, 'status' => $v->status, 'driver' => $v->driver]),
        ]);
    }
}
