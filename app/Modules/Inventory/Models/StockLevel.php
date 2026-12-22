<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $product_id
 * @property int $warehouse_id
 * @property numeric-string $min_level
 * @property numeric-string $max_level
 */
class StockLevel extends Model
{
    use BelongsToCompany;

    protected $table = 'stock_levels';

    protected $fillable = ['company_id', 'product_id', 'warehouse_id', 'min_level', 'max_level'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['min_level' => 'decimal:4', 'max_level' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
