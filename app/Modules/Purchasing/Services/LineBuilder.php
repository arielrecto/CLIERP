<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Product;

/** Turns submitted lines into rows: checks each item can be bought, snapshots its unit conversion and tax. */
class LineBuilder
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<array{product_id: int, quantity: numeric-string, unit_id: int|null, factor: numeric-string, unit_price: numeric-string, tax_rate: numeric-string, amount: numeric-string, tax: numeric-string}>
     */
    public function build(Company $company, array $lines, bool $withTax = true): array
    {
        if ($lines === []) {
            throw new PurchasingException('Add at least one line.');
        }
        $products = Product::withoutGlobalScopes()->where('company_id', $company->id)->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');

        $rows = [];
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $product = $products->get((int) $line['product_id']);
            if (! $product) {
                throw new PurchasingException("Line {$n}: the item does not exist.");
            }
            if (! $product->is_active || ! $product->can_buy) {
                throw new PurchasingException("Line {$n}: {$product->sku} cannot be purchased.");
            }
            $quantity = $this->decimal($line['quantity'], 4);
            $price = $this->decimal($line['unit_price'], 4);
            if (bccomp($quantity, '0', 4) <= 0) {
                throw new PurchasingException("Line {$n}: the quantity must be greater than zero.");
            }
            if (bccomp($price, '0', 4) < 0) {
                throw new PurchasingException("Line {$n}: the price cannot be negative.");
            }
            $rate = $withTax ? $this->decimal($line['tax_rate'] ?? 0, 4) : '0.0000';
            // Orders are placed in the purchase unit when the item has one (25 kg sacks), otherwise in the base unit.
            $unitId = $product->purchase_unit_id;
            $factor = $unitId ? (string) $product->purchase_factor : '1.0000';

            $rows[] = ['product_id' => $product->id, 'quantity' => $quantity, 'unit_id' => $unitId, 'factor' => $factor, 'unit_price' => $price, 'tax_rate' => $rate] + DocumentMath::line($quantity, $price, $rate);
        }

        return $rows;
    }

    /** @return numeric-string */
    private function decimal(mixed $value, int $scale): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        if (! is_numeric($s)) {
            throw new PurchasingException('Quantities and prices must be numbers.');
        }

        return bcadd($s, '0', $scale);
    }
}
