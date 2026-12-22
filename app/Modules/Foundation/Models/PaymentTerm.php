<?php

namespace App\Modules\Foundation\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $type
 * @property int $days
 * @property string $discount_percent
 * @property int $discount_days
 * @property string $down_payment_percent
 * @property bool $is_active
 */
class PaymentTerm extends Model
{
    use BelongsToCompany;

    /** immediate and cod are due at once; net is due after `days`; down_payment needs a percentage up front. */
    public const TYPES = ['immediate', 'cod', 'net', 'down_payment'];

    protected $fillable = ['company_id', 'name', 'type', 'days', 'discount_percent', 'discount_days', 'down_payment_percent', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'days' => 'integer', 'discount_days' => 'integer',
            'discount_percent' => 'decimal:2', 'down_payment_percent' => 'decimal:2',
        ];
    }
}
