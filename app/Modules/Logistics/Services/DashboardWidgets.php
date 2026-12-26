<?php

namespace App\Modules\Logistics\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Logistics\Models\Delivery;

/** What Logistics adds to the Dashboard. */
class DashboardWidgets
{
    /** @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>} */
    public function for(Company $company, User $user): array
    {
        $deliveries = Delivery::withoutGlobalScopes()->where('company_id', $company->id);
        $today = now($company->timezone)->toDateString();
        $onRoad = (clone $deliveries)->where('status', Delivery::IN_TRANSIT)->count();
        $dueToday = (clone $deliveries)->whereDate('scheduled_for', $today)->whereIn('status', [Delivery::DRAFT, ...Delivery::RESERVING])->count();
        $failed = (clone $deliveries)->where('status', Delivery::FAILED)->orderByDesc('id')->limit(5)->get(['number', 'customer_name', 'failure_reason']);

        $attention = [];
        foreach ($failed as $d) {
            $attention[] = ['title' => "{$d->number} to {$d->customer_name} failed", 'detail' => $d->failure_reason ?? 'Needs a new date', 'status' => 'failed', 'href' => "/logistics/deliveries/{$d->id}"];
        }

        return [
            'kpis' => [
                ['label' => 'Deliveries today', 'value' => (string) $dueToday, 'note' => $onRoad.' on the road now', 'icon' => 'truck'],
            ],
            'attention' => $attention,
        ];
    }
}
