<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $rfq_id
 * @property int $product_id
 * @property numeric-string $quantity
 * @property int|null $unit_id
 * @property numeric-string $factor
 */
class RfqLine extends Model
{
    public $timestamps = false;

    protected $table = 'rfq_lines';

    protected $fillable = ['rfq_id', 'product_id', 'quantity', 'unit_id', 'factor'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'factor' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
