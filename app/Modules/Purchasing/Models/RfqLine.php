<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $rfq_id
 * @property int $product_id
 * @property numeric-string $quantity
 */
class RfqLine extends Model
{
    public $timestamps = false;

    protected $table = 'rfq_lines';

    protected $fillable = ['rfq_id', 'product_id', 'quantity'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
