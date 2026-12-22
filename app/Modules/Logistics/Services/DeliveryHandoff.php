<?php

namespace App\Modules\Logistics\Services;

use App\Models\User;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Logistics\Models\Delivery;

/** Lets another module (Sales) put its order on the delivery list, and ask what is still waiting there. */
class DeliveryHandoff implements DeliveryRequests
{
    public function __construct(private DeliveryService $deliveries, private CompanyModules $modules) {}

    public function enabledFor(Company $company): bool
    {
        return $this->modules->isEnabled($company, 'logistics');
    }

    public function request(Company $company, User $user, array $header, array $lines, string $sourceType, int $sourceId): string
    {
        return $this->deliveries->create($company, $user, [...$header, 'source_type' => $sourceType, 'source_id' => $sourceId], $lines)->number;
    }

    public function open(Company $company, string $sourceType, int $sourceId): array
    {
        $out = [];
        $deliveries = Delivery::withoutGlobalScopes()->with('lines')->where(['company_id' => $company->id, 'source_type' => $sourceType, 'source_id' => $sourceId])
            ->whereIn('status', [Delivery::DRAFT, ...Delivery::RESERVING])->get();
        foreach ($deliveries as $d) {
            foreach ($d->lines as $line) {
                $out[$line->product_id] = bcadd($out[$line->product_id] ?? '0', DeliveryMath::decimal($line->quantity), 4);
            }
        }

        return $out;
    }
}
