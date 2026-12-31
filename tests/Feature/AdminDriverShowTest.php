<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\DriverArrearsLoan;
use App\Models\DriverDepositTransfer;
use App\Models\DriverPayroll;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\HireLocation;
use App\Models\HirePayment;
use App\Models\Location;
use App\Models\Package;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use App\Support\SelectedPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function driverShowAdmin(array $permissions = ['drivers.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function driverShowDriver(string $name = 'ZZZ Nimal'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-'.$name,
        'contact_number' => '0770000000',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
        'password' => bcrypt('testpass123'),
    ]);
}

function driverShowVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function driverShowCustomer(string $name = 'ZZZ Customer'): Customer
{
    return Customer::create(['name' => $name, 'phone' => '0770000000']);
}

function driverShowHire(array $attributes = []): Hire
{
    return Hire::create($attributes + [
        'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
        'payment_type' => 'cash', 'start_time' => now()->subDay(),
    ]);
}

it('is forbidden without the drivers.view permission', function () {
    $driver = driverShowDriver();
    driverShowAdmin([]);

    $this->get('/admin/drivers/'.$driver->id)->assertForbidden();
});

it('shows the driver\'s name, license and contact details', function () {
    driverShowAdmin();
    $driver = driverShowDriver('ZZZ Sunil');

    $response = $this->get('/admin/drivers/'.$driver->id);

    $response->assertOk();
    $response->assertSee('ZZZ Sunil');
    $response->assertSee('ZZZ-ZZZ Sunil');
    $response->assertSee('0770000000');
    $response->assertSee('zzz.sunil@example.com');
});

describe('the summary cards', function () {
    it('total this driver\'s hires for the selected month only, excluding cancelled ones', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $someoneElse = driverShowDriver('ZZZ Kamal');

        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'hire_full_value' => 3000, 'our_hire_value' => 2000]);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-14 10:00:00', 'hire_full_value' => 9999, 'our_hire_value' => 9999, 'status' => 'cancelled']);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-10 10:00:00', 'hire_full_value' => 6666, 'our_hire_value' => 6666]);
        driverShowHire(['driver_id' => $someoneElse->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 7777, 'our_hire_value' => 7777]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertOk();
        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['hire_count'] === 2
            && $summary['hire_full_value_total'] === 8000.0
            && $summary['our_hire_value_total'] === 5500.0
            && $summary['commission_total'] === 2500.0);
        $response->assertSeeInOrder([
            'Summary &middot; September 2026',
            'Total Full Hire Value', 'Rs. 8,000.00', '2 hires',
            'Our Hire Value', 'Rs. 5,500.00',
            'Total Commission', 'Rs. 2,500.00',
        ], false);
    });

    it('shows this driver\'s credit hires total for the selected month, not another driver\'s or another month\'s', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $someoneElse = driverShowDriver('ZZZ Kamal');

        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'cash', 'hire_full_value' => 9999, 'our_hire_value' => 9999]);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 6666, 'our_hire_value' => 6666]);
        driverShowHire(['driver_id' => $someoneElse->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 7777, 'our_hire_value' => 7777]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['credit_hire_value_total'] === 4000.0);
        $response->assertSeeInOrder(['Credit Hires', 'Rs. 4,000.00']);
    });

    it('splits this driver\'s Credit Hires card into paid vs. pending for the selected month', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $paid = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 2000, 'our_hire_value' => 1500]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['credit_hire_paid_total'] === 4000.0
            && $summary['credit_hire_pending_total'] === 2000.0);
        $response->assertSee('Paid Rs. 4,000.00');
        $response->assertSee('Pending Rs. 2,000.00');
    });

    it('show the month\'s driver salary, deposit amount and what\'s still to be deposited', function () {
        driverShowAdmin();
        $driver = driverShowDriver();

        // Cash hire 5000 (our value 3500) less 1000 fuel: deposit 4000; salary 20% of (3500 - 1000) = 500.
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00']);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 1000]);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 1500, 'slip_path' => 'deposit-slips/zzz.jpg']);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 8, 'amount' => 9999, 'slip_path' => 'deposit-slips/zzz.jpg']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['salary_payable'] === 500.0
            && $summary['deposit_amount'] === 4000.0
            && $summary['deposit_transferred_total'] === 1500.0
            && $summary['to_be_deposited'] === 2500.0);
        $response->assertSeeInOrder([
            'Driver Salary', 'Rs. 500.00', 'Not finalized yet',
            'Driver Deposit Amount', 'Rs. 4,000.00',
            'To Be Deposited', 'Rs. 2,500.00', 'Rs. 1,500.00 already transferred',
        ]);
    });

    it('show nothing left to deposit, not a negative figure, once more than the deposit was transferred', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 2000, 'our_hire_value' => 1500]);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 2500, 'slip_path' => 'deposit-slips/zzz.jpg']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['to_be_deposited'] === 0.0);
        $response->assertSeeInOrder(['To Be Deposited', 'Rs. 0.00', 'Rs. 2,500.00 already transferred']);
    });

    it('follow the month the navbar shows when the page is opened without one', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        // Only August has hires — but nothing's been picked, so the navbar shows this real month.
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-10 10:00:00', 'hire_full_value' => 6666]);

        $response = $this->get('/admin/drivers/'.$driver->id);

        $response->assertViewHas('selectedMonth', 9);
        $response->assertViewHas('periodSummary', fn (array $summary) => $summary['hire_full_value_total'] === 0.0);
        $response->assertSee('Summary &middot; September 2026', false);
    });

    it('follow a month the navbar picked, even one this driver has no hires in, and still offer it in the month dropdown', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-10 10:00:00', 'hire_full_value' => 6666]);
        SelectedPeriod::remember(2026, 10);

        $response = $this->get('/admin/drivers/'.$driver->id);

        $response->assertSee('Summary &middot; October 2026', false);
        $response->assertSee('<option value="10" selected>October</option>', false);
        $response->assertSee('<option value="8" >August</option>', false);
        $response->assertDontSee('Rs. 6,666.00');
    });
});

