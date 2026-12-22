<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_count_id
 * @property int $product_id
 * @property numeric-string $system_quantity
 * @property numeric-string|null $counted_quantity
 * @property numeric-string|null $variance_quantity
 * @property numeric-string|null $variance_value
 */
class StockCountLine extends Model
{
    public $timestamps = false;

    protected $table = 'stock_count_lines';

    protected $fillable = ['stock_count_id', 'product_id', 'system_quantity', 'counted_quantity', 'variance_quantity', 'variance_value'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['system_quantity' => 'decimal:4', 'counted_quantity' => 'decimal:4', 'variance_quantity' => 'decimal:4', 'variance_value' => 'decimal:2'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
