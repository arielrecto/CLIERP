<?php

namespace App\Modules\Sales\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Product;

/** Turns submitted lines into rows: prices each from the price rules unless a price was typed, and snapshots unit and VAT. */
class SalesLineBuilder
{
    public function __construct(private PriceEngine $prices) {}

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<array{product_id: int, quantity: numeric-string, free_quantity: numeric-string, unit_id: int, factor: numeric-string, unit_price: numeric-string, tax_rate: numeric-string, amount: numeric-string, tax: numeric-string, rule_name: string|null}>
     */
    public function build(Company $company, array $lines, ?int $contactId, string $date): array
    {
        if ($lines === []) {
            throw new SalesException('Add at least one line.');
        }
        $products = Product::withoutGlobalScopes()->with(['baseUnit', 'purchaseUnit', 'salesUnit'])->where('company_id', $company->id)->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $defaultRate = $company->tax_class === 'vat' ? '12.0000' : '0.0000';

        $rows = [];
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $product = $products->get((int) $line['product_id']);
            if (! $product) {
                throw new SalesException("Line {$n}: the item does not exist.");
            }
            if (! $product->is_active || ! $product->can_sell) {
                throw new SalesException("Line {$n}: {$product->sku} cannot be sold.");
            }
            $quantity = SalesMath::decimal($line['quantity'] ?? null);
            if (bccomp($quantity, '0', 4) <= 0) {
                throw new SalesException("Line {$n}: the quantity must be greater than zero.");
            }
            // The line's unit: the one picked, else the item's sales unit, else its base unit.
            $unitId = is_numeric($line['unit_id'] ?? null) ? (int) $line['unit_id'] : $product->salesUnitId();
            $factor = $product->factorFor($unitId) ?? throw new SalesException("Line {$n}: {$product->sku} is not sold in that unit. Pick one of its units.");

            $given = $line['unit_price'] ?? null;
            if ($given === null || $given === '') {
                $quote = $this->prices->quoteIn($company, $contactId, $product, $quantity, $date, $factor);
                if (bccomp($quote['list'], '0', 4) <= 0) {
                    throw new SalesException("Line {$n}: {$product->sku} has no list price. Set one on the product or type a price.");
                }
                [$price, $free, $rule] = [$quote['unit'], $quote['free'], $quote['rule']];
            } else {
                [$price, $free, $rule] = [SalesMath::decimal($given), '0.0000', null];
                if (bccomp($price, '0', 4) < 0) {
                    throw new SalesException("Line {$n}: the price cannot be negative.");
                }
            }
            $rate = isset($line['tax_rate']) && $line['tax_rate'] !== '' ? SalesMath::decimal($line['tax_rate']) : $defaultRate;

            $rows[] = ['product_id' => $product->id, 'quantity' => $quantity, 'free_quantity' => $free, 'unit_id' => $unitId, 'factor' => $factor, 'unit_price' => $price, 'tax_rate' => $rate, 'rule_name' => $rule]
                + SalesMath::line($quantity, $price, $rate);
        }

        return $rows;
    }
}
