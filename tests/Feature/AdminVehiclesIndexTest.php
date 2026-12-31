<?php

use App\Models\Hire;
use App\Models\HirePayment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday midday, mid-September — "this month" below is September 2026.
    $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
});

function vehiclesIndexAdmin(array $permissions = ['vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function vehiclesIndexVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function vehiclesIndexHire(array $attributes = []): Hire
{
    return Hire::create($attributes + [
        'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
        'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00',
    ]);
}

describe('the Credit Hires column', function () {
    it('shows each vehicle\'s own credit hires total for the selected month, not another vehicle\'s or another month\'s', function () {
        vehiclesIndexAdmin();
        $prius = vehiclesIndexVehicle('ZZZ Prius');
        $axio = vehiclesIndexVehicle('ZZZ Axio');
        vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000]);
        vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'cash', 'hire_full_value' => 9999]);
        vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 7777, 'start_time' => '2026-08-10 10:00:00']);
        vehiclesIndexHire(['vehicle_id' => $axio->id, 'payment_type' => 'credit', 'hire_full_value' => 1500]);

        $response = $this->get('/admin/vehicles');

        $response->assertOk();
        $response->assertSee('Credit Hires');
        $response->assertSeeInOrder(['ZZZ Prius', 'Rs. 4,000.00']);
        $response->assertSeeInOrder(['ZZZ Axio', 'Rs. 1,500.00']);
    });

    it('reads zero for a vehicle with no credit hires this month', function () {
        vehiclesIndexAdmin();
        vehiclesIndexVehicle('ZZZ Prius');

        $response = $this->get('/admin/vehicles');

        $response->assertSeeInOrder(['ZZZ Prius', 'Rs. 0.00']);
    });
});

it('totals every vehicle\'s credit hires into the fleet-wide summary card', function () {
    vehiclesIndexAdmin();
    $prius = vehiclesIndexVehicle('ZZZ Prius');
    $axio = vehiclesIndexVehicle('ZZZ Axio');
    vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000]);
    vehiclesIndexHire(['vehicle_id' => $axio->id, 'payment_type' => 'credit', 'hire_full_value' => 1500]);
    vehiclesIndexHire(['vehicle_id' => $axio->id, 'payment_type' => 'cash', 'hire_full_value' => 9999]);

    $response = $this->get('/admin/vehicles');

    $response->assertSee('Total Credit Hires');
    $response->assertSee('Rs. 5,500.00');
});

it('splits the fleet-wide credit hires summary card into paid vs. pending', function () {
    vehiclesIndexAdmin();
    $prius = vehiclesIndexVehicle('ZZZ Prius');
    $axio = vehiclesIndexVehicle('ZZZ Axio');
    $paidHire = vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000]);
    HirePayment::create(['hire_id' => $paidHire->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
    vehiclesIndexHire(['vehicle_id' => $axio->id, 'payment_type' => 'credit', 'hire_full_value' => 1500]);

    $response = $this->get('/admin/vehicles');

    $response->assertSee('Paid: Rs. 4,000.00');
    $response->assertSee('Pending: Rs. 1,500.00');
});

describe('the summary cards\' full-calculation modals', function () {
    it('makes every card clickable, opening its own modal', function () {
        vehiclesIndexAdmin();

        $response = $this->get('/admin/vehicles');

        foreach (['modal-vehicles-full-value', 'modal-vehicles-our-value', 'modal-vehicles-credit-hires'] as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('breaks Total Full Value and Total Our Hire Value down by vehicle', function () {
        vehiclesIndexAdmin();
        $prius = vehiclesIndexVehicle('ZZZ Prius');
        $axio = vehiclesIndexVehicle('ZZZ Axio');
        vehiclesIndexHire(['vehicle_id' => $prius->id, 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        vehiclesIndexHire(['vehicle_id' => $axio->id, 'hire_full_value' => 1500, 'our_hire_value' => 1000]);

        $response = $this->get('/admin/vehicles');

        $response->assertSeeInOrder(['Total Full Value — Full Calculation', 'ZZZ Prius', 'Rs. 4,000.00', 'ZZZ Axio', 'Rs. 1,500.00', 'Total Full Value', 'Rs. 5,500.00']);
        $response->assertSeeInOrder(['Total Our Hire Value — Full Calculation', 'ZZZ Prius', 'Rs. 3,000.00', 'ZZZ Axio', 'Rs. 1,000.00', 'Total Our Hire Value', 'Rs. 4,000.00']);
    });

    it('shows the Total Credit Hires modal\'s paid + pending = total breakdown', function () {
        vehiclesIndexAdmin();
        $prius = vehiclesIndexVehicle('ZZZ Prius');
        $paidHire = vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000]);
        HirePayment::create(['hire_id' => $paidHire->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
        vehiclesIndexHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 1500]);

        $response = $this->get('/admin/vehicles');

        $response->assertSeeInOrder(['Total Credit Hires — Full Calculation', 'Rs. 4,000.00', 'Rs. 1,500.00', 'Total Credit Hires', 'Rs. 5,500.00']);
    });
});
