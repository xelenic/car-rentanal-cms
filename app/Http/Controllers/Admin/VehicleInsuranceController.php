<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use App\Support\MonthlyPeriods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Vehicle insurance records — the same VehicleMaintenanceRecord model as
 * Repairs (see VehicleMaintenanceController), just locked to type
 * 'insurance' and its own dedicated sidebar page, since insurance is a
 * recurring policy cost admins think of separately from a one-off repair.
 */
class VehicleInsuranceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:vehicles.view', only: ['index']),
            new Middleware('permission:vehicles.create', only: ['store']),
            new Middleware('permission:vehicles.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $vehicleId = $request->integer('vehicle_id') ?: null;

        $records = VehicleMaintenanceRecord::query()
            ->with(['vehicle', 'driver'])
            ->where('type', 'insurance')
            ->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->when($request->filled('year'), fn ($query) => $query->whereYear('recorded_at', $request->integer('year')))
            ->when($request->filled('month'), fn ($query) => $query->whereMonth('recorded_at', $request->integer('month')))
            ->when($request->string('search')->toString(), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->whereHas('vehicle', fn ($query) => $query->where('model', 'like', "%{$search}%"))
                        ->orWhereHas('driver', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $totalsQuery = VehicleMaintenanceRecord::query()
            ->where('type', 'insurance')
            ->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->when($request->filled('year'), fn ($query) => $query->whereYear('recorded_at', $request->integer('year')))
            ->when($request->filled('month'), fn ($query) => $query->whereMonth('recorded_at', $request->integer('month')));

        $periods = MonthlyPeriods::fromTimestamps(
            VehicleMaintenanceRecord::query()->where('type', 'insurance')->pluck('recorded_at')
        );

        return view('admin.insurance.index', [
            'records' => $records,
            'vehicles' => Vehicle::query()->orderBy('model')->get(['id', 'model']),
            'drivers' => Driver::query()->orderBy('name')->get(['id', 'name']),
            'selectedVehicleId' => $vehicleId,
            'search' => $request->string('search')->toString(),
            'selectedYear' => $request->integer('year') ?: null,
            'selectedMonth' => $request->integer('month') ?: null,
            'availableYears' => $periods['years'],
            'monthsByYear' => $periods['months_by_year'],
            'recordCount' => (clone $totalsQuery)->count(),
            'totalCost' => round((float) (clone $totalsQuery)->sum('cost'), 2),
            // The Total Cost card's own "full calculation" breakdown — same
            // filtered set, grouped by vehicle.
            'costByVehicle' => (clone $totalsQuery)
                ->join('vehicles', 'vehicles.id', '=', 'vehicle_maintenance_records.vehicle_id')
                ->selectRaw('vehicles.model as model, SUM(vehicle_maintenance_records.cost) as total')
                ->groupBy('vehicles.model')
                ->orderByDesc('total')
                ->pluck('total', 'model')
                ->map(fn ($amount) => round((float) $amount, 2)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'cost' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:2000'],
            'bill' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
        ]);

        $billPath = $request->file('bill')->store('vehicle-maintenance/'.$data['driver_id'], 'public');

        VehicleMaintenanceRecord::create([
            'vehicle_id' => $data['vehicle_id'],
            'driver_id' => $data['driver_id'],
            'type' => 'insurance',
            'recorded_at' => now()->toDateString(),
            'cost' => $data['cost'],
            'description' => $data['description'] ?? null,
            'bill_path' => $billPath,
        ]);

        return redirect()->route('admin.insurance.index')
            ->with('status', 'Insurance record was added.');
    }

    public function destroy(VehicleMaintenanceRecord $vehicleMaintenanceRecord): RedirectResponse
    {
        abort_unless($vehicleMaintenanceRecord->type === 'insurance', 404);

        Storage::disk('public')->delete($vehicleMaintenanceRecord->bill_path);
        $vehicleMaintenanceRecord->delete();

        return redirect()->route('admin.insurance.index')
            ->with('status', 'Insurance record was deleted.');
    }
}
