<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $warehouse_id
 * @property Carbon $count_date
 * @property string $status
 * @property string|null $note
 */
class StockCount extends Model
{
    use BelongsToCompany;

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    protected $table = 'stock_counts';

    protected $fillable = ['company_id', 'number', 'warehouse_id', 'count_date', 'status', 'note', 'created_by', 'posted_by', 'posted_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['count_date' => 'date', 'posted_at' => 'datetime'];
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->orderBy('id');
    }
}
