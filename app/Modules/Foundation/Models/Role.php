<?php

namespace App\Modules\Foundation\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property array<int, string> $permissions
 */
class Role extends Model
{
    protected $fillable = ['company_id', 'name', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Supports "*", exact names, "module.*" / "module.resource.*" wildcards, and "*.view" (read-only everywhere). */
    public function grants(string $permission): bool
    {
        foreach ($this->permissions ?? [] as $granted) {
            if ($granted === '*' || $granted === $permission) {
                return true;
            }
            if ($granted === '*.view' && Str::endsWith($permission, '.view')) {
                return true;
            }
            if (Str::endsWith($granted, '.*') && Str::startsWith($permission, substr($granted, 0, -1))) {
                return true;
            }
        }

        return false;
    }
}