describe('the summary cards\' full-calculation modals', function () {
    it('makes every summary card clickable, opening its own modal', function () {
        driverShowAdmin();
        $driver = driverShowDriver();

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        foreach ([
            'modal-driver-full-value', 'modal-driver-our-value', 'modal-driver-commission',
            'modal-driver-credit-hires', 'modal-driver-expenses', 'modal-driver-salary',
            'modal-driver-deposit', 'modal-driver-to-be-deposited',
        ] as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('shows how Total Full Hire Value, Our Hire Value and Commission are derived from each other', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1500, 'our_hire_value' => 1000]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSeeInOrder(['Total Full Hire Value — Full Calculation', 'Our Hire Value', 'Rs. 1,000.00', '+ Total Commission', 'Rs. 500.00', 'Rs. 1,500.00']);
        $response->assertSeeInOrder(['Our Hire Value — Full Calculation', 'Total Full Hire Value', 'Rs. 1,500.00', '− Total Commission', '-Rs. 500.00', 'Rs. 1,000.00']);
        $response->assertSeeInOrder(['Total Commission — Full Calculation', 'Rs. 1,500.00', '− Our Hire Value', '-Rs. 1,000.00', 'Rs. 500.00']);
    });

    it('shows the Credit Hires modal\'s paid + pending = total breakdown', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $paid = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-15']);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 2000, 'our_hire_value' => 1500]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSeeInOrder([
            'Credit Hires — Full Calculation',
            'Rs. 4,000.00', '+ Pending — not yet settled', 'Rs. 2,000.00',
            'Credit Hires', 'Rs. 6,000.00',
        ]);
    });

    it('shows the Total Expenses modal\'s full category breakdown, including categories that don\'t affect salary or deposit', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 200]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'repair', 'amount' => 300]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'emergency', 'amount' => 50]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSeeInOrder([
            'Total Expenses — Full Calculation',
            'Fuel', 'Rs. 200.00',
            'Vehicle Repair', 'Rs. 300.00',
            'Emergency', 'Rs. 50.00',
            'Total Expenses', 'Rs. 550.00',
        ]);
    });

    it('shows the Driver Salary modal\'s full chain down to Net Salary Payable', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1500, 'our_hire_value' => 1000]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 200]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

        $response->assertSeeInOrder([
            'Driver Salary — Full Calculation',
            'Rs. 1,000.00', // Our Hire Value
            'Fuel', '-Rs. 200.00',
            'Net Before Salary', 'Rs. 800.00',
            '&times; 20%', 'Rs. 160.00',
            'Net Salary Payable', 'Rs. 160.00',
            'Not yet finalized',
        ], false);
    });

    it('shows the finalized amount, not the live figure, once payroll has been made', function () {
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1500, 'our_hire_value' => 1000]);
        $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9, 'manual_adjustment' => 50]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

        $response->assertSee('Final Amount (after deposit balance, arrears loan, and manual adjustment)');
        $response->assertSee("this driver's hires or expenses have since changed", false);
        $response->assertSee('manual adjustment of Rs. 50.00');
    });

    it('breaks down the Driver Salary modal from the frozen payroll snapshot, not a live recalculation, once finalized', function () {
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1500, 'our_hire_value' => 1000]);
        $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9]);

        // Added after the payroll was already finalized — the frozen
        // breakdown must not include this.
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'hire_full_value' => 600, 'our_hire_value' => 400]);

        $payroll = DriverPayroll::where('driver_id', $driver->id)->first();

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

        $response->assertSeeInOrder([
            'Driver Salary — Full Calculation',
            'Our Hire Value', 'Rs. 1,000.00',
            'Less: Expenses', '-Rs. 0.00',
            'Net Before Salary', 'Rs. 1,000.00',
            '20%', 'Rs. 200.00',
            'Net Salary Payable', 'Rs. 200.00',
            'Final Amount', 'Rs. '.number_format($payroll->final_amount, 2),
        ]);
    });

    it('shows the Driver Deposit Amount modal\'s full chain', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 1000]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSeeInOrder([
            'Driver Deposit Amount — Full Calculation',
            'Total Full Hire Value', 'Rs. 5,000.00',
            'Credit Hires', '-Rs. 0.00',
            'Salary-deductible expenses', '-Rs. 1,000.00',
            'Driver Deposit Amount', 'Rs. 4,000.00',
        ]);
    });

    it('deducts "Repair" and "Emergency" expenses from the Driver Deposit Amount modal\'s "Other logged expenses" line, but not from salary', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'repair', 'amount' => 600]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'emergency', 'amount' => 400]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSeeInOrder([
            'Driver Deposit Amount — Full Calculation',
            'Other logged expenses', '-Rs. 1,000.00',
            'Driver Deposit Amount', 'Rs. 4,000.00',
        ]);
        // Neither category is salary-deductible — the driver keeps 20% of
        // the full, un-deducted our_hire_value_total (3,500 × 20% = 700).
        $response->assertViewHas('periodSummary', fn ($summary) => $summary['salary_payable'] === 700.0);
    });

    it('shows the To Be Deposited modal\'s deposit-minus-transferred chain', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 3500]);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 1500, 'slip_path' => 'deposit-slips/zzz.jpg']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSeeInOrder([
            'To Be Deposited — Full Calculation',
            'Driver Deposit Amount', 'Rs. 5,000.00',
            'Already Transferred', '-Rs. 1,500.00',
            'To Be Deposited', 'Rs. 3,500.00',
        ]);
    });
});

