<?php

namespace App\Modules\Foundation\Models;

use App\Models\User;
use App\Modules\Foundation\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $legal_name
 * @property string $timezone
 * @property string $tax_class
 * @property string $currency
 * @property string $status
 * @property array<string, mixed>|null $settings
 */
class Company extends Model
{
    use Audited;

    public const TAX_CLASSES = ['vat', 'non_vat', 'percentage'];

    public const COSTING = ['fifo', 'weighted_average'];

    protected $fillable = ['name', 'legal_name', 'tin', 'tax_class', 'currency', 'timezone', 'status', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    /** @return HasMany<FiscalPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(FiscalPeriod::class);
    }
}
