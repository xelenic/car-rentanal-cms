<?php

use App\Models\Driver;
use App\Models\Hire;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function vehicleRevenueAdmin(array $permissions = ['vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function vehicleRevenueVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

it('is forbidden without the vehicles.view permission', function () {
    vehicleRevenueAdmin([]);

    $this->get('/admin/vehicle-revenue')->assertForbidden();
});

describe('the summary cards\' full-calculation modals', function () {
    it('makes every card clickable, opening its own modal', function () {
        vehicleRevenueAdmin();

        $response = $this->get('/admin/vehicle-revenue');

        $response->assertOk();
        foreach (['modal-revenue-full-value', 'modal-revenue-commission', 'modal-revenue-net'] as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('breaks Total Full Value and Total Commission down by vehicle', function () {
        vehicleRevenueAdmin();
        $prius = vehicleRevenueVehicle('ZZZ Prius');
        $axio = vehicleRevenueVehicle('ZZZ Axio');
        Hire::create([
            'vehicle_id' => $prius->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => now(), 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        ]);
        Hire::create([
            'vehicle_id' => $axio->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => now(), 'hire_full_value' => 4000, 'our_hire_value' => 3000,
        ]);

        $response = $this->get('/admin/vehicle-revenue');

        // Sorted by commission desc: Prius (3,000) before Axio (1,000).
        $response->assertSeeInOrder(['Total Full Value — Full Calculation', 'ZZZ Prius', 'Rs. 10,000.00', 'ZZZ Axio', 'Rs. 4,000.00', 'Total Full Value', 'Rs. 14,000.00']);
        $response->assertSeeInOrder(['Total Commission — Full Calculation', 'ZZZ Prius', 'Rs. 3,000.00', 'ZZZ Axio', 'Rs. 1,000.00', 'Total Commission', 'Rs. 4,000.00']);
    });

    it('shows the Net Revenue modal\'s commission minus maintenance chain', function () {
        vehicleRevenueAdmin();
        $prius = vehicleRevenueVehicle('ZZZ Prius');
        Hire::create([
            'vehicle_id' => $prius->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => now(), 'hire_full_value' => 5000, 'our_hire_value' => 3500,
        ]);
        $driver = Driver::create([
            'name' => 'ZZZ Driver', 'license' => 'ZZZ-DRV', 'contact_number' => '0770000000',
            'email' => 'zzz.driver@example.com', 'password' => bcrypt('testpass123'),
        ]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $prius->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 400,
            'recorded_at' => now(), 'bill_path' => 'zzz-1.jpg',
        ]);

        $response = $this->get('/admin/vehicle-revenue');

        // Commission 1,500 - maintenance 400 = 1,100.
        $response->assertSeeInOrder(['Net Revenue — Full Calculation', 'Rs. 1,500.00', '-Rs. 400.00', 'Net Revenue', 'Rs. 1,100.00']);
    });
});
