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
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VehicleMaintenanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:vehicles.view', only: ['index']),
            new Middleware('permission:vehicles.create', only: ['store']),
            new Middleware('permission:vehicles.update', only: ['update']),
            new Middleware('permission:vehicles.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $vehicleId = $request->integer('vehicle_id') ?: null;
        $type = $request->string('type')->toString() ?: null;

        $records = VehicleMaintenanceRecord::query()
            ->with(['vehicle', 'driver'])
            ->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->when($type, fn ($query) => $query->where('type', $type))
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

        // Totals for the current filtered set (not just the current page).
        $totalsQuery = VehicleMaintenanceRecord::query()
            ->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($request->filled('year'), fn ($query) => $query->whereYear('recorded_at', $request->integer('year')))
            ->when($request->filled('month'), fn ($query) => $query->whereMonth('recorded_at', $request->integer('month')));

        $periods = MonthlyPeriods::fromTimestamps(VehicleMaintenanceRecord::query()->pluck('recorded_at'));

        return view('admin.repairs.index', [
            'records' => $records,
            'vehicles' => Vehicle::query()->orderBy('model')->get(['id', 'model']),
            'drivers' => Driver::query()->orderBy('name')->get(['id', 'name']),
            'types' => VehicleMaintenanceRecord::TYPES,
            'selectedVehicleId' => $vehicleId,
            'selectedType' => $type,
            'search' => $request->string('search')->toString(),
            'selectedYear' => $request->integer('year') ?: null,
            'selectedMonth' => $request->integer('month') ?: null,
            'availableYears' => $periods['years'],
            'monthsByYear' => $periods['months_by_year'],
            'recordCount' => (clone $totalsQuery)->count(),
            'totalCost' => round((float) (clone $totalsQuery)->sum('cost'), 2),
            // The Total Cost card's own "full calculation" breakdown — same
            // filtered set, grouped by record type.
            'costByType' => (clone $totalsQuery)
                ->selectRaw('type, SUM(cost) as total')
                ->groupBy('type')
                ->orderByDesc('total')
                ->pluck('total', 'type')
                ->map(fn ($amount) => round((float) $amount, 2)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'type' => ['required', 'string', Rule::in(array_keys(VehicleMaintenanceRecord::TYPES))],
            // Mileage matters for a Vehicle Service or Vehicle Repair entry.
            'mileage' => ['required_if:type,service,repair', 'nullable', 'integer', 'min:0'],
            'cost' => ['required', 'numeric', 'min:0.01'],
            'date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'bill' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
        ]);

        $billPath = $request->file('bill')->store('vehicle-maintenance/'.$data['driver_id'], 'public');

        VehicleMaintenanceRecord::create([
            'vehicle_id' => $data['vehicle_id'],
            'driver_id' => $data['driver_id'],
            'type' => $data['type'],
            'recorded_at' => $data['date'] ?? now()->toDateString(),
            'mileage' => in_array($data['type'], ['service', 'repair'], true) ? ($data['mileage'] ?? null) : null,
            'cost' => $data['cost'],
            'description' => $data['description'] ?? null,
            'bill_path' => $billPath,
        ]);

        return redirect()->route('admin.repairs.index')
            ->with('status', 'Repair record was added.');
    }

    public function update(Request $request, VehicleMaintenanceRecord $vehicleMaintenanceRecord): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'type' => ['required', 'string', Rule::in(array_keys(VehicleMaintenanceRecord::TYPES))],
            'mileage' => ['required_if:type,service,repair', 'nullable', 'integer', 'min:0'],
            'cost' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'bill' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
        ]);

        $billPath = $vehicleMaintenanceRecord->bill_path;
        if ($request->hasFile('bill')) {
            Storage::disk('public')->delete($billPath);
            $billPath = $request->file('bill')->store('vehicle-maintenance/'.$data['driver_id'], 'public');
        }

        $vehicleMaintenanceRecord->update([
            'vehicle_id' => $data['vehicle_id'],
            'driver_id' => $data['driver_id'],
            'type' => $data['type'],
            'recorded_at' => $data['date'],
            'mileage' => in_array($data['type'], ['service', 'repair'], true) ? ($data['mileage'] ?? null) : null,
            'cost' => $data['cost'],
            'description' => $data['description'] ?? null,
            'bill_path' => $billPath,
        ]);

        return redirect()->route('admin.repairs.index')
            ->with('status', 'Repair record was updated.');
    }

    public function destroy(VehicleMaintenanceRecord $vehicleMaintenanceRecord): RedirectResponse
    {
        Storage::disk('public')->delete($vehicleMaintenanceRecord->bill_path);
        $vehicleMaintenanceRecord->delete();

        return redirect()->route('admin.repairs.index')
            ->with('status', 'Repair record was deleted.');
    }
}
