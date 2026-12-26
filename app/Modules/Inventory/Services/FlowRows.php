<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;

/**
 * Incoming and outgoing lines ready to show: each with its item, unit and warehouse named. The Overview cards
 * show the first few; the Incoming and Outgoing lists show them all.
 */
class FlowRows
{
    public function __construct(private StockFlow $flow) {}

    /** @return list<array{sku: string|null, name: string|null, unit: string|null, quantity: numeric-string, reference: string, party: string|null, href: string, expected: string|null, late: bool}> */
    public function incoming(Company $company): array
    {
        $lines = $this->flow->incomingLines($company);
        $products = $this->products(array_column($lines, 'product_id'));
        $today = now($company->timezone)->toDateString();

        return array_map(fn (array $l) => [...$this->item($products, $l['product_id']), 'quantity' => $l['quantity'], 'reference' => $l['reference'], 'party' => $l['party'], 'href' => $l['href'], 'expected' => $l['expected'], 'late' => $l['expected'] !== null && $l['expected'] < $today], $lines);
    }

    /** @return list<array{sku: string|null, name: string|null, unit: string|null, quantity: numeric-string, reference: string, party: string|null, href: string, scheduled: string|null, status: string, warehouse: string|null}> */
    public function outgoing(Company $company): array
    {
        $lines = $this->flow->outgoingLines($company);
        $products = $this->products(array_column($lines, 'product_id'));
        $warehouses = Warehouse::pluck('code', 'id');

        return array_map(fn (array $l) => [...$this->item($products, $l['product_id']), 'quantity' => $l['quantity'], 'reference' => $l['reference'], 'party' => $l['party'], 'href' => $l['href'], 'scheduled' => $l['scheduled'], 'status' => $l['status'], 'warehouse' => $warehouses[$l['warehouse_id']] ?? null], $lines);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, Product>
     */
    private function products(array $ids): array
    {
        return Product::with('baseUnit:id,abbreviation')->whereIn('id', array_unique($ids))->get()->keyBy('id')->all();
    }

    /**
     * @param  array<int, Product>  $products
     * @return array{sku: string|null, name: string|null, unit: string|null}
     */
    private function item(array $products, int $id): array
    {
        $p = $products[$id] ?? null;

        return ['sku' => $p?->sku, 'name' => $p?->name, 'unit' => $p?->baseUnit?->abbreviation];
    }
}