it('lists only the selected driver\'s hires for the selected month', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $customer = driverShowCustomer('ZZZ Amal');
    $vehicle = driverShowVehicle();

    driverShowHire([
        'driver_id' => $driver->id, 'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
        'start_time' => '2026-09-15 10:00:00', 'hire_full_value' => 4001,
    ]);
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-15 10:00:00', 'hire_full_value' => 4002]);
    driverShowHire([
        'driver_id' => driverShowDriver('ZZZ Kamal')->id, 'start_time' => '2026-09-15 10:00:00', 'hire_full_value' => 4003,
    ]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

    $response->assertOk();
    $response->assertSee('Rs. 4,001.00');
    $response->assertDontSee('Rs. 4,002.00');
    $response->assertDontSee('Rs. 4,003.00');
    $response->assertSee('ZZZ Amal');
    $response->assertSee('ZZZ Prius');
});

describe('the Earnings tab\'s hire rows', function () {
    it('links each hire to its own page on the Hires list, scoped to just it', function () {
        driverShowAdmin(['drivers.view', 'hires.view']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSee(route('admin.hires.index', ['driver_id' => $driver->id, 'hire_id' => $hire->id]));
    });

    it('shows each hire\'s destination, drawn from its own from/to locations', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        HireLocation::create(['hire_id' => $hire->id, 'role' => 'from', 'location_id' => Location::create(['name' => 'ZZZ Colombo Fort', 'latitude' => 6.9344, 'longitude' => 79.8428])->id]);
        HireLocation::create(['hire_id' => $hire->id, 'role' => 'to', 'location_id' => Location::create(['name' => 'ZZZ Kandy', 'latitude' => 7.2906, 'longitude' => 80.6337])->id]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertOk();
        $response->assertSeeInOrder(['ZZZ Colombo Fort', 'ZZZ Kandy']);
    });

    it('shows a multi day hire\'s destination as its stay locations in order', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00', 'tour_type' => 'multi_day']);
        HireLocation::create(['hire_id' => $hire->id, 'role' => 'stay', 'day_number' => 1, 'order' => 1, 'location_id' => Location::create(['name' => 'ZZZ Sigiriya', 'latitude' => 7.95, 'longitude' => 80.76])->id]);
        HireLocation::create(['hire_id' => $hire->id, 'role' => 'stay', 'day_number' => 2, 'order' => 1, 'location_id' => Location::create(['name' => 'ZZZ Ella', 'latitude' => 6.87, 'longitude' => 81.05])->id]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertOk();
        $response->assertSeeInOrder(['ZZZ Sigiriya', 'ZZZ Ella']);
    });

    it('shows a package hire\'s destination as the package name', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $package = Package::create(['name' => 'ZZZ Hill Country Package', 'hours' => 24, 'price' => 5000]);
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00', 'tour_type' => 'package', 'package_id' => $package->id]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertOk();
        $response->assertSee('ZZZ Hill Country Package');
    });

    it('offers no hire link or actions to someone without any hires permission', function () {
        driverShowAdmin(['drivers.view']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertDontSee(route('admin.hires.index', ['driver_id' => $driver->id, 'hire_id' => $hire->id]));
    });

    it('offers Delete to someone with hires.delete, hidden otherwise', function () {
        driverShowAdmin(['drivers.view', 'hires.delete']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSee(route('admin.hires.destroy', $hire), false);
    });

    it('deletes a hire and redirects back to the same driver tab and period', function () {
        driverShowAdmin(['drivers.view', 'hires.delete']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        $backUrl = '/admin/drivers/'.$driver->id.'?year=2026&month=9';

        $response = $this->from($backUrl)->delete(route('admin.hires.destroy', $hire));

        $response->assertRedirect($backUrl);
        expect(Hire::find($hire->id))->toBeNull();
    });

    it('lists each hire\'s own expenses in a collapsible panel under its row', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        $otherHire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-16 10:00:00']);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'parking', 'amount' => 150]);
        // Belongs to the other hire — must not show up under $hire's panel.
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $otherHire->id, 'category' => 'food', 'amount' => 9999]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSee('driver-hire-expenses-'.$hire->id, false);
        $response->assertSeeInOrder(['Fuel', 'Rs. 500.00', 'Parking Tickets', 'Rs. 150.00']);
    });

    it('shows "no expenses" for a hire with none logged', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSee('No expenses logged for this hire.');
    });

    it('offers Edit and Delete on a hire\'s own expenses, gated by hires.update and hires.delete', function () {
        driverShowAdmin(['drivers.view', 'hires.update', 'hires.delete']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        $expense = HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSee('modal-edit-expense-'.$expense->id, false);
        $response->assertSee(route('admin.expenses.update', $expense), false);
        $response->assertSee(route('admin.expenses.destroy', $expense), false);
    });

    it('hides Edit and Delete on a hire\'s own expenses from someone without those permissions', function () {
        driverShowAdmin(['drivers.view']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        $expense = HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertDontSee('modal-edit-expense-'.$expense->id, false);
        $response->assertDontSee(route('admin.expenses.destroy', $expense), false);
    });

    it('can edit and delete a hire\'s own expense from the Hires tab\'s panel, even when logged in a different month than the hire', function () {
        driverShowAdmin(['drivers.view', 'hires.update', 'hires.delete']);
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        test()->travelTo(Carbon::parse('2026-10-01 10:00:00'));
        // Logged the next month, so it falls outside the Expenses tab's own
        // $periodExpenses query for September — the Hires tab's panel must
        // still get its own edit modal.
        $expense = HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

        $response->assertSee('modal-edit-expense-'.$expense->id, false);

        $editResponse = $this->put(route('admin.expenses.update', $expense), ['category' => 'parking', 'amount' => 777, 'date' => '2026-09-16']);
        $editResponse->assertRedirect();
        expect($expense->refresh()->category)->toBe('parking');
        expect((float) $expense->amount)->toBe(777.0);

        $deleteResponse = $this->delete(route('admin.expenses.destroy', $expense));
        $deleteResponse->assertRedirect();
        expect(HireExpense::find($expense->id))->toBeNull();
    });
});

describe('exporting the Hires tab as CSV', function () {
    it('needs drivers.view', function () {
        $driver = driverShowDriver();
        driverShowAdmin([]);

        $this->get("/admin/drivers/{$driver->id}/hires/export?year=2026&month=9")->assertForbidden();
    });

    it('downloads a CSV with one row per hire and a Total row', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $customer = driverShowCustomer('ZZZ Amal');
        $vehicle = driverShowVehicle();
        // The vehicle maintenance record below is dated by recorded_at, not a
        // year/month column — travel there so "now" lands in September.
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));

        $cashHire = driverShowHire([
            'driver_id' => $driver->id, 'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'start_time' => '2026-09-15 10:00:00', 'hire_full_value' => 10000, 'our_hire_value' => 8000, 'payment_type' => 'cash',
        ]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $cashHire->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $cashHire->id, 'category' => 'parking', 'amount' => 100]);
        $creditHire = driverShowHire([
            'driver_id' => $driver->id, 'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'start_time' => '2026-09-20 10:00:00', 'hire_full_value' => 4000, 'our_hire_value' => 4000, 'payment_type' => 'credit',
        ]);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 3000, 'slip_path' => 'zzz.jpg']);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 250,
            'recorded_at' => now()->toDateString(), 'bill_path' => 'zzz.jpg',
        ]);

        $response = $this->get("/admin/drivers/{$driver->id}/hires/export?year=2026&month=9");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $rows = array_map('str_getcsv', explode("\n", trim($response->streamedContent())));

        expect($rows[0])->toBe([
            'Date', 'Hire', 'Full Value of Hire', 'Hire Value', 'Deposit Commission',
            'Fuel', 'High Way Charges', 'Driver Food', 'Other Chargess', 'Cost Of Hire',
            'Driver Charges', 'Full Cost Of Hire', 'Full Saving Of Hire',
            'Driver Payment', 'Deposit', 'Credit Hire', 'Car Repair',
        ]);

        // Cash hire: full 10,000, our 8,000, commission 2,000; cost 500+100=600;
        // driver charges (8,000-600)*20%=1,480; full cost 2,080; saving 5,920.
        // The "Hire" column is blank here — the fixture sets no from/to location.
        expect($rows[1])->toBe([
            '15/09/26', '', '10000.00', '8000.00', '2000.00',
            '500.00', '', '', '100.00', '600.00', '1480.00', '2080.00', '5920.00', '', '', '', '',
        ]);

        // Credit hire: full 4,000 appears again under Credit Hire.
        expect($rows[2])->toBe([
            '20/09/26', '', '4000.00', '4000.00', '0.00',
            '', '', '', '', '0.00', '800.00', '800.00', '3200.00', '', '', '4000.00', '',
        ]);

        $total = $rows[3];
        expect($total[0])->toBe('Total')
            ->and($total[2])->toBe('14000.00') // full value
            ->and($total[3])->toBe('12000.00') // our value
            ->and($total[14])->toBe('3000.00') // Deposit — transferred this month
            ->and($total[15])->toBe('4000.00') // Credit Hire total
            ->and($total[16])->toBe('250.00'); // Car Repair — vehicle maintenance total
    });

    it('leaves another month\'s hires out', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-15 10:00:00', 'hire_full_value' => 9999]);

        $response = $this->get("/admin/drivers/{$driver->id}/hires/export?year=2026&month=9");

        $rows = array_map('str_getcsv', explode("\n", trim($response->streamedContent())));
        expect($rows)->toHaveCount(2); // header + Total only
        expect($rows[1][0])->toBe('Total');
    });
});

