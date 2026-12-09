<?php

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const ALL_MAINTENANCE_PERMISSIONS = ['vehicles.view', 'vehicles.create', 'vehicles.delete'];

function signedInForMaintenance(array $permissions = ALL_MAINTENANCE_PERMISSIONS): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    Sanctum::actingAs($user);

    return $user;
}

function maintenanceVehicle(string $model = 'ZZZ Test Van'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function maintenanceDriver(string $name = 'ZZZ Test Driver'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-LIC-001',
        'contact_number' => '0770000001',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
        'password' => 'irrelevant-hashed-value',
    ]);
}

function maintenanceRecord(Vehicle $vehicle, Driver $driver, array $attributes = []): VehicleMaintenanceRecord
{
    return VehicleMaintenanceRecord::create($attributes + [
        'vehicle_id' => $vehicle->id,
        'driver_id' => $driver->id,
        'type' => 'service',
        'mileage' => 1000,
        'cost' => 500,
        'description' => null,
        'bill_path' => 'vehicle-maintenance/'.$driver->id.'/bill.jpg',
    ]);
}

describe('access', function () {
    it('needs a signed-in user', function () {
        $vehicle = maintenanceVehicle();

        $this->getJson("/api/admin/vehicles/{$vehicle->id}/maintenance")->assertUnauthorized();
        $this->postJson('/api/admin/vehicle-maintenance', [])->assertUnauthorized();
    });

    it('needs vehicles.view to list a vehicle\'s records', function () {
        $vehicle = maintenanceVehicle();
        signedInForMaintenance([]);

        $this->getJson("/api/admin/vehicles/{$vehicle->id}/maintenance")->assertForbidden();
    });

    it('needs vehicles.create to add a record', function () {
        signedInForMaintenance(['vehicles.view']);

        $this->postJson('/api/admin/vehicle-maintenance', [])->assertForbidden();
    });

    it('needs vehicles.delete to remove a record', function () {
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        $record = maintenanceRecord($vehicle, $driver);
        signedInForMaintenance(['vehicles.view']);

        $this->deleteJson("/api/admin/vehicle-maintenance/{$record->id}")->assertForbidden();
    });
});

describe('listing', function () {
    it('lists a vehicle\'s records, most recent first, with who logged it', function () {
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver('ZZZ Nimal');
        signedInForMaintenance();

        $older = maintenanceRecord($vehicle, $driver, ['type' => 'service', 'cost' => 1000]);
        $older->created_at = now()->subDay();
        $older->save();
        $newer = maintenanceRecord($vehicle, $driver, ['type' => 'repair', 'cost' => 2000]);

        $response = $this->getJson("/api/admin/vehicles/{$vehicle->id}/maintenance")->assertOk();

        expect($response->json('data.0.id'))->toBe($newer->id)
            ->and($response->json('data.1.id'))->toBe($older->id)
            ->and($response->json('data.0.driver_name'))->toBe('ZZZ Nimal')
            ->and($response->json('data.0.type_label'))->toBe('Vehicle Repair');
    });

    it('leaves another vehicle\'s records out', function () {
        $vehicle = maintenanceVehicle('ZZZ This Van');
        $otherVehicle = maintenanceVehicle('ZZZ Other Van');
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $mine = maintenanceRecord($vehicle, $driver);
        maintenanceRecord($otherVehicle, $driver);

        $response = $this->getJson("/api/admin/vehicles/{$vehicle->id}/maintenance")->assertOk();

        expect($response->json('data'))->toHaveCount(1)
            ->and($response->json('data.0.id'))->toBe($mine->id);
    });

    it('filters by type', function () {
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $repair = maintenanceRecord($vehicle, $driver, ['type' => 'repair']);
        maintenanceRecord($vehicle, $driver, ['type' => 'insurance', 'mileage' => null]);

        $response = $this->getJson("/api/admin/vehicles/{$vehicle->id}/maintenance?type=repair")->assertOk();

        expect($response->json('data'))->toHaveCount(1)
            ->and($response->json('data.0.id'))->toBe($repair->id);
    });

    it('rejects an unknown type', function () {
        $vehicle = maintenanceVehicle();
        signedInForMaintenance();

        $this->getJson("/api/admin/vehicles/{$vehicle->id}/maintenance?type=nonsense")
            ->assertUnprocessable()->assertJsonValidationErrors('type');
    });
});

describe('adding a record', function () {
    it('accepts every type, including the new Insurance and Leasing ones', function (string $type) {
        Storage::fake('public');
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $response = $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => $type,
            'mileage' => 5000,
            'cost' => 1500,
            'description' => 'ZZZ Logged from the admin app',
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ])->assertCreated();

        expect($response->json('data.type'))->toBe($type)
            ->and($response->json('data.type_label'))->toBe(VehicleMaintenanceRecord::TYPES[$type])
            ->and($response->json('data.bill_url'))->not->toBeNull();
        Storage::disk('public')->assertExists(VehicleMaintenanceRecord::first()->bill_path);
    })->with(['service', 'repair', 'parts', 'revenue_license', 'insurance', 'leasing']);

    it('requires mileage for service and repair, but not for the others', function () {
        Storage::fake('public');
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'service',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors('mileage');

        $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'insurance',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ])->assertCreated();

        expect(VehicleMaintenanceRecord::where('type', 'insurance')->first()->mileage)->toBeNull();
    });

    it('drops mileage sent for a type that does not use it', function () {
        Storage::fake('public');
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'leasing',
            'mileage' => 12345,
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ])->assertCreated();

        expect(VehicleMaintenanceRecord::where('type', 'leasing')->first()->mileage)->toBeNull();
    });

    it('rejects an unknown type', function () {
        Storage::fake('public');
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'nonsense',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors('type');
    });

    it('requires a bill photo', function () {
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $this->postJson('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'insurance',
            'cost' => 1500,
        ])->assertUnprocessable()->assertJsonValidationErrors('bill');
    });

    it('rejects a non-image bill', function () {
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();

        $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'insurance',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->create('notes.txt', 10),
        ])->assertUnprocessable()->assertJsonValidationErrors('bill');
    });
});

describe('deleting a record', function () {
    it('deletes the record and its bill file', function () {
        Storage::fake('public');
        $vehicle = maintenanceVehicle();
        $driver = maintenanceDriver();
        signedInForMaintenance();
        $created = $this->post('/api/admin/vehicle-maintenance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'insurance',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ])->assertCreated();
        $record = VehicleMaintenanceRecord::first();
        $path = $record->bill_path;

        $this->deleteJson("/api/admin/vehicle-maintenance/{$record->id}")->assertOk()
            ->assertJsonPath('message', 'Record was deleted.');

        expect(VehicleMaintenanceRecord::find($record->id))->toBeNull();
        Storage::disk('public')->assertMissing($path);
    });

    it('is 404 for a record that is not there', function () {
        signedInForMaintenance();

        $this->deleteJson('/api/admin/vehicle-maintenance/999')->assertNotFound();
    });
});
