<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property int $warehouse_id
 * @property string $code
 * @property string $name
 * @property string|null $purpose
 */
class WarehouseZone extends Model
{
    use BelongsToCompany;

    protected $table = 'warehouse_zones';

    protected $fillable = ['company_id', 'warehouse_id', 'code', 'name', 'purpose'];
}
