<?php

use App\Models\Driver;
use App\Models\DriverDepositTransfer;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\HirePayment;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLeasing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday midday, mid-September — "this month" below is September 2026.
    $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
});

function dashboardAdmin(array $permissions = ['drivers.view', 'vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function dashboardVehicle(array $attributes = []): Vehicle
{
    return Vehicle::create($attributes + [
        'model' => 'ZZZ Prius', 'condition' => 'Good', 'seats' => 4, 'pax' => 4,
    ]);
}

function dashboardHire(array $attributes = []): Hire
{
    return Hire::create($attributes + [
        'tour_type' => 'drop_pickup', 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        'payment_type' => 'cash', 'start_time' => '2026-09-10 09:00:00',
    ]);
}

function dashboardDriver(string $name = 'ZZZ Test Driver'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-LIC-'.random_int(1000, 9999),
        'contact_number' => '0770000'.random_int(100, 999),
        'email' => strtolower(str_replace(' ', '.', $name)).random_int(1000, 9999).'@example.test',
        'password' => 'irrelevant-hashed-value',
    ]);
}

describe('the seven summary cards', function () {
    it('shows them in order: hire value, our hire value, commission, expenses, salary, profit, credit hires', function () {
        dashboardAdmin();
        $hire = dashboardHire();
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);

        $response = $this->get('/admin');

        $response->assertOk();
        $labels = ['Total Hire Value', 'Total Our Hire Value', 'Total Commission', 'Total Expenses', 'Total All Drivers Salary', 'Total Profit', 'Total Credit Hires'];
        $content = $response->getContent();
        $positions = array_map(fn ($label) => strpos($content, $label), $labels);

        expect($positions)->not->toContain(false);
        expect($positions)->toBe(collect($positions)->sort()->values()->all());
    });

    it('includes this month\'s deductible expenses in the Total Expenses card', function () {
        dashboardAdmin();
        $hire = dashboardHire();
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'parking', 'amount' => 150]);
        // Not deductible — must not show up in the total.
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'repair', 'amount' => 9999]);

        $response = $this->get('/admin');

        $response->assertSee('Total Expenses');
        $response->assertSee('Rs. 650.00');
    });

    it('totals only this month\'s credit hires in the Total Credit Hires card, not cash ones or another month\'s', function () {
        dashboardAdmin();
        dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 1000, 'our_hire_value' => 800]);
        dashboardHire(['payment_type' => 'cash', 'hire_full_value' => 9999, 'our_hire_value' => 9999]);
        dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 7777, 'our_hire_value' => 7777, 'start_time' => '2026-08-10 09:00:00']);

        $response = $this->get('/admin');

        $response->assertSee('Total Credit Hires');
        $response->assertSee('Rs. 5,000.00');
    });

    it('splits the Total Credit Hires card into how much has been paid vs. is still pending', function () {
        dashboardAdmin();
        $settled = dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $settled->id, 'amount' => 4000, 'paid_at' => '2026-09-20']);
        $partial = dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 3000, 'our_hire_value' => 2000]);
        HirePayment::create(['hire_id' => $partial->id, 'amount' => 1000, 'paid_at' => '2026-09-21']);
        dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 1000, 'our_hire_value' => 800]);

        $response = $this->get('/admin');

        // Credit total 8,000; paid 4,000 + 1,000 = 5,000; pending 2,000 + 1,000 = 3,000.
        $response->assertSee('Rs. 8,000.00');
        $response->assertSee('Paid: Rs. 5,000.00');
        $response->assertSee('Pending: Rs. 3,000.00');
    });
});