it('matches an unscheduled hire into the month it was recorded', function () {
    driverShowAdmin();
    $driver = driverShowDriver();

    $unscheduled = driverShowHire(['driver_id' => $driver->id, 'start_time' => null, 'hire_full_value' => 4567]);
    $unscheduled->forceFill(['created_at' => '2026-09-20 10:00:00'])->saveQuietly();

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

    $response->assertOk();
    $response->assertSee('Rs. 4,567.00');
});

it('lists only the selected driver\'s expenses for the selected month, with category and amount', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $someoneElse = driverShowDriver('ZZZ Kamal');

    test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 1500]);
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'parking', 'amount' => 250]);
    HireExpense::create(['driver_id' => $someoneElse->id, 'category' => 'fuel', 'amount' => 9999]);

    test()->travelTo(Carbon::parse('2026-08-16 12:00:00'));
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'repair', 'amount' => 7777]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=expenses');

    $response->assertOk();
    $response->assertSee('Fuel');
    $response->assertSee('Rs. 1,500.00');
    $response->assertSee('Parking Tickets');
    $response->assertSee('Rs. 250.00');
    $response->assertDontSee('Rs. 9,999.00');
    $response->assertDontSee('Rs. 7,777.00');
    $response->assertViewHas('periodSummary', fn (array $summary) => $summary['expenses_total'] === 1750.0);
});

