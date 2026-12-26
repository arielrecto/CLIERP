<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Product;

/** Turns submitted lines into rows: checks each item can be bought, snapshots its unit conversion and tax. */
class LineBuilder
{
    public function __construct(private AgreementService $agreements) {}

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<array{product_id: int, quantity: numeric-string, unit_id: int, factor: numeric-string, unit_price: numeric-string, tax_rate: numeric-string, amount: numeric-string, tax: numeric-string}>
     */
    public function build(Company $company, array $lines, bool $withTax = true, ?int $vendorId = null, ?string $date = null): array
    {
        if ($lines === []) {
            throw new PurchasingException('Add at least one line.');
        }
        $products = Product::withoutGlobalScopes()->with(['baseUnit', 'purchaseUnit', 'salesUnit'])->where('company_id', $company->id)->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');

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
            $quantity = DocumentMath::decimal($line['quantity'], 4);
            $quantityOk = is_numeric($line['quantity'] ?? null);
            // The line's unit: the one picked, else the item's purchase unit (25 kg sacks), else its base unit.
            $unitId = is_numeric($line['unit_id'] ?? null) ? (int) $line['unit_id'] : $product->purchaseUnitId();
            $factor = $product->factorFor($unitId) ?? throw new PurchasingException("Line {$n}: {$product->sku} is not bought in that unit. Pick one of its units.");
            $usual = $product->factorFor($product->purchaseUnitId()) ?? '1.0000';
            $given = $line['unit_price'] ?? null;
            if (($given === null || $given === '') && $vendorId !== null && $quantityOk) {
                // No price typed: use what an agreement with this vendor says for this quantity, in the line's unit.
                $inUsual = bcdiv(bcmul($quantity, $factor, 8), $usual, 4);
                $agreed = $this->agreements->priceFor($company, $vendorId, (int) $line['product_id'], $inUsual, $date ?? now($company->timezone)->toDateString());
                if ($agreed === null) {
                    throw new PurchasingException("Line {$n}: enter a price; no agreement sets one for this item.");
                }
                $given = bcdiv(bcmul(DocumentMath::decimal($agreed, 4), $factor, 8), $usual, 4);
            }
            $price = DocumentMath::decimal($given, 4);
            if (bccomp($quantity, '0', 4) <= 0) {
                throw new PurchasingException("Line {$n}: the quantity must be greater than zero.");
            }
            if (bccomp($price, '0', 4) < 0) {
                throw new PurchasingException("Line {$n}: the price cannot be negative.");
            }
            $rate = $withTax ? DocumentMath::decimal($line['tax_rate'] ?? 0, 4) : '0.0000';

            $rows[] = ['product_id' => $product->id, 'quantity' => $quantity, 'unit_id' => $unitId, 'factor' => $factor, 'unit_price' => $price, 'tax_rate' => $rate] + DocumentMath::line($quantity, $price, $rate);
        }

        return $rows;
    }
}