describe('Vehicle Cards', function () {
    it('shows one card per vehicle, with its own hire figures', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $axio = dashboardVehicle(['model' => 'ZZZ Axio']);
        dashboardHire(['vehicle_id' => $prius->id, 'hire_full_value' => 10000, 'our_hire_value' => 7000]);
        dashboardHire(['vehicle_id' => $axio->id, 'hire_full_value' => 4000, 'our_hire_value' => 3000]);

        $response = $this->get('/admin');

        $response->assertSee('Vehicle Cards');
        $response->assertSeeInOrder(['ZZZ Prius', 'Rs. 10,000.00', 'Rs. 7,000.00']);
        $response->assertSeeInOrder(['ZZZ Axio', 'Rs. 4,000.00', 'Rs. 3,000.00']);
    });

    it('colors each card with the vehicle\'s own card color', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius', 'color' => '#ab12cd']);

        $response = $this->get('/admin');

        $response->assertSee('border-left: 4px solid #ab12cd', false);
    });

    it('falls back to a default color when none is set, so every card still differs', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $axio = dashboardVehicle(['model' => 'ZZZ Axio']);

        $response = $this->get('/admin');

        expect($prius->display_color)->not->toBe($axio->display_color);
        $response->assertSee('border-left: 4px solid '.$prius->display_color, false);
        $response->assertSee('border-left: 4px solid '.$axio->display_color, false);
    });

    it('does not mix one vehicle\'s hires into another\'s card', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $axio = dashboardVehicle(['model' => 'ZZZ Axio']);
        dashboardHire(['vehicle_id' => $prius->id, 'hire_full_value' => 10000, 'our_hire_value' => 7000]);

        $response = $this->get('/admin');

        // Axio has no hires this month — its card's figures all read zero.
        $response->assertSeeInOrder(['ZZZ Axio', 'Rs. 0.00']);
    });

    it('shows a friendly empty state with no vehicles at all', function () {
        dashboardAdmin();

        $response = $this->get('/admin');

        $response->assertSee('Vehicle Cards');
        $response->assertSee('No vehicles yet');
    });

    it('shows each vehicle\'s own credit hires total, not another vehicle\'s or another month\'s', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $axio = dashboardVehicle(['model' => 'ZZZ Axio']);
        dashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        dashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'cash', 'hire_full_value' => 9999, 'our_hire_value' => 9999]);
        dashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 7777, 'our_hire_value' => 7777, 'start_time' => '2026-08-10 09:00:00']);
        dashboardHire(['vehicle_id' => $axio->id, 'payment_type' => 'credit', 'hire_full_value' => 1500, 'our_hire_value' => 1200]);

        $response = $this->get('/admin');

        $response->assertSee('Credit Hires');
        $response->assertSeeInOrder(['ZZZ Prius', 'Rs. 4,000.00']);
        $response->assertSeeInOrder(['ZZZ Axio', 'Rs. 1,500.00']);
    });

    it('splits each vehicle\'s own Credit Hire tile into paid vs. pending', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $paid = dashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
        dashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 1000, 'our_hire_value' => 800]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['ZZZ Prius', 'Paid Rs. 4,000.00', 'Pending Rs. 1,000.00']);
    });

    it('shows each vehicle\'s own leasing installment and maintenance cost totals', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $leasing = VehicleLeasing::create([
            'vehicle_id' => $prius->id, 'type' => 'leasing', 'company' => 'ZZZ Finance',
            'loan_amount' => 1000000, 'monthly_installment' => 15000, 'balance_remaining' => 1000000,
            'start_date' => '2026-01-01', 'status' => 'active',
        ]);
        $leasing->settlements()->create(['year' => 2026, 'month' => 9, 'amount' => 15000]);
        $driver = dashboardDriver();
        $prius->maintenanceRecords()->create([
            'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 3000, 'mileage' => 1000,
            'recorded_at' => '2026-09-16', 'bill_path' => 'vehicle-maintenance/bill.jpg',
        ]);

        $response = $this->get('/admin');

        $response->assertSee('Leasing');
        $response->assertSee('Maintain Cost');
        $response->assertSeeInOrder(['ZZZ Prius', 'Rs. 15,000.00']);
        $response->assertSeeInOrder(['ZZZ Prius', 'Rs. 3,000.00']);
    });

    it('is hidden without the vehicles.view permission, even with drivers.view', function () {
        dashboardAdmin(['drivers.view']);
        dashboardVehicle();

        $response = $this->get('/admin');

        $response->assertOk();
        $response->assertDontSee('Vehicle Cards');
    });
});

describe('the Driver Deposits panel', function () {
    it('lists every driver with this month\'s deposited amount, richest first', function () {
        dashboardAdmin();
        $nimal = dashboardDriver('ZZZ Nimal');
        $kamal = dashboardDriver('ZZZ Kamal');
        DriverDepositTransfer::create(['driver_id' => $nimal->id, 'year' => 2026, 'month' => 9, 'amount' => 400, 'slip_path' => 'deposit-slips/zzz-1.jpg']);
        DriverDepositTransfer::create(['driver_id' => $kamal->id, 'year' => 2026, 'month' => 9, 'amount' => 1200, 'slip_path' => 'deposit-slips/zzz-2.jpg']);

        $response = $this->get('/admin');

        $response->assertSee('Driver Deposits');
        $response->assertSeeInOrder(['ZZZ Kamal', 'Rs. 1,200.00', 'ZZZ Nimal', 'Rs. 400.00']);
    });

    it('shows Rs. 0.00 for a driver with no deposit this month, and leaves other months out', function () {
        dashboardAdmin();
        $driver = dashboardDriver('ZZZ No Deposit');
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 8, 'amount' => 900, 'slip_path' => 'deposit-slips/zzz-3.jpg']);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['ZZZ No Deposit', 'Rs. 0.00']);
    });

    it('says so when there are no drivers yet', function () {
        dashboardAdmin();

        $response = $this->get('/admin');

        $response->assertSee('Driver Deposits');
        $response->assertSee('No drivers yet');
    });

    it('is hidden without the drivers.view permission', function () {
        dashboardAdmin(['vehicles.view']);
        dashboardDriver();

        $response = $this->get('/admin');

        $response->assertDontSee('Driver Deposits');
    });
});

it('shows nothing financial without the drivers.view permission', function () {
    dashboardAdmin(['vehicles.view']);
    dashboardVehicle();

    $response = $this->get('/admin');

    $response->assertOk();
    $response->assertDontSee('Total Hire Value');
    $response->assertDontSee('Vehicle Cards');
});
