<?php

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use App\Services\ProfitCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function repairsAdmin(array $permissions = ['vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function repairsVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function repairsDriver(string $name = 'ZZZ Nimal'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-'.$name,
        'contact_number' => '0770000000',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
        'password' => bcrypt('testpass123'),
    ]);
}

describe('adding a repair record from the admin panel', function () {
    it('shows the New Repair button and form to someone with vehicles.create, hidden otherwise', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);

        $this->get('/admin/repairs')->assertSee('New Repair');

        repairsAdmin(['vehicles.view']);
        $this->get('/admin/repairs')->assertDontSee('New Repair');
    });

    it('is forbidden to someone without vehicles.create', function () {
        repairsAdmin(['vehicles.view']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        Storage::fake('public');

        $response = $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertForbidden();
    });

    it('creates a repair record with the uploaded bill', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        Storage::fake('public');

        $response = $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'mileage' => 50000,
            'cost' => 1500,
            'description' => 'ZZZ Brake pads',
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertRedirect('/admin/repairs');
        $record = VehicleMaintenanceRecord::first();
        expect($record)->not->toBeNull();
        expect($record->vehicle_id)->toBe($vehicle->id);
        expect($record->driver_id)->toBe($driver->id);
        expect($record->type)->toBe('repair');
        expect((float) $record->cost)->toBe(1500.0);
        expect($record->description)->toBe('ZZZ Brake pads');
        expect($record->mileage)->toBe(50000);
        Storage::disk('public')->assertExists($record->bill_path);
    });

    it('saves mileage for a Vehicle Service or Vehicle Repair entry, discarding it otherwise', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        Storage::fake('public');

        $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'service',
            'mileage' => 45000,
            'cost' => 2000,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        expect(VehicleMaintenanceRecord::first()->mileage)->toBe(45000);

        $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'mileage' => 52000,
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill2.jpg'),
        ]);

        expect(VehicleMaintenanceRecord::latest('id')->first()->mileage)->toBe(52000);

        $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'parts',
            'mileage' => 45000,
            'cost' => 300,
            'bill' => UploadedFile::fake()->image('bill3.jpg'),
        ]);

        expect(VehicleMaintenanceRecord::latest('id')->first()->mileage)->toBeNull();
    });

    it('requires mileage for a Vehicle Repair entry, same as a Vehicle Service one', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        Storage::fake('public');

        $response = $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertSessionHasErrors('mileage');
        expect(VehicleMaintenanceRecord::count())->toBe(0);
    });

    it('requires a bill photo', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();

        $response = $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'cost' => 1500,
        ]);

        $response->assertSessionHasErrors('bill');
        expect(VehicleMaintenanceRecord::count())->toBe(0);
    });

    it('requires a vehicle, driver, type and cost', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);
        Storage::fake('public');

        $response = $this->post('/admin/repairs', [
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);

        $response->assertSessionHasErrors(['vehicle_id', 'driver_id', 'type', 'cost']);
    });

    it('saves the given date, defaulting to today when none is given', function () {
        repairsAdmin(['vehicles.view', 'vehicles.create']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        Storage::fake('public');

        $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'mileage' => 1000,
            'cost' => 1500,
            'date' => '2026-05-10',
            'bill' => UploadedFile::fake()->image('bill.jpg'),
        ]);
        expect(VehicleMaintenanceRecord::first()->recorded_at->toDateString())->toBe('2026-05-10');

        $this->post('/admin/repairs', [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'mileage' => 1000,
            'cost' => 1500,
            'bill' => UploadedFile::fake()->image('bill2.jpg'),
        ]);
        expect(VehicleMaintenanceRecord::latest('id')->first()->recorded_at->toDateString())->toBe(now()->toDateString());
    });
});

