<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $purchase_order_id
 * @property int|null $warehouse_id
 * @property Carbon $receipt_date
 * @property string|null $note
 */
class GoodsReceipt extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'number', 'purchase_order_id', 'warehouse_id', 'receipt_date', 'note', 'received_by'];

    protected function casts(): array
    {
        return ['receipt_date' => 'date'];
    }

    /** @return HasMany<GoodsReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class)->orderBy('id');
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id')->withoutGlobalScopes();
    }
}
