<?php

namespace App\Modules\Tax\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $kind
 * @property string $rate Percent, e.g. 12.0000
 * @property string|null $atc
 * @property string $applies_to
 * @property string|null $account_code
 * @property bool $is_active
 */
class TaxCode extends Model
{
    use BelongsToCompany;

    public const KINDS = ['vat', 'zero_rated', 'exempt', 'percentage', 'ewt'];

    public const APPLIES_TO = ['sales', 'purchases', 'both'];

    protected $fillable = ['company_id', 'code', 'name', 'kind', 'rate', 'atc', 'applies_to', 'account_code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'rate' => 'decimal:4'];
    }
}
