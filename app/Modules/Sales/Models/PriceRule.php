<?php

namespace App\Modules\Sales\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $kind
 * @property string $audience
 * @property string|null $customer_type
 * @property int|null $contact_id
 * @property int|null $product_id
 * @property string $rule
 * @property numeric-string|null $percent
 * @property numeric-string|null $fixed_price
 * @property numeric-string|null $min_quantity
 * @property numeric-string|null $buy_quantity
 * @property numeric-string|null $get_quantity
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 * @property bool $is_active
 */
class PriceRule extends Model
{
    use BelongsToCompany;

    public const KINDS = ['price_list', 'deal', 'promo'];

    public const AUDIENCES = ['all', 'type', 'customer'];

    public const RULES = ['percent', 'volume', 'fixed', 'free_goods'];

    protected $fillable = [
        'company_id', 'name', 'kind', 'audience', 'customer_type', 'contact_id', 'product_id', 'rule', 'percent', 'fixed_price',
        'min_quantity', 'buy_quantity', 'get_quantity', 'valid_from', 'valid_to', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'percent' => 'decimal:4', 'fixed_price' => 'decimal:4', 'min_quantity' => 'decimal:4', 'buy_quantity' => 'decimal:4', 'get_quantity' => 'decimal:4',
            'valid_from' => 'date', 'valid_to' => 'date', 'is_active' => 'boolean',
        ];
    }
}
