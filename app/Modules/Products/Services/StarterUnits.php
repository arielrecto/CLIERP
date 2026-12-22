<?php

namespace App\Modules\Products\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Unit;

class StarterUnits
{
    private const UNITS = [
        'Piece' => 'pc', 'Box' => 'box', 'Pack' => 'pack', 'Dozen' => 'doz', 'Sack' => 'sack',
        'Kilogram' => 'kg', 'Gram' => 'g', 'Liter' => 'L', 'Milliliter' => 'mL', 'Meter' => 'm',
    ];

    /** Runs when the module is switched on. Existing units are left alone. */
    public function seed(Company $company): void
    {
        foreach (self::UNITS as $name => $abbr) {
            Unit::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'abbreviation' => $abbr], ['name' => $name]);
        }
    }
}
