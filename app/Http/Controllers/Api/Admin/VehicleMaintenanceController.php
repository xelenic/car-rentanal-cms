<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\VehicleMaintenanceRecordResource;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The admin mobile app's own view of one vehicle's repair / parts / service /
 * revenue-license / insurance / leasing log — mirrors
 * Admin\VehicleMaintenanceController (the web panel's "Repairs" page), just
 * scoped to one vehicle at a time the way the app's own vehicle page wants
 * it, and permission-checked directly like the Hires/Vehicles API next door.
 */
class VehicleMaintenanceController extends Controller
{
    public function index(Request $request, Vehicle $vehicle): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('vehicles.view'), 403, 'You do not have permission to view vehicles.');

        $filters = $request->validate(['type' => ['nullable', 'string', Rule::in(array_keys(VehicleMaintenanceRecord::TYPES))]]);

        $records = $vehicle->maintenanceRecords()
            ->with('driver')
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->latest()
            ->get();

        return VehicleMaintenanceRecordResource::collection($records);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('vehicles.create'), 403, 'You do not have permission to add vehicles.');

        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'type' => ['required', 'string', Rule::in(array_keys(VehicleMaintenanceRecord::TYPES))],
            // Mileage matters for a Vehicle Service or Vehicle Repair entry.
            'mileage' => ['required_if:type,service,repair', 'nullable', 'integer', 'min:0'],
            'cost' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:2000'],
            'bill' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
        ]);

        $billPath = $request->file('bill')->store('vehicle-maintenance/'.$data['driver_id'], 'public');

        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $data['vehicle_id'],
            'driver_id' => $data['driver_id'],
            'type' => $data['type'],
            'recorded_at' => now()->toDateString(),
            'mileage' => in_array($data['type'], ['service', 'repair'], true) ? ($data['mileage'] ?? null) : null,
            'cost' => $data['cost'],
            'description' => $data['description'] ?? null,
            'bill_path' => $billPath,
        ]);

        return (new VehicleMaintenanceRecordResource($record->load(['vehicle', 'driver'])))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Request $request, VehicleMaintenanceRecord $vehicleMaintenanceRecord): JsonResponse
    {
        abort_unless($request->user()->can('vehicles.delete'), 403, 'You do not have permission to delete vehicles.');

        Storage::disk('public')->delete($vehicleMaintenanceRecord->bill_path);
        $vehicleMaintenanceRecord->delete();

        return response()->json(['message' => 'Record was deleted.']);
    }
}
