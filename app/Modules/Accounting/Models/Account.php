<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $class
 * @property string $normal_balance
 * @property bool $is_active
 */
class Account extends Model
{
    use BelongsToCompany;

    /** First digit of the code, as in the CDA standard chart (MC 2016-06): class 6 is cost of services, class 8 other items. */
    public const CLASSES = [
        1 => 'Assets', 2 => 'Liabilities', 3 => 'Equity', 4 => 'Revenue', 5 => 'Cost of goods sold',
        6 => 'Cost of services', 7 => 'Expenses', 8 => 'Other items',
    ];

    public const BALANCES = ['debit', 'credit'];

    protected $fillable = ['company_id', 'code', 'name', 'class', 'normal_balance', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'class' => 'integer'];
    }

    public static function classOf(string $code): int
    {
        return (int) $code[0];
    }

    /** Assets, cost and expenses normally carry debits; the rest carry credits. Contra accounts override this. */
    public static function defaultBalance(int $class): string
    {
        return in_array($class, [1, 5, 6, 7], true) ? 'debit' : 'credit';
    }
}
