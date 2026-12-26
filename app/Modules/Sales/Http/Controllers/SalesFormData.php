<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use App\Modules\Sales\Models\CustomerProfile;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;

/** The pick-lists the quotation and order forms share. */
final class SalesFormData
{
    public function __construct(private WarehouseDirectory $warehouses) {}

    /** @return array{customers: list<array{id: int, name: string, type: string}>, products: list<array{id: int, sku: string, name: string, list_price: string, unit: string|null, unit_id: int, units: list<array{id: int, unit: string, factor: numeric-string}>, stocked: bool}>, warehouses: list<array{id: int, code: string, name: string, is_default: bool}>} */
    public function for(Company $company): array
    {
        $types = CustomerProfile::pluck('customer_type', 'contact_id');
        $customers = [];
        foreach (Contact::where(['is_customer' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name', 'is_member']) as $c) {
            $customers[] = ['id' => $c->id, 'name' => $c->name, 'type' => $types[$c->id] ?? ($c->is_member ? 'member' : 'trade')];
        }
        $products = [];
        foreach (Product::with('salesUnit:id,abbreviation', 'baseUnit:id,abbreviation', 'purchaseUnit:id,abbreviation')->where(['can_sell' => true, 'is_active' => true])->orderBy('sku')->get() as $p) {
            $products[] = [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'list_price' => (string) $p->list_price, 'unit' => ($p->salesUnit ?? $p->baseUnit)->abbreviation,
                'unit_id' => $p->salesUnitId(), 'units' => $p->unitOptions(), 'stocked' => $p->is_stocked,
            ];
        }

        return ['customers' => $customers, 'products' => $products, 'warehouses' => $this->warehouses->enabledFor($company) ? $this->warehouses->active($company) : []];
    }

    /** @return list<array{product_id: int, sku: string|null, name: string|null, unit_id: int, unit: string|null, quantity: string, free: string, price: string, amount: string, tax: string, rule: string|null, delivered: string}> */
    public static function lines(SalesOrder|Quotation $doc): array
    {
        $out = [];
        $units = Unit::query()->whereIn('id', $doc->lines->pluck('unit_id')->filter()->all())->pluck('abbreviation', 'id');
        foreach ($doc->lines as $l) {
            // Lines saved before units could be picked carry none: they were in the item's sales unit.
            $unitId = $l->unit_id ?? $l->product->salesUnitId();
            $out[] = [
                'product_id' => $l->product_id, 'sku' => $l->product?->sku, 'name' => $l->product?->name,
                'unit_id' => $unitId, 'unit' => $units[$unitId] ?? ($l->product->salesUnit ?? $l->product->baseUnit)->abbreviation,
                'quantity' => (string) $l->quantity, 'free' => (string) $l->free_quantity, 'price' => (string) $l->unit_price, 'amount' => (string) $l->amount, 'tax' => (string) $l->tax, 'rule' => $l->rule_name,
                'delivered' => $l instanceof SalesOrderLine ? (string) $l->delivered_quantity : '0.0000',
            ];
        }

        return $out;
    }
}
