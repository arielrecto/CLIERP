<?php

namespace App\Modules\Foundation\Support;

use App\Modules\Foundation\Contracts\IncomingGoods;
use App\Modules\Foundation\Models\Company;

/** Used when nothing supplies incoming goods, so Inventory still works alone. */
final class NoIncomingGoods implements IncomingGoods
{
    public function expected(Company $company): array
    {
        return [];
    }
}