it('totals this driver\'s expenses for the selected month on the summary card', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $someoneElse = driverShowDriver('ZZZ Kamal');

    test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 1000]);
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'repair', 'amount' => 2000]);
    HireExpense::create(['driver_id' => $someoneElse->id, 'category' => 'fuel', 'amount' => 9999]);

    test()->travelTo(Carbon::parse('2026-08-16 12:00:00'));
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 7777]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');

    $response->assertOk();
    $response->assertViewHas('periodSummary', fn (array $summary) => $summary['expenses_total'] === 3000.0);
    $response->assertSeeInOrder(['Total Expenses', 'Rs. 3,000.00', '2 expenses logged']);
});

it('links to the receipt when an expense has one, and shows a hire\'s tour type when tied to one', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00']);

    test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    HireExpense::create([
        'driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 800,
        'receipt_path' => 'hire-expenses/'.$hire->id.'/receipt.jpg',
    ]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=expenses');

    $response->assertOk();
    $response->assertSee('Drop and Pickup');
    $response->assertSee(route('hire-expenses.receipt', HireExpense::first()));
});

it('shows the month\'s salary calculation, with only salary-deductible expenses in the breakdown', function () {
    driverShowAdmin();
    $driver = driverShowDriver();

    test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    driverShowHire([
        'driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00',
        'hire_full_value' => 1500, 'our_hire_value' => 1000,
    ]);
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 200]);
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'repair', 'amount' => 300]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

    $response->assertOk()->assertViewHas('tab', 'salary');
    $response->assertSee('Rs. 1,500.00'); // Total Hired Value
    $response->assertSee('Rs. 1,000.00'); // Our Hire Value
    $response->assertSee('Rs. 500.00');   // Commission
    $response->assertSee('Fuel');
    $response->assertSee('-Rs. 200.00');  // Deductible expense
    $response->assertSee('Rs. 800.00');   // Net Before Salary (1000 - 200)
    $response->assertSee('20% Driver Salary');
    $response->assertSee('Rs. 160.00');   // 20% of 800
    $response->assertSee('Net Salary Payable');
    // 'repair' isn't a salary-deductible category, so it's excluded from the
    // salary calculation itself (it still shows up in the Total Expenses
    // card's own all-category modal, which is a separate, honest breakdown).
    $response->assertViewHas('periodSalary', fn ($periodSalary) => ! array_key_exists('repair', $periodSalary['expenses_by_category']));
});

