<?php

namespace App\Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Logistics\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    use ResolvesCompany;

    public function index(): Response
    {
        return Inertia::render('logistics/Vehicles', [
            'vehicles' => Vehicle::orderBy('plate')->get()->map(fn (Vehicle $v) => [
                'id' => $v->id, 'plate' => $v->plate, 'description' => $v->description, 'type' => $v->vehicle_type, 'capacity' => $v->capacity_kg === null ? null : (string) $v->capacity_kg,
                'driver' => $v->driver, 'status' => $v->status, 'odometer' => $v->odometer_km, 'next_service' => $v->next_service_date?->toDateString(), 'service_note' => $v->service_note, 'active' => $v->is_active,
            ]),
            'statuses' => Vehicle::STATUSES,
            'today' => now($this->company()->timezone)->toDateString(),
        ]);
    }

    /** A blank vehicle on the same sheet; Save adds it. */
    public function create(): Response
    {
        $this->company();

        return Inertia::render('logistics/Vehicle', ['vehicle' => null, 'statuses' => Vehicle::STATUSES]);
    }

    public function show(Vehicle $vehicle): Response
    {
        return Inertia::render('logistics/Vehicle', [
            'vehicle' => [
                'id' => $vehicle->id, 'plate' => $vehicle->plate, 'description' => $vehicle->description, 'type' => $vehicle->vehicle_type, 'capacity' => $vehicle->capacity_kg === null ? null : (string) $vehicle->capacity_kg,
                'driver' => $vehicle->driver, 'status' => $vehicle->status, 'odometer' => $vehicle->odometer_km, 'next_service' => $vehicle->next_service_date?->toDateString(), 'service_note' => $vehicle->service_note, 'active' => $vehicle->is_active,
            ],
            'statuses' => Vehicle::STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $vehicle = Vehicle::withoutGlobalScopes()->create([...$this->validated($request, null), 'company_id' => $company->id, 'status' => Vehicle::AVAILABLE]);
        Toast::success("Added {$vehicle->plate}.");

        return redirect("/logistics/vehicles/{$vehicle->id}");
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $this->validated($request, $vehicle);
        $status = $request->validate(['status' => ['required', Rule::in(Vehicle::STATUSES)]])['status'];
        if ($vehicle->status === Vehicle::ON_TRIP && $status !== Vehicle::ON_TRIP) {
            $status = Vehicle::ON_TRIP; // a vehicle on the road is freed by finishing its delivery, not by hand
        }
        $vehicle->update([...$data, 'status' => $status]);
        Toast::success("Saved {$vehicle->plate}.");

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Vehicle $vehicle): array
    {
        $company = $this->company();
        $data = $request->validate([
            'plate' => ['required', 'string', 'max:20', Rule::unique('vehicles', 'plate')->where('company_id', $company->id)->ignore($vehicle?->id)],
            'description' => ['required', 'string', 'max:120'], 'vehicle_type' => ['nullable', 'string', 'max:40'],
            'capacity_kg' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'driver' => ['nullable', 'string', 'max:120'],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:9999999'], 'next_service_date' => ['nullable', 'date'], 'service_note' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [...$data, 'odometer_km' => $data['odometer_km'] ?? 0, 'is_active' => $data['is_active'] ?? true];
    }
}
