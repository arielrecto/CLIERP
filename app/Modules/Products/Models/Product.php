<?php

namespace App\Modules\Products\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Foundation\Concerns\HasFiles;
use App\Modules\Products\Services\UnitConverter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $sku
 * @property string $name
 * @property string|null $barcode
 * @property string $type
 * @property bool $can_buy
 * @property bool $can_sell
 * @property bool $is_stocked
 * @property bool $is_consumed
 * @property bool $is_asset
 * @property int $base_unit_id
 * @property int|null $purchase_unit_id
 * @property numeric-string $purchase_factor
 * @property int|null $sales_unit_id
 * @property numeric-string $sales_factor
 * @property numeric-string $list_price
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 */
class Product extends Model
{
    use Audited, BelongsToCompany, HasFiles, SoftDeletes;

    public const TYPES = ['goods', 'service', 'consumable', 'raw_material', 'packaging', 'internal_use'];

    protected $fillable = [
        'company_id', 'sku', 'name', 'barcode', 'type', 'can_buy', 'can_sell', 'is_stocked', 'is_consumed', 'is_asset',
        'base_unit_id', 'purchase_unit_id', 'purchase_factor', 'sales_unit_id', 'sales_factor', 'list_price', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'can_buy' => 'boolean', 'can_sell' => 'boolean', 'is_stocked' => 'boolean',
            'is_consumed' => 'boolean', 'is_asset' => 'boolean', 'is_active' => 'boolean',
            'purchase_factor' => 'decimal:4', 'sales_factor' => 'decimal:4', 'list_price' => 'decimal:4',
        ];
    }

    /**
     * The items a purchasing document can pick, each with the unit it is bought in.
     *
     * @return list<array{id: int, sku: string, name: string, unit: string|null, unit_id: int, units: list<array{id: int, unit: string, factor: numeric-string}>}>
     */
    public static function purchaseChoices(): array
    {
        $list = [];
        foreach (self::with(['purchaseUnit:id,abbreviation', 'baseUnit:id,abbreviation', 'salesUnit:id,abbreviation'])->where(['is_active' => true, 'can_buy' => true])->orderBy('sku')->get() as $p) {
            $list[] = ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => ($p->purchaseUnit ?? $p->baseUnit)?->abbreviation, 'unit_id' => $p->purchaseUnitId(), 'units' => $p->unitOptions()];
        }

        return $list;
    }

    /**
     * The units this item can be put on a document line in: its base unit, and its purchase and sales units with
     * how many base units each holds. A line picks one, and keeps that factor so stock converts correctly.
     *
     * @return list<array{id: int, unit: string, factor: numeric-string}>
     */
    public function unitOptions(): array
    {
        $options = [];
        foreach ([[$this->baseUnit, '1.0000'], [$this->purchaseUnit, $this->purchase_factor], [$this->salesUnit, $this->sales_factor]] as [$unit, $factor]) {
            if ($unit instanceof Unit && ! isset($options[$unit->id])) {
                $options[$unit->id] = ['id' => $unit->id, 'unit' => $unit->abbreviation, 'factor' => $unit->id === $this->base_unit_id ? '1.0000' : $factor];
            }
        }

        return array_values($options);
    }

    /**
     * Base units in one of the chosen unit, or null when the item is not sold or bought in that unit.
     *
     * @return numeric-string|null
     */
    public function factorFor(int $unitId): ?string
    {
        foreach ($this->unitOptions() as $option) {
            if ($option['id'] === $unitId) {
                return $option['factor'];
            }
        }

        return null;
    }

    /** The unit a purchase line starts in: the purchase unit when there is one (25 kg sacks), else the base unit. */
    public function purchaseUnitId(): int
    {
        return $this->purchase_unit_id ?? $this->base_unit_id;
    }

    public function salesUnitId(): int
    {
        return $this->sales_unit_id ?? $this->base_unit_id;
    }

    /** @return BelongsTo<Unit, $this> */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function salesUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'sales_unit_id');
    }

    /**
     * Quantity in purchase units → base units (stock is always kept in base units).
     *
     * @param  numeric-string  $quantity
     * @return numeric-string
     */
    public function purchaseToBase(string $quantity): string
    {
        return UnitConverter::toBase($quantity, $this->purchase_factor);
    }

    /**
     * @param  numeric-string  $quantity
     * @return numeric-string
     */
    public function salesToBase(string $quantity): string
    {
        return UnitConverter::toBase($quantity, $this->sales_factor);
    }
}
