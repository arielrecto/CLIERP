<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Inventory\Models\StockMovement;
use Inertia\Inertia;
use Inertia\Response;

/** Stock written off: every negative adjustment, by cause and month. The GL side (51200) comes from the same movements. */
class LossController extends Controller
{
    use ResolvesCompany;

    public function __invoke(): Response
    {
        $company = $this->company();
        $year = now($company->timezone)->year;
        $loss = fn () => StockMovement::where('type', 'adjustment')->where('value', '<', 0);

        $yearRows = $loss()->whereBetween('movement_date', ["{$year}-01-01", "{$year}-12-31"])->get(['movement_date', 'reason', 'value']);
        $months = array_fill(1, 12, 0.0);
        $causes = [];
        foreach ($yearRows as $m) {
            $v = abs((float) $m->value);
            $months[$m->movement_date->month] += $v;
            $causes[(string) $m->reason] = ($causes[(string) $m->reason] ?? 0) + $v;
        }
        arsort($causes);
        $thisMonth = $months[now($company->timezone)->month];
        $lastMonth = $months[max(1, now($company->timezone)->subMonth()->month)] ?? 0;

        return Inertia::render('inventory/Losses', [
            'year' => $year,
            'total' => number_format(array_sum($months), 2, '.', ''),
            'thisMonth' => number_format($thisMonth, 2, '.', ''),
            'lastMonth' => number_format(now($company->timezone)->month === 1 ? 0 : $lastMonth, 2, '.', ''),
            'months' => array_map(fn ($v) => round($v, 2), array_values($months)),
            'causes' => collect($causes)->map(fn ($v, $k) => ['reason' => $k, 'value' => round($v, 2)])->values(),
            'register' => $loss()->with(['product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation', 'warehouse:id,code'])->orderByDesc('movement_date')->orderByDesc('id')->limit(30)->get()->map(fn (StockMovement $m) => [
                'date' => $m->movement_date->toDateString(), 'reference' => $m->reference, 'name' => $m->product?->name, 'warehouse' => $m->warehouse?->code, 'reason' => $m->reason,
                'quantity' => ltrim((string) $m->quantity, '-'), 'unit' => $m->product?->baseUnit?->abbreviation, 'value' => ltrim((string) $m->value, '-'), 'note' => $m->note,
            ]),
        ]);
    }
}
