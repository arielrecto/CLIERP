<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What Inventory may ask of Purchasing: goods that are ordered and have not arrived yet. */
interface IncomingGoods
{
    /** @return list<array{product_id: int, quantity: numeric-string, reference: string, party: string|null, expected: string|null, href: string}> */
    public function expected(Company $company): array;
}
