<?php

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function insuranceAdmin(array $permissions = ['vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function insuranceVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function insuranceDriver(string $name = 'ZZZ Nimal'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-'.$name,
        'contact_number' => '0770000000',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
        'password' => bcrypt('testpass123'),
    ]);
}

it('is forbidden without the vehicles.view permission', function () {
    insuranceAdmin([]);

    $this->get('/admin/insurance')->assertForbidden();
});

it('lists only insurance records, not other maintenance types', function () {
    insuranceAdmin();
    $vehicle = insuranceVehicle();
    $driver = insuranceDriver();
    VehicleMaintenanceRecord::create([
        'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'insurance',
        'cost' => 25000, 'recorded_at' => now()->toDateString(), 'bill_path' => 'vehicle-maintenance/bill-insurance.jpg',
    ]);
    VehicleMaintenanceRecord::create([
        'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
        'cost' => 1500, 'recorded_at' => now()->toDateString(), 'bill_path' => 'vehicle-maintenance/bill-repair.jpg',
    ]);

    $response = $this->get('/admin/insurance');

    $response->assertOk();
    $response->assertSee('Rs. 25,000.00');
    $response->assertDontSee('Rs. 1,500.00');
});

describe('adding an insurance record from the admin panel', function () {
    it('shows the New Insurance Record button and form to someone with vehicles.create, hidden otherwise', function () {
        insuranceAdmin(['vehicles.view', 'vehicles.create']);

        $this->get('/admin/insurance')->assertSee('New Insurance Record');

        insuranceAdmin(['vehicles.view']);
        $this->get('/admin/insurance')->assertDontSee('New Insurance Record');
    });

    it('is forbidden to someone without vehicles.create', function () {
        insuranceAdmin(['vehicles.view']);
        $vehicle = insuranceVehicle();
        $driver = insuranceDriver();
        Storage::fake('public');

        $response = $this->post('/admin/insurance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'cost' => 25000,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertForbidden();
    });

    it('creates an insurance record with the uploaded bill, with no mileage or type field needed', function () {
        insuranceAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = insuranceVehicle();
        $driver = insuranceDriver();
        Storage::fake('public');

        $response = $this->post('/admin/insurance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'cost' => 25000,
            'description' => 'ZZZ Annual policy renewal',
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertRedirect('/admin/insurance');
        $record = VehicleMaintenanceRecord::first();
        expect($record)->not->toBeNull();
        expect($record->vehicle_id)->toBe($vehicle->id);
        expect($record->driver_id)->toBe($driver->id);
        expect($record->type)->toBe('insurance');
        expect((float) $record->cost)->toBe(25000.0);
        expect($record->description)->toBe('ZZZ Annual policy renewal');
        expect($record->mileage)->toBeNull();
        Storage::disk('public')->assertExists($record->bill_path);
    });

    it('requires a bill photo', function () {
        insuranceAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = insuranceVehicle();
        $driver = insuranceDriver();

        $response = $this->post('/admin/insurance', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'cost' => 25000,
        ]);

        $response->assertSessionHasErrors('bill');
        expect(VehicleMaintenanceRecord::count())->toBe(0);
    });

    it('requires a vehicle, driver and cost', function () {
        insuranceAdmin(['vehicles.view', 'vehicles.create']);
        Storage::fake('public');

        $response = $this->post('/admin/insurance', [
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertSessionHasErrors(['vehicle_id', 'driver_id', 'cost']);
    });
});

describe('deleting an insurance record from the admin panel', function () {
    it('is forbidden to someone without vehicles.delete', function () {
        insuranceAdmin(['vehicles.view']);
        $vehicle = insuranceVehicle();
        $driver = insuranceDriver();
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'insurance',
            'cost' => 25000, 'bill_path' => 'vehicle-maintenance/bill.jpg',
        ]);

        $this->delete("/admin/insurance/{$record->id}")->assertForbidden();
        expect(VehicleMaintenanceRecord::count())->toBe(1);
    });

    it('deletes the record and its bill file', function () {
        insuranceAdmin(['vehicles.view', 'vehicles.delete']);
        $vehicle = insuranceVehicle();
        $driver = insuranceDriver();
        Storage::fake('public');
        $billPath = UploadedFile::fake()->image('bill.jpg')->store('vehicle-maintenance/'.$driver->id, 'public');
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'insurance',
            'cost' => 25000, 'bill_path' => $billPath,
        ]);

        $response = $this->delete("/admin/insurance/{$record->id}");

        $response->assertRedirect('/admin/insurance');
        expect(VehicleMaintenanceRecord::count())->toBe(0);
        Storage::disk('public')->assertMissing($billPath);
    });

    it('refuses to delete a non-insurance maintenance record through this page', function () {
        insuranceAdmin(['vehicles.view', 'vehicles.delete']);
        $vehicle = insuranceVehicle();
        $driver = insuranceDriver();
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'cost' => 1500, 'bill_path' => 'vehicle-maintenance/bill.jpg',
        ]);

        $this->delete("/admin/insurance/{$record->id}")->assertNotFound();
        expect(VehicleMaintenanceRecord::count())->toBe(1);
    });
});

describe('the Total Cost card\'s full-calculation modal', function () {
    it('is clickable, opening its own modal', function () {
        insuranceAdmin();

        $response = $this->get('/admin/insurance');

        $response->assertSee('data-bs-target="#modal-insurance-total-cost"', false);
        $response->assertSee('id="modal-insurance-total-cost"', false);
    });

    it('breaks the total down by vehicle', function () {
        insuranceAdmin();
        $prius = insuranceVehicle('ZZZ Prius');
        $axio = insuranceVehicle('ZZZ Axio');
        $driver = insuranceDriver();
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $prius->id, 'driver_id' => $driver->id, 'type' => 'insurance',
            'cost' => 5000, 'recorded_at' => '2026-09-10', 'bill_path' => 'x.jpg',
        ]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $axio->id, 'driver_id' => $driver->id, 'type' => 'insurance',
            'cost' => 3000, 'recorded_at' => '2026-09-12', 'bill_path' => 'y.jpg',
        ]);

        $response = $this->get('/admin/insurance');

        $response->assertSeeInOrder(['Total Cost — Full Calculation', 'ZZZ Prius', 'Rs. 5,000.00', 'ZZZ Axio', 'Rs. 3,000.00', 'Total Cost', 'Rs. 8,000.00']);
    });
});
