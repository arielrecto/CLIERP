<?php

namespace App\Modules\Products\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $abbreviation
 */
class Unit extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'abbreviation'];
}