it('adds the Rs. 5,000 Seniority Allowance once a driver has completed 12 months of service', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $driver->update(['joined_at' => '2025-09-16']); // exactly 12 months before 2026-09-30
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'our_hire_value' => 1000]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

    $response->assertOk();
    $response->assertViewHas('periodSalary', fn (array $salary) => $salary['seniority_allowance'] === 5000.0
        && $salary['net_salary_payable'] === 5200.0); // 20% of 1000 + 5000
    $response->assertSeeInOrder(['Seniority Allowance', 'Rs. 5,000.00']);
});

it('withholds the Seniority Allowance from a driver who hasn\'t reached 12 months yet', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $driver->update(['joined_at' => '2025-10-01']); // under 12 months before 2026-09-30
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'our_hire_value' => 1000]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

    $response->assertOk();
    $response->assertViewHas('periodSalary', fn (array $salary) => $salary['seniority_allowance'] === 0.0);
    $response->assertDontSee('Seniority Allowance');
});

it('doesn\'t retroactively apply the Seniority Allowance to a month before the driver actually reached 12 months', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $driver->update(['joined_at' => '2025-09-16']);
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-10 10:00:00', 'our_hire_value' => 1000]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=8&tab=salary');

    $response->assertOk();
    $response->assertViewHas('periodSalary', fn (array $salary) => $salary['seniority_allowance'] === 0.0);
});

it('shows the Salary tab\'s own Credit Hires amount and count for the selected month, not another driver\'s or another month\'s', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $someoneElse = driverShowDriver('ZZZ Kamal');

    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 1500]);
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 2500]);
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-14 10:00:00', 'payment_type' => 'cash', 'hire_full_value' => 9999]);
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-08-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 9999]);
    driverShowHire(['driver_id' => $someoneElse->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 9999]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

    $response->assertOk();
    $response->assertSeeInOrder(['Credit Hires', 'Rs. 4,000.00', '2 hires']);
});

it('shows the Salary tab\'s own Credit Hires paid vs. pending split for the selected month', function () {
    driverShowAdmin();
    $driver = driverShowDriver();
    $paid = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 1500]);
    HirePayment::create(['hire_id' => $paid->id, 'amount' => 1500, 'paid_at' => '2026-09-15']);
    driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-12 10:00:00', 'payment_type' => 'credit', 'hire_full_value' => 2500]);

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

    $response->assertOk();
    $response->assertSeeInOrder(['Credit Hires', 'Rs. 4,000.00', '2 hires', 'Paid Rs. 1,500.00', 'Pending Rs. 2,500.00']);
});

it('says so when there are no hires to calculate salary from', function () {
    driverShowAdmin();
    $driver = driverShowDriver();

    $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

    $response->assertOk();
    $response->assertSee('No hires recorded for September 2026 yet.');
});

