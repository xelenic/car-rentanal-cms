<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One vehicle repair/parts/service/revenue-license/insurance/leasing record,
 * as the admin app's own vehicle page shows it — unlike the driver-facing
 * VehicleMaintenanceRecordResource, this includes who logged it.
 */
class VehicleMaintenanceRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vehicle_id' => (int) $this->vehicle_id,
            'vehicle_model' => $this->vehicle?->model,
            'driver_id' => (int) $this->driver_id,
            'driver_name' => $this->driver?->name,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'mileage' => $this->mileage,
            'cost' => (float) $this->cost,
            'description' => $this->description,
            'bill_url' => $this->bill_url,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
