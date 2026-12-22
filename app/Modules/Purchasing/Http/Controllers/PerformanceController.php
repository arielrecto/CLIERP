<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use Inertia\Inertia;
use Inertia\Response;

/** Scores each vendor from what actually happened: on-time receipts, accepted quality and price movement. */
class PerformanceController extends Controller
{
    use ResolvesCompany;

    public function __invoke(): Response
    {
        $this->company();
        $since = now()->subDays(90)->toDateString();
        $scores = [];

        $receipts = GoodsReceipt::with(['order:id,vendor_id,expected_date', 'order.vendor:id,name', 'lines:id,goods_receipt_id,received_quantity,accepted_quantity'])->whereDate('receipt_date', '>=', $since)->get();
        foreach ($receipts as $gr) {
            $vendor = $gr->order->vendor?->name;
            if (! $vendor) {
                continue;
            }
            $s = &$scores[$vendor];
            $s ??= ['vendor' => $vendor, 'receipts' => 0, 'timed' => 0, 'on_time' => 0, 'received' => '0', 'accepted' => '0'];
            $s['receipts']++;
            if ($gr->order->expected_date) {
                $s['timed']++;
                $s['on_time'] += $gr->receipt_date->lte($gr->order->expected_date) ? 1 : 0;
            }
            foreach ($gr->lines as $l) {
                $s['received'] = bcadd($s['received'], (string) $l->received_quantity, 4);
                $s['accepted'] = bcadd($s['accepted'], (string) $l->accepted_quantity, 4);
            }
            unset($s);
        }

        // Price change: per item, the latest unit price against the earliest we paid this vendor (per base unit).
        $changes = [];
        $lines = PurchaseOrderLine::with(['order:id,vendor_id,order_date,status', 'order.vendor:id,name'])->whereHas('order', fn ($q) => $q->whereNotIn('status', ['draft', 'rejected', 'cancelled']))->orderBy('id')->get();
        $perItem = [];
        foreach ($lines as $l) {
            if ($l->order->vendor) {
                $perItem[$l->order->vendor->name][$l->product_id][] = bcdiv((string) $l->unit_price, (string) $l->factor, 6);
            }
        }
        foreach ($perItem as $vendor => $items) {
            $pcts = [];
            foreach ($items as $prices) {
                if (count($prices) >= 2 && bccomp($prices[0], '0', 6) > 0) {
                    $pcts[] = (float) bcmul(bcdiv(bcsub((string) end($prices), $prices[0], 6), $prices[0], 6), '100', 2);
                }
            }
            if ($pcts) {
                $changes[$vendor] = round(array_sum($pcts) / count($pcts), 1);
            }
        }

        $rows = collect($scores)->map(fn ($s) => [
            'vendor' => $s['vendor'], 'receipts' => $s['receipts'],
            'on_time' => $s['timed'] ? round($s['on_time'] / $s['timed'] * 100, 1) : null,
            'quality' => bccomp($s['received'], '0', 4) > 0 ? round((float) bcmul(bcdiv($s['accepted'], $s['received'], 6), '100', 4), 1) : null,
        ])->sortBy('vendor')->values();

        return Inertia::render('purchasing/Performance', [
            'scores' => $rows,
            'priceChanges' => collect($changes)->map(fn ($pct, $vendor) => ['vendor' => $vendor, 'change' => $pct])->sortBy('vendor')->values(),
            'windowDays' => 90,
        ]);
    }
}