it('defaults to the Earnings tab, and switches to Expenses only when asked', function () {
    driverShowAdmin();
    $driver = driverShowDriver();

    test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 1234]);

    $default = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');
    $default->assertOk()->assertViewHas('tab', 'earnings');
    // The Expenses tab's own category sub-tabs only render when that tab is
    // active — unlike the Total Expenses card's modal (above every tab
    // alike), which names every category regardless.
    $default->assertDontSee('tab-expense-cat-fuel', false);

    $expensesTab = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=expenses');
    $expensesTab->assertOk()->assertViewHas('tab', 'expenses');
    $expensesTab->assertSee('tab-expense-cat-fuel', false);
    $expensesTab->assertSee('Fuel');
    $expensesTab->assertSee('Rs. 1,234.00');
});

describe('the Expenses tab\'s category sub-tabs', function () {
    it('only offers an "All" tab plus one per category actually logged this period, in category order', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'parking', 'amount' => 100]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 200]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=expenses');

        $response->assertOk();
        // CATEGORIES order is fuel, repair, emergency, highway, food, room,
        // parking, others — so Fuel's tab must come before Parking's, even
        // though Parking was created first.
        $response->assertSeeInOrder(['All', 'Fuel', 'Parking Tickets']);
        $response->assertDontSee('Vehicle Repair');
        $response->assertDontSee('Driver Foods');
    });

    it('splits each category\'s rows and total into its own tab pane, not mixed with the others', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $hire = driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-15 10:00:00']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 300]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'parking', 'amount' => 150]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=expenses');

        $response->assertSee('pane-expense-cat-fuel', false);
        $response->assertSee('pane-expense-cat-parking', false);
        // The Fuel pane's own badge count — 2 of the 3 total expenses.
        $response->assertSeeInOrder(['tab-expense-cat-fuel', 'Fuel', '2'], false);
        $response->assertSeeInOrder(['tab-expense-cat-parking', 'Parking Tickets', '1'], false);
    });

    it('shows a friendly empty state for a category with nothing logged this period — but that tab never appears on its own', function () {
        driverShowAdmin();
        $driver = driverShowDriver();

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=expenses');

        $response->assertSee('No expenses for September 2026.');
        $response->assertDontSee('Fuel');
    });
});

describe('Make Payroll (Salary tab)', function () {
    it('shows the button to someone with payroll.manage, and hides it from someone without', function () {
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 500]);

        driverShowAdmin(['drivers.view']);
        $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary')->assertDontSee('Make Payroll');

        driverShowAdmin(['drivers.view', 'payroll.manage']);
        $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary')->assertSee('Make Payroll');
    });

    it('needs payroll.manage to finalize one', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view']);

        $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9])->assertForbidden();
        expect(DriverPayroll::count())->toBe(0);
    });

    it('finalizes a payroll and, given redirect_to=show, returns to the Salary tab', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 500]);

        $response = $this->post("/admin/drivers/{$driver->id}/payroll", [
            'year' => 2026, 'month' => 9, 'redirect_to' => 'show',
        ]);

        $response->assertRedirect(route('admin.drivers.show', ['driver' => $driver->id, 'tab' => 'salary', 'year' => 2026, 'month' => 9]));
        $payroll = DriverPayroll::where('driver_id', $driver->id)->first();
        expect($payroll)->not->toBeNull()
            ->and($payroll->status)->toBe('finalized');
    });

    it('without redirect_to, still falls back to the drivers index (unchanged default)', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 500]);

        $response = $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9]);

        $response->assertRedirect(route('admin.drivers.index', ['year' => 2026, 'month' => 9]));
    });

    it('marking a finalized payroll as paid redirects back to the Salary tab', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 500]);
        $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9]);
        $payroll = DriverPayroll::where('driver_id', $driver->id)->first();

        $response = $this->post("/admin/drivers/{$driver->id}/payroll/{$payroll->id}/mark-paid", [
            'year' => 2026, 'month' => 9, 'redirect_to' => 'show',
        ]);

        $response->assertRedirect(route('admin.drivers.show', ['driver' => $driver->id, 'tab' => 'salary', 'year' => 2026, 'month' => 9]));
        expect($payroll->fresh()->status)->toBe('paid');
    });

    it('reverting a finalized payroll redirects back to the Salary tab', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 500]);
        $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9]);
        $payroll = DriverPayroll::where('driver_id', $driver->id)->first();

        $response = $this->delete("/admin/drivers/{$driver->id}/payroll/{$payroll->id}/revert", [
            'year' => 2026, 'month' => 9, 'redirect_to' => 'show',
        ]);

        $response->assertRedirect(route('admin.drivers.show', ['driver' => $driver->id, 'tab' => 'salary', 'year' => 2026, 'month' => 9]));
        expect(DriverPayroll::find($payroll->id))->toBeNull();
    });
});

