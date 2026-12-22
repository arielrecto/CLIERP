<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One row of the stock ledger. Rows are never edited or deleted; a wrong movement is answered by a new one.
 *
 * @property int $id
 * @property int $product_id
 * @property int $warehouse_id
 * @property Carbon $movement_date
 * @property string $type
 * @property string|null $reason
 * @property numeric-string $quantity
 * @property numeric-string $unit_cost
 * @property numeric-string $value
 * @property numeric-string $balance_quantity
 * @property numeric-string $balance_value
 * @property string $reference
 * @property string|null $note
 */
class StockMovement extends Model
{
    use BelongsToCompany;

    public const TYPES = ['opening', 'receipt', 'issue', 'vendor_return', 'delivery', 'transfer_in', 'transfer_out', 'adjustment'];

    public const REASONS = ['count_variance', 'damage', 'spoilage', 'expired', 'theft', 'found', 'correction', 'other'];

    protected $table = 'stock_ledger';

    protected $fillable = [
        'company_id', 'product_id', 'warehouse_id', 'movement_date', 'type', 'reason', 'quantity', 'unit_cost', 'value',
        'balance_quantity', 'balance_value', 'reference', 'transfer_group', 'idempotency_key', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date', 'quantity' => 'decimal:4', 'unit_cost' => 'decimal:4', 'value' => 'decimal:2',
            'balance_quantity' => 'decimal:4', 'balance_value' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock ledger rows cannot be edited. Record a new movement instead.'));
        static::deleting(fn () => throw new LogicException('Stock ledger rows cannot be deleted. Record a new movement instead.'));
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
