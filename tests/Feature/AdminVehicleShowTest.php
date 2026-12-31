<?php

use App\Models\Driver;
use App\Models\Hire;
use App\Models\HirePayment;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function vehicleShowAdmin(array $permissions = ['vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function vehicleShowVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function vehicleShowHire(array $attributes = []): Hire
{
    return Hire::create($attributes + [
        'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
        'payment_type' => 'cash', 'start_time' => now()->subDay(),
    ]);
}

it('is forbidden without the vehicles.view permission', function () {
    $vehicle = vehicleShowVehicle();
    vehicleShowAdmin([]);

    $this->get('/admin/vehicles/'.$vehicle->id)->assertForbidden();
});

describe('the summary cards', function () {
    it('total this vehicle\'s hires for the selected month only, excluding cancelled ones', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $someoneElse = vehicleShowVehicle('ZZZ Hiace');

        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-12 10:00:00', 'hire_full_value' => 3000, 'our_hire_value' => 2000]);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-14 10:00:00', 'hire_full_value' => 9999, 'our_hire_value' => 9999, 'status' => 'cancelled']);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-08-10 10:00:00', 'hire_full_value' => 6666, 'our_hire_value' => 6666]);
        vehicleShowHire(['vehicle_id' => $someoneElse->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 7777, 'our_hire_value' => 7777]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        $response->assertOk();
        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['hire_count'] === 2
            && $summary['hire_full_value_total'] === 8000.0
            && $summary['our_hire_value_total'] === 5500.0
            && $summary['commission_total'] === 2500.0);
        $response->assertSeeInOrder([
            'Summary &middot; September 2026',
            'Total Full Value', 'Rs. 8,000.00', '2 hires',
            'Our Hire Value', 'Rs. 5,500.00',
            'Total Commission', 'Rs. 2,500.00',
        ], false);
    });

    it('shows this vehicle\'s credit hires total for the selected month, not another vehicle\'s or another month\'s', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $someoneElse = vehicleShowVehicle('ZZZ Hiace');

        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'cash', 'hire_full_value' => 9999, 'our_hire_value' => 9999]);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-08-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 6666, 'our_hire_value' => 6666]);
        vehicleShowHire(['vehicle_id' => $someoneElse->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 7777, 'our_hire_value' => 7777]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['credit_hire_value_total'] === 4000.0);
        $response->assertSeeInOrder(['Credit Hires', 'Rs. 4,000.00']);
    });

    it('splits the Credit Hires card into paid vs. pending for this vehicle and month', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $paid = vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 2000, 'our_hire_value' => 1500]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['credit_hire_paid_total'] === 4000.0
            && $summary['credit_hire_pending_total'] === 2000.0);
        $response->assertSee('Paid Rs. 4,000.00');
        $response->assertSee('Pending Rs. 2,000.00');
    });

    it('shows the month\'s maintenance cost and the resulting net revenue', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $driver = Driver::create([
            'name' => 'ZZZ Driver', 'license' => 'ZZZ-DRV', 'contact_number' => '0770000000',
            'email' => 'zzz.driver@example.com', 'password' => bcrypt('testpass123'),
        ]);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);

        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 400,
            'recorded_at' => '2026-09-16', 'bill_path' => 'zzz-1.jpg',
        ]);
        test()->travelTo(Carbon::parse('2026-08-16 12:00:00'));
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 9999,
            'recorded_at' => '2026-08-16', 'bill_path' => 'zzz-2.jpg',
        ]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        // Commission is 1500 (5000 - 3500), less 400 maintenance = 1100 net revenue.
        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['maintenance_total'] === 400.0
            && $summary['net_revenue'] === 1100.0);
        $response->assertSeeInOrder([
            'Maintenance Cost', 'Rs. 400.00',
            'Net Revenue', 'Rs. 1,100.00', 'After maintenance',
        ], false);
    });

    it('defaults to the most recent month this vehicle has hires in, when nothing has been picked yet', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-08-10 10:00:00', 'hire_full_value' => 6666, 'our_hire_value' => 6666]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id);

        $response->assertViewHas('selectedYear', 2026);
        $response->assertViewHas('selectedMonth', 8);
        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['hire_full_value_total'] === 6666.0);
        $response->assertSee('Summary &middot; August 2026', false);
    });

    it('can be switched to another month with the page\'s own dropdowns', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-10-10 10:00:00', 'hire_full_value' => 4001, 'our_hire_value' => 4001]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=10');

        $response->assertSee('Summary &middot; October 2026', false);
        $response->assertSee('<option value="10" selected>October</option>', false);
    });
});

describe('the summary cards\' full-calculation modals', function () {
    it('makes every card clickable, opening its own modal', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();

        $response = $this->get('/admin/vehicles/'.$vehicle->id);

        $modals = [
            'modal-vehicle-full-value', 'modal-vehicle-our-value', 'modal-vehicle-commission',
            'modal-vehicle-credit-hires', 'modal-vehicle-maintenance', 'modal-vehicle-net-revenue',
        ];
        foreach ($modals as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('shows how Total Full Value, Our Hire Value and Commission are derived from each other', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 8000, 'our_hire_value' => 5500]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        $response->assertSeeInOrder(['Total Full Value — Full Calculation', 'Rs. 5,500.00', 'Rs. 2,500.00', 'Rs. 8,000.00']);
        $response->assertSeeInOrder(['Our Hire Value — Full Calculation', 'Rs. 8,000.00', '-Rs. 2,500.00', 'Rs. 5,500.00']);
        $response->assertSeeInOrder(['Total Commission — Full Calculation', 'Rs. 8,000.00', '-Rs. 5,500.00', 'Rs. 2,500.00']);
    });

    it('shows the Credit Hires modal\'s paid + pending = total breakdown', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $paid = vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 2000, 'our_hire_value' => 1500]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        $response->assertSeeInOrder(['Credit Hires — Full Calculation', 'Rs. 4,000.00', 'Rs. 2,000.00', 'Rs. 6,000.00']);
    });

    it('lists this month\'s maintenance records in the Maintenance Cost modal', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $driver = Driver::create([
            'name' => 'ZZZ Driver', 'license' => 'ZZZ-DRV', 'contact_number' => '0770000000',
            'email' => 'zzz.driver2@example.com', 'password' => bcrypt('testpass123'),
        ]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 400,
            'recorded_at' => '2026-09-16', 'bill_path' => 'zzz-1.jpg',
        ]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        $response->assertSeeInOrder(['Maintenance Cost — Full Calculation', 'Vehicle Repair', 'Rs. 400.00', 'Maintenance Cost', 'Rs. 400.00']);
    });

    it('shows the Net Revenue modal\'s commission minus maintenance chain', function () {
        vehicleShowAdmin();
        $vehicle = vehicleShowVehicle();
        $driver = Driver::create([
            'name' => 'ZZZ Driver', 'license' => 'ZZZ-DRV', 'contact_number' => '0770000000',
            'email' => 'zzz.driver3@example.com', 'password' => bcrypt('testpass123'),
        ]);
        vehicleShowHire(['vehicle_id' => $vehicle->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 400,
            'recorded_at' => '2026-09-16', 'bill_path' => 'zzz-1.jpg',
        ]);

        $response = $this->get('/admin/vehicles/'.$vehicle->id.'?year=2026&month=9');

        // Commission 1,500 - maintenance 400 = 1,100.
        $response->assertSeeInOrder(['Net Revenue — Full Calculation', 'Rs. 1,500.00', '-Rs. 400.00', 'Net Revenue', 'Rs. 1,100.00']);
    });
});