describe('Deposit tab', function () {
    it('shows the deposit breakdown and balance for the period', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire([
            'driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00',
            'hire_full_value' => 1000, 'our_hire_value' => 100,
        ]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit');

        $response->assertOk()->assertViewHas('tab', 'deposit');
        $response->assertSee('Deposit Amount');
        $response->assertSee('Balance');
        $response->assertSee('Net Payable Salary');
    });

    it('says so when there is no deposit activity for the period', function () {
        driverShowAdmin();
        $driver = driverShowDriver();

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit');

        $response->assertOk();
        $response->assertSee('No deposit activity for September 2026.');
    });

    it('lists each of this period\'s individual deposit transfers, not another period\'s or another driver\'s', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        $someoneElse = driverShowDriver('ZZZ Kamal');
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 1500, 'slip_path' => 'deposit-slips/zzz-1.jpg']);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 500, 'slip_path' => 'deposit-slips/zzz-2.jpg']);
        DriverDepositTransfer::create(['driver_id' => $driver->id, 'year' => 2026, 'month' => 8, 'amount' => 9999, 'slip_path' => 'deposit-slips/zzz-3.jpg']);
        DriverDepositTransfer::create(['driver_id' => $someoneElse->id, 'year' => 2026, 'month' => 9, 'amount' => 7777, 'slip_path' => 'deposit-slips/zzz-4.jpg']);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit');

        $response->assertViewHas('depositTransfers', fn ($transfers) => $transfers->count() === 2);
        $response->assertSee('Deposit History (2)');
        $response->assertSee('Rs. 1,500.00');
        $response->assertSee('Rs. 500.00');
        $response->assertDontSee('Rs. 9,999.00');
        $response->assertDontSee('Rs. 7,777.00');
    });

    it('hides the Deposit History list when there are no transfers for the period', function () {
        driverShowAdmin();
        $driver = driverShowDriver();

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit');

        $response->assertDontSee('Deposit History');
    });

    it('shows a balance badge on the Deposit nav tab regardless of which tab is active', function () {
        driverShowAdmin();
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 100]);

        // Default tab is Earnings, but the nav itself (and so the balance
        // badge on the Deposit link) renders on every tab, not just Deposit's own.
        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9');
        $response->assertViewHas('tab', 'earnings');
        $response->assertSeeInOrder(['tab-deposit', 'Rs. 1,000.00'], false);
    });
});

describe('Change as Arrears Loan (Deposit tab)', function () {
    it('shows the button only when there is a deficit, and only to payroll.manage', function () {
        $driver = driverShowDriver();
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        // Collected Rs. 1000 cash (owed to the company) on a hire that only
        // earns the driver a small salary — a deficit, since 20% of our hire
        // value (500) is far less than the cash they're holding.
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 100]);

        driverShowAdmin(['drivers.view']);
        $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit')->assertDontSee('Change as Arrears Loan');

        driverShowAdmin(['drivers.view', 'payroll.manage']);
        $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit')->assertSee('Change as Arrears Loan');
    });

    it('hides the button when there is no deficit', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        // All credit (nothing owed in cash) — no deficit to convert.
        driverShowHire([
            'driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00',
            'hire_full_value' => 1000, 'our_hire_value' => 500, 'payment_type' => 'credit',
        ]);

        $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=deposit')->assertDontSee('Change as Arrears Loan');
    });

    it('needs payroll.manage to convert a deficit', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view']);

        $this->post("/admin/drivers/{$driver->id}/arrears-loan", [
            'year' => 2026, 'month' => 9, 'deduction_type' => 'full',
        ])->assertForbidden();
        expect(DriverArrearsLoan::count())->toBe(0);
    });

    it('converts the deficit into an arrears loan and redirects back to the Deposit tab', function () {
        $driver = driverShowDriver();
        driverShowAdmin(['drivers.view', 'payroll.manage']);
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        driverShowHire(['driver_id' => $driver->id, 'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 1000, 'our_hire_value' => 100]);

        $response = $this->post("/admin/drivers/{$driver->id}/arrears-loan", [
            'year' => 2026, 'month' => 9, 'deduction_type' => 'full', 'redirect_to' => 'show',
        ]);

        $response->assertRedirect(route('admin.drivers.show', ['driver' => $driver->id, 'tab' => 'deposit', 'year' => 2026, 'month' => 9]));
        $loan = DriverArrearsLoan::where('driver_id', $driver->id)->first();
        expect($loan)->not->toBeNull()
            ->and($loan->deduction_type)->toBe('full');
    });
});
