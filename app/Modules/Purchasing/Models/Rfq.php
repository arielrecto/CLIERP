<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int|null $requisition_id
 * @property Carbon $reply_by
 * @property string $status
 * @property int|null $purchase_order_id
 * @property string|null $notes
 * @property Carbon|null $deleted_at
 */
class Rfq extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const OPEN = 'open';

    public const AWARDED = 'awarded';

    public const CLOSED = 'closed';

    protected $table = 'rfqs';

    protected $fillable = ['company_id', 'number', 'requisition_id', 'reply_by', 'status', 'purchase_order_id', 'notes', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reply_by' => 'date'];
    }

    /** @return HasMany<RfqLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RfqLine::class)->orderBy('id');
    }

    /** @return HasMany<VendorQuotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(VendorQuotation::class)->orderBy('id');
    }
}
