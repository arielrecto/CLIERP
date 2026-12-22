<?php

namespace App\Modules\Foundation\Support;

use App\Models\User;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Models\Company;

/** Used when no module handles deliveries, so Sales still works alone. */
final class NoDeliveryRequests implements DeliveryRequests
{
    public function enabledFor(Company $company): bool
    {
        return false;
    }

    public function request(Company $company, User $user, array $header, array $lines, string $sourceType, int $sourceId): string
    {
        return '';
    }

    public function open(Company $company, string $sourceType, int $sourceId): array
    {
        return [];
    }
}
