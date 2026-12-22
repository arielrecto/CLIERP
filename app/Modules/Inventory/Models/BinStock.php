<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $bin_location_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property numeric-string $quantity
 */
class BinStock extends Model
{
    use BelongsToCompany;

    protected $table = 'bin_stocks';

    protected $fillable = ['company_id', 'bin_location_id', 'warehouse_id', 'product_id', 'quantity'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    /** @return BelongsTo<BinLocation, $this> */
    public function bin(): BelongsTo
    {
        return $this->belongsTo(BinLocation::class, 'bin_location_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