describe('editing a repair record from the admin panel', function () {
    it('shows the Edit button and form to someone with vehicles.update, hidden otherwise', function () {
        repairsAdmin(['vehicles.view', 'vehicles.update']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'cost' => 1500, 'recorded_at' => '2026-05-10', 'bill_path' => 'x.jpg',
        ]);

        $this->get('/admin/repairs')->assertSee('modal-edit-'.$record->id, false);

        repairsAdmin(['vehicles.view']);
        $this->get('/admin/repairs')->assertDontSee('modal-edit-'.$record->id, false);
    });

    it('is forbidden to someone without vehicles.update', function () {
        repairsAdmin(['vehicles.view']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'cost' => 1500, 'recorded_at' => '2026-05-10', 'bill_path' => 'x.jpg',
        ]);

        $response = $this->put("/admin/repairs/{$record->id}", [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'cost' => 1500,
            'date' => '2026-05-10',
        ]);

        $response->assertForbidden();
    });

    it('updates a record\'s fields, including its date, without requiring a new bill photo', function () {
        repairsAdmin(['vehicles.view', 'vehicles.update']);
        $vehicle = repairsVehicle();
        $otherVehicle = repairsVehicle('ZZZ Axio');
        $driver = repairsDriver();
        Storage::fake('public');
        $originalBillPath = UploadedFile::fake()->image('original.jpg')->store('vehicle-maintenance/'.$driver->id, 'public');
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'mileage' => 1000, 'cost' => 1500, 'recorded_at' => '2026-05-10', 'bill_path' => $originalBillPath,
        ]);

        $response = $this->put("/admin/repairs/{$record->id}", [
            'vehicle_id' => $otherVehicle->id,
            'driver_id' => $driver->id,
            'type' => 'parts',
            'cost' => 2500,
            'description' => 'ZZZ Updated description',
            'date' => '2026-06-20',
        ]);

        $response->assertRedirect('/admin/repairs');
        $record->refresh();
        expect($record->vehicle_id)->toBe($otherVehicle->id);
        expect($record->type)->toBe('parts');
        expect((float) $record->cost)->toBe(2500.0);
        expect($record->mileage)->toBeNull();
        expect($record->description)->toBe('ZZZ Updated description');
        expect($record->recorded_at->toDateString())->toBe('2026-06-20');
        expect($record->bill_path)->toBe($originalBillPath);
        Storage::disk('public')->assertExists($originalBillPath);
    });

    it('replaces the bill photo and deletes the old one when a new bill is uploaded', function () {
        repairsAdmin(['vehicles.view', 'vehicles.update']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        Storage::fake('public');
        $oldBillPath = UploadedFile::fake()->image('old.jpg')->store('vehicle-maintenance/'.$driver->id, 'public');
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'mileage' => 1000, 'cost' => 1500, 'recorded_at' => '2026-05-10', 'bill_path' => $oldBillPath,
        ]);

        $this->put("/admin/repairs/{$record->id}", [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'mileage' => 1000,
            'cost' => 1500,
            'date' => '2026-05-10',
            'bill' => UploadedFile::fake()->image('new.jpg'),
        ]);

        $record->refresh();
        Storage::disk('public')->assertMissing($oldBillPath);
        Storage::disk('public')->assertExists($record->bill_path);
        expect($record->bill_path)->not->toBe($oldBillPath);
    });

    it('moves the cost into the new month\'s salary deduction and profit calculation when the date is edited', function () {
        repairsAdmin(['vehicles.view', 'vehicles.update']);
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        $record = VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'cost' => 777, 'recorded_at' => '2026-09-10', 'bill_path' => 'x.jpg',
        ]);

        expect(ProfitCalculator::repairCostTotalFor(2026, 9))->toBe(777.0);
        expect(ProfitCalculator::repairCostTotalFor(2026, 10))->toBe(0.0);

        $this->put("/admin/repairs/{$record->id}", [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'type' => 'repair',
            'mileage' => 1000,
            'cost' => 777,
            'date' => '2026-10-10',
        ]);

        expect(ProfitCalculator::repairCostTotalFor(2026, 9))->toBe(0.0);
        expect(ProfitCalculator::repairCostTotalFor(2026, 10))->toBe(777.0);
    });
});

describe('the Total Cost card\'s full-calculation modal', function () {
    it('is clickable, opening its own modal', function () {
        repairsAdmin();

        $response = $this->get('/admin/repairs');

        $response->assertSee('data-bs-target="#modal-repairs-total-cost"', false);
        $response->assertSee('id="modal-repairs-total-cost"', false);
    });

    it('breaks the total down by record type, matching the current filter', function () {
        repairsAdmin();
        $vehicle = repairsVehicle();
        $driver = repairsDriver();
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair',
            'cost' => 500, 'recorded_at' => '2026-09-10', 'bill_path' => 'x.jpg',
        ]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'service',
            'cost' => 300, 'recorded_at' => '2026-09-12', 'bill_path' => 'y.jpg',
        ]);

        $response = $this->get('/admin/repairs');

        $response->assertSeeInOrder(['Total Cost — Full Calculation', 'Vehicle Repair', 'Rs. 500.00', 'Vehicle Service', 'Rs. 300.00', 'Total Cost', 'Rs. 800.00']);
    });
});
