<?php

namespace App\Modules\Logistics\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** One week of trips: a row per vehicle, a column per day, Monday to Saturday. */
class ScheduleBoard
{
    public const DAYS = 6;

    public function monday(Company $company, ?string $week): CarbonImmutable
    {
        $day = $week && strtotime($week) !== false ? CarbonImmutable::parse($week, $company->timezone) : CarbonImmutable::now($company->timezone);

        return $day->startOfWeek();
    }

    /**
     * @return array{days: list<array{date: string, label: string}>, rows: list<array{vehicle: array{id: int|null, plate: string, description: string, capacity: string|null, status: string}, cells: list<list<array{id: int, number: string, customer: string, time: string|null, status: string, weight: string|null}>>}>}
     */
    public function week(Company $company, CarbonImmutable $monday): array
    {
        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $d = $monday->addDays($i);
            $days[] = ['date' => $d->toDateString(), 'label' => $d->format('D M j')];
        }
        $deliveries = Delivery::withoutGlobalScopes()->where('company_id', $company->id)
            ->whereBetween('scheduled_for', [$days[0]['date'], $days[self::DAYS - 1]['date']])->whereNot('status', Delivery::CANCELLED)
            ->orderBy('scheduled_time')->orderBy('id')->get();

        $rows = [];
        foreach (Vehicle::withoutGlobalScopes()->where(['company_id' => $company->id, 'is_active' => true])->orderBy('plate')->get() as $v) {
            $rows[] = [
                'vehicle' => ['id' => $v->id, 'plate' => $v->plate, 'description' => $v->description, 'capacity' => $v->capacity_kg === null ? null : (string) $v->capacity_kg, 'status' => $v->status],
                'cells' => array_map(fn (array $d) => $this->cell($deliveries, $v->id, $d['date']), $days),
            ];
        }
        $rows[] = [
            'vehicle' => ['id' => null, 'plate' => 'No vehicle yet', 'description' => 'Needs a vehicle', 'capacity' => null, 'status' => 'unassigned'],
            'cells' => array_map(fn (array $d) => $this->cell($deliveries, null, $d['date']), $days),
        ];

        return ['days' => $days, 'rows' => $rows];
    }

    /**
     * @param  Collection<int, Delivery>  $deliveries
     * @return list<array{id: int, number: string, customer: string, time: string|null, status: string, weight: string|null}>
     */
    private function cell(Collection $deliveries, ?int $vehicleId, string $date): array
    {
        return array_values($deliveries->filter(fn (Delivery $d) => $d->vehicle_id === $vehicleId && $d->scheduled_for->toDateString() === $date)
            ->map(fn (Delivery $d) => ['id' => $d->id, 'number' => $d->number, 'customer' => $d->customer_name, 'time' => $d->scheduled_time, 'status' => $d->status, 'weight' => $d->weight_kg === null ? null : (string) $d->weight_kg])
            ->all());
    }
}
