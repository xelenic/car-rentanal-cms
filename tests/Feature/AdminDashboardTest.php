<?php

use App\Models\Driver;
use App\Models\DriverDepositTransfer;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\HirePayment;
use App\Models\SalaryAdvanceRequest;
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

describe('the summary cards\' full-calculation modals', function () {
    it('makes every top card clickable, opening its own modal', function () {
        dashboardAdmin();

        $response = $this->get('/admin');

        $modals = [
            'modal-dashboard-hire-value', 'modal-dashboard-our-value', 'modal-dashboard-commission',
            'modal-dashboard-expenses', 'modal-dashboard-salary', 'modal-profit-breakdown',
            'modal-dashboard-credit-hires',
        ];
        foreach ($modals as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('shows how Total Hire Value, Our Hire Value and Commission are derived from each other', function () {
        dashboardAdmin();
        dashboardHire(['hire_full_value' => 10000, 'our_hire_value' => 7000]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['Total Hire Value — Full Calculation', 'Rs. 7,000.00', 'Rs. 3,000.00', 'Rs. 10,000.00']);
        $response->assertSeeInOrder(['Total Our Hire Value — Full Calculation', 'Rs. 10,000.00', '-Rs. 3,000.00', 'Rs. 7,000.00']);
        $response->assertSeeInOrder(['Total Commission — Full Calculation', 'Rs. 10,000.00', '-Rs. 7,000.00', 'Rs. 3,000.00']);
    });

    it('shows the Total Expenses modal\'s deductible-category breakdown', function () {
        dashboardAdmin();
        $hire = dashboardHire();
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'parking', 'amount' => 150]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['Total Expenses — Full Calculation', 'Fuel', 'Rs. 500.00', 'Parking Tickets', 'Rs. 150.00', 'Total Expenses', 'Rs. 650.00']);
    });

    it('shows the Total All Drivers Salary modal\'s chain down from Our Hire Value', function () {
        dashboardAdmin();
        $hire = dashboardHire(['hire_full_value' => 10000, 'our_hire_value' => 7000]);
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 1000]);

        $response = $this->get('/admin');

        // Net before salary = 7000 - 1000 = 6000; salary = 20% = 1200.
        $response->assertSeeInOrder(['Total All Drivers Salary — Full Calculation', 'Rs. 7,000.00', '-Rs. 1,000.00', 'Rs. 6,000.00', '&times; 20%', 'Rs. 1,200.00'], false);
    });

    it('shows the Total Credit Hires modal\'s paid + pending = total breakdown', function () {
        dashboardAdmin();
        $paid = dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-20']);
        dashboardHire(['payment_type' => 'credit', 'hire_full_value' => 1000, 'our_hire_value' => 800]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['Total Credit Hires — Full Calculation', 'Rs. 4,000.00', 'Rs. 1,000.00', 'Rs. 5,000.00']);
    });

    it('makes every secondary card clickable, with its own breakdown modal', function () {
        dashboardAdmin();
        $prius = dashboardVehicle();
        $driver = dashboardDriver();
        $prius->maintenanceRecords()->create([
            'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 3000, 'mileage' => 1000,
            'recorded_at' => '2026-09-16', 'bill_path' => 'vehicle-maintenance/bill.jpg',
        ]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['Repair Cost — Full Calculation', 'ZZZ Prius', 'Rs. 3,000.00']);
        $response->assertSee('Avg. Day Hire Rate — Full Calculation');
        $response->assertSee('Salary Advanced — Full Calculation');
        $response->assertSee('Pending Deposit — Full Calculation');
    });

    it('shows the Avg. Day Hire Rate modal\'s total \u00f7 count breakdown', function () {
        dashboardAdmin();
        dashboardHire(['tour_type' => 'day_tour', 'hire_full_value' => 6000]);
        dashboardHire(['tour_type' => 'day_tour', 'hire_full_value' => 4000]);
        dashboardHire(['tour_type' => 'drop_pickup', 'hire_full_value' => 99999]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['Avg. Day Hire Rate — Full Calculation', 'Rs. 10,000.00', '2', 'Rs. 5,000.00']);
    });

    it('lists each driver\'s own approved advance in the Salary Advanced modal', function () {
        dashboardAdmin();
        $driver = dashboardDriver('ZZZ Advance Driver');
        SalaryAdvanceRequest::create([
            'driver_id' => $driver->id, 'amount' => 2500, 'status' => 'approved', 'reviewed_at' => '2026-09-10',
        ]);

        $response = $this->get('/admin');

        $response->assertSeeInOrder(['Salary Advanced — Full Calculation', 'ZZZ Advance Driver', 'Rs. 2,500.00', 'Salary Advanced', 'Rs. 2,500.00']);
    });

    it('lists each driver\'s own outstanding balance in the Pending Deposit modal, clamped at zero', function () {
        dashboardAdmin();
        $owing = dashboardDriver('ZZZ Owing Driver');
        dashboardHire(['driver_id' => $owing->id, 'hire_full_value' => 5000, 'our_hire_value' => 5000]);
        $ahead = dashboardDriver('ZZZ Ahead Driver');
        dashboardHire(['driver_id' => $ahead->id, 'hire_full_value' => 1000, 'our_hire_value' => 1000]);
        DriverDepositTransfer::create(['driver_id' => $ahead->id, 'year' => 2026, 'month' => 9, 'amount' => 999999, 'slip_path' => 'deposit-slips/zzz-ahead.jpg']);

        $response = $this->get('/admin');

        // Owing driver's deposit_amount (5000) is still outstanding; the
        // ahead driver transferred far more than owed, clamped at 0 rather
        // than offsetting the other driver's balance — so they're left out
        // of this modal's breakdown entirely (they still show up elsewhere
        // on the page, in the Driver Deposits panel).
        $response->assertSeeInOrder(['Pending Deposit — Full Calculation', 'ZZZ Owing Driver', 'Rs. 5,000.00', 'Pending Deposit', 'Rs. 5,000.00']);
        $response->assertViewHas('secondary', fn ($secondary) => collect($secondary['pending_deposit_by_driver'])->pluck('driver.name')->all() === ['ZZZ Owing Driver']);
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

    it('makes every metric tile clickable, carrying the vehicle id and metric for the shared breakdown modal', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);

        $response = $this->get('/admin');

        $response->assertSee('data-bs-target="#modal-vehicle-metric-breakdown"', false);
        foreach (['hire_value', 'our_value', 'commission', 'credit_hire', 'expenses', 'leasing', 'maintenance', 'profit'] as $metric) {
            $response->assertSee('data-vehicle-id="'.$prius->id.'" data-metric="'.$metric.'"', false);
        }
    });

    it('builds the full-calculation payload for each of a vehicle\'s own metric tiles', function () {
        dashboardAdmin();
        $prius = dashboardVehicle(['model' => 'ZZZ Prius']);
        $hire = dashboardHire(['vehicle_id' => $prius->id, 'hire_full_value' => 10000, 'our_hire_value' => 7000]);
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 1000]);
        $driver = dashboardDriver();
        $prius->maintenanceRecords()->create([
            'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 500, 'mileage' => 1000,
            'recorded_at' => '2026-09-16', 'bill_path' => 'vehicle-maintenance/bill.jpg',
        ]);

        $response = $this->get('/admin');

        $response->assertViewHas('vehicleCards', function ($vehicleCards) {
            $modals = collect($vehicleCards)->firstWhere('vehicle.model', 'ZZZ Prius')['metric_modals'];

            // Our Hire Value (7,000) + Commission (3,000) = Total Hire Value (10,000).
            expect($modals['hire_value']['total']['value'])->toBe('Rs. 10,000.00');
            expect($modals['hire_value']['rows'][0])->toBe(['label' => 'Our Hire Value', 'value' => 'Rs. 7,000.00']);

            // Expenses: 1,000 of fuel.
            expect($modals['expenses']['rows'])->toBe([['label' => 'Fuel', 'value' => 'Rs. 1,000.00']]);
            expect($modals['expenses']['total']['value'])->toBe('Rs. 1,000.00');

            // Maintain Cost: one repair record for 500.
            expect($modals['maintenance']['rows'][0]['label'])->toStartWith('Vehicle Repair');
            expect($modals['maintenance']['total']['value'])->toBe('Rs. 500.00');

            // No leasing settlements this month.
            expect($modals['leasing']['rows'])->toBe([]);
            expect($modals['leasing']['total']['value'])->toBe('Rs. 0.00');

            // Net before salary = 7,000 - 1,000 = 6,000; profit = 6,000 - 20% salary (1,200) - 0 leasing - 500 maintenance = 4,300.
            expect($modals['profit']['total']['value'])->toBe('Rs. 4,300.00');

            return true;
        });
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
