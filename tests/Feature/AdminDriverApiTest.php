<?php

use App\Models\Driver;
use App\Models\DriverArrearsLoan;
use App\Models\DriverArrearsLoanDeduction;
use App\Models\DriverDepositTransfer;
use App\Models\DriverPayroll;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\HirePayment;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const ALL_DRIVER_PERMISSIONS = ['drivers.view', 'drivers.create', 'drivers.update', 'drivers.delete', 'hires.view'];

function signedInForDrivers(array $permissions = ALL_DRIVER_PERMISSIONS): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    Role::findOrCreate('Driver', 'web');

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    Sanctum::actingAs($user);

    return $user;
}

function testDriver(string $name = 'ZZZ Test Driver', array $attributes = []): Driver
{
    return Driver::create($attributes + [
        'name' => $name,
        'license' => 'ZZZ-LIC-001',
        'contact_number' => '0770000001',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
        'password' => 'irrelevant-hashed-value',
    ]);
}

describe('access', function () {
    it('needs a signed-in user', function () {
        $this->getJson('/api/admin/drivers')->assertUnauthorized();
        $this->postJson('/api/admin/drivers', [])->assertUnauthorized();
    });

    it('needs drivers.view to list or show', function () {
        $driver = testDriver();
        signedInForDrivers(['hires.view']);

        $this->getJson('/api/admin/drivers')->assertForbidden();
        $this->getJson("/api/admin/drivers/{$driver->id}")->assertForbidden();
    });

    it('needs drivers.create to add one', function () {
        signedInForDrivers(['drivers.view', 'hires.view']);

        $this->postJson('/api/admin/drivers', [
            'name' => 'ZZZ New Driver', 'license' => 'ZZZ-1', 'contact_number' => '0771111111',
            'email' => 'zzz.new@example.test', 'password' => 'password123',
        ])->assertForbidden();
        expect(Driver::count())->toBe(0);
    });

    it('needs drivers.update to edit one', function () {
        $driver = testDriver();
        signedInForDrivers(['drivers.view', 'hires.view']);

        $this->putJson("/api/admin/drivers/{$driver->id}", [
            'name' => 'ZZZ Changed', 'license' => $driver->license, 'contact_number' => $driver->contact_number, 'email' => $driver->email,
        ])->assertForbidden();
        expect($driver->fresh()->name)->toBe('ZZZ Test Driver');
    });

    it('needs drivers.delete to remove one', function () {
        $driver = testDriver();
        signedInForDrivers(['drivers.view', 'hires.view']);

        $this->deleteJson("/api/admin/drivers/{$driver->id}")->assertForbidden();
        expect(Driver::find($driver->id))->not->toBeNull();
    });

    it('tells the app what the user may do', function () {
        signedInForDrivers(['hires.view', 'drivers.view', 'drivers.create']);

        $this->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('can_view_drivers', true)
            ->assertJsonPath('can_create_drivers', true)
            ->assertJsonPath('can_update_drivers', false)
            ->assertJsonPath('can_delete_drivers', false);
    });
});

describe('the roster', function () {
    it('lists drivers A to Z without their password', function () {
        signedInForDrivers();
        testDriver('ZZZ Test Zebra');
        testDriver('ZZZ Test Apple');

        $response = $this->getJson('/api/admin/drivers')->assertOk();

        expect(collect($response->json('data'))->pluck('name')->all())->toBe(['ZZZ Test Apple', 'ZZZ Test Zebra']);
        $response->assertJsonMissingPath('data.0.password');
    });

    it('searches by name, email or contact number', function () {
        signedInForDrivers();
        testDriver('ZZZ Test Kasun', ['contact_number' => '0771234567']);
        testDriver('ZZZ Test Nimal', ['contact_number' => '0779876543']);

        $byName = $this->getJson('/api/admin/drivers?search=Kasun')->json('data');
        $byPhone = $this->getJson('/api/admin/drivers?search=9876543')->json('data');

        expect(collect($byName)->pluck('name')->all())->toBe(['ZZZ Test Kasun'])
            ->and(collect($byPhone)->pluck('name')->all())->toBe(['ZZZ Test Nimal']);
    });

    it('pages the list', function () {
        signedInForDrivers();
        foreach (range(1, 23) as $number) {
            testDriver(sprintf('ZZZ Test Driver %02d', $number), ['email' => "zzz.driver{$number}@example.test"]);
        }

        $first = $this->getJson('/api/admin/drivers')->assertOk();
        $second = $this->getJson('/api/admin/drivers?page=2')->assertOk();

        expect($first->json('data'))->toHaveCount(20)
            ->and($first->json('meta.last_page'))->toBe(2)
            ->and($second->json('data'))->toHaveCount(3);
    });
});

describe('adding a driver', function () {
    it('creates the driver and a linked user with the Driver role', function () {
        signedInForDrivers();

        $response = $this->postJson('/api/admin/drivers', [
            'name' => 'ZZZ New Driver', 'license' => 'ZZZ-LIC-9', 'contact_number' => '0771111111',
            'additional_phone_number' => '0772222222', 'email' => 'zzz.newdriver@example.test', 'password' => 'password123',
        ])->assertCreated();

        $response->assertJsonPath('data.name', 'ZZZ New Driver')
            ->assertJsonPath('data.license', 'ZZZ-LIC-9')
            ->assertJsonPath('data.additional_phone_number', '0772222222')
            ->assertJsonMissingPath('data.password');

        $driver = Driver::where('email', 'zzz.newdriver@example.test')->first();
        expect($driver)->not->toBeNull()
            ->and($driver->user)->not->toBeNull()
            ->and($driver->user->hasRole('Driver'))->toBeTrue()
            ->and(Hash::check('password123', $driver->user->password))->toBeTrue();
    });

    it('rejects a duplicate email', function () {
        signedInForDrivers();
        testDriver('ZZZ Existing', ['email' => 'zzz.taken@example.test']);

        $this->postJson('/api/admin/drivers', [
            'name' => 'ZZZ New', 'license' => 'ZZZ-1', 'contact_number' => '0771111111',
            'email' => 'zzz.taken@example.test', 'password' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    });

    it('rejects bad input with the reason', function (array $payload, string $field) {
        signedInForDrivers();

        $this->postJson('/api/admin/drivers', $payload + [
            'name' => 'ZZZ New', 'license' => 'ZZZ-1', 'contact_number' => '0771111111',
            'email' => 'zzz.valid@example.test', 'password' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
        expect(Driver::count())->toBe(0);
    })->with([
        'no name' => [['name' => ''], 'name'],
        'no license' => [['license' => ''], 'license'],
        'no contact number' => [['contact_number' => ''], 'contact_number'],
        'bad email' => [['email' => 'not-an-email'], 'email'],
        'short password' => [['password' => 'short'], 'password'],
    ]);
});

describe('editing a driver', function () {
    it('saves changes without requiring a new password', function () {
        signedInForDrivers();
        $driver = testDriver('ZZZ Old Name');
        $originalHash = $driver->password;

        $this->putJson("/api/admin/drivers/{$driver->id}", [
            'name' => 'ZZZ New Name', 'license' => $driver->license, 'contact_number' => '0779999999', 'email' => $driver->email,
        ])->assertOk()->assertJsonPath('data.name', 'ZZZ New Name');

        $fresh = $driver->fresh();
        expect($fresh->name)->toBe('ZZZ New Name')
            ->and($fresh->contact_number)->toBe('0779999999')
            ->and($fresh->password)->toBe($originalHash)
            ->and($fresh->user->name)->toBe('ZZZ New Name');
    });

    it('updates the password when one is given', function () {
        signedInForDrivers();
        $driver = testDriver();

        $this->putJson("/api/admin/drivers/{$driver->id}", [
            'name' => $driver->name, 'license' => $driver->license, 'contact_number' => $driver->contact_number,
            'email' => $driver->email, 'password' => 'newpassword123',
        ])->assertOk();

        expect(Hash::check('newpassword123', $driver->fresh()->user->password))->toBeTrue();
    });

    it('is 404 for a driver that does not exist', function () {
        signedInForDrivers();

        $this->putJson('/api/admin/drivers/999', [
            'name' => 'ZZZ', 'license' => 'ZZZ', 'contact_number' => '0770000000', 'email' => 'zzz@example.test',
        ])->assertNotFound();
    });
});

describe('the summary (Overview tab)', function () {
    it('needs drivers.view', function () {
        $driver = testDriver();
        signedInForDrivers(['hires.view']);

        $this->getJson("/api/admin/drivers/{$driver->id}/summary")->assertForbidden();
    });

    it('totals this driver\'s hires for the given month, not another driver\'s', function () {
        signedInForDrivers();
        $driver = testDriver('ZZZ Nimal');
        $someoneElse = testDriver('ZZZ Kamal', ['email' => 'zzz.kamal@example.test']);

        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 3000, 'our_hire_value' => 2000,
            'payment_type' => 'cash', 'start_time' => '2026-09-15 10:00:00', 'driver_id' => $driver->id,
        ]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 9999, 'our_hire_value' => 9999,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $someoneElse->id,
        ]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 7777, 'our_hire_value' => 7777,
            'payment_type' => 'cash', 'start_time' => '2026-08-10 10:00:00', 'driver_id' => $driver->id,
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();

        $response->assertJsonPath('year', 2026)
            ->assertJsonPath('month', 9)
            ->assertJsonPath('period_label', 'September 2026')
            ->assertJsonPath('summary.hire_count', 2)
            ->assertJsonPath('summary.hire_full_value_total', 8000)
            ->assertJsonPath('summary.our_hire_value_total', 5500)
            ->assertJsonPath('summary.commission_total', 2500);
    });

    it('totals this driver\'s credit hires for the given month, not another driver\'s or another month\'s', function () {
        signedInForDrivers();
        $driver = testDriver('ZZZ Nimal');
        $someoneElse = testDriver('ZZZ Kamal', ['email' => 'zzz.kamal@example.test']);

        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 4000, 'our_hire_value' => 3000,
            'payment_type' => 'credit', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 9999, 'our_hire_value' => 9999,
            'payment_type' => 'cash', 'start_time' => '2026-09-12 10:00:00', 'driver_id' => $driver->id,
        ]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 6666, 'our_hire_value' => 6666,
            'payment_type' => 'credit', 'start_time' => '2026-08-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 7777, 'our_hire_value' => 7777,
            'payment_type' => 'credit', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $someoneElse->id,
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();

        $response->assertJsonPath('summary.credit_hire_value_total', 4000);
    });

    it('splits this driver\'s credit hire total into paid vs. pending for the given month', function () {
        signedInForDrivers();
        $driver = testDriver('ZZZ Nimal');

        $paid = Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 3000, 'our_hire_value' => 2000,
            'payment_type' => 'credit', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        HirePayment::create(['hire_id' => $paid->id, 'amount' => 3000, 'paid_at' => '2026-09-16']);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 800,
            'payment_type' => 'credit', 'start_time' => '2026-09-12 10:00:00', 'driver_id' => $driver->id,
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();

        $response->assertJsonPath('summary.credit_hire_paid_total', 3000);
        $response->assertJsonPath('summary.credit_hire_pending_total', 1000);
    });

    it('defaults to the current month when none is given', function () {
        signedInForDrivers();
        $driver = testDriver();

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/summary")->assertOk();

        $response->assertJsonPath('year', (int) now()->format('Y'))
            ->assertJsonPath('month', (int) now()->format('n'));
    });

    it('uses a finalized payroll\'s amount over the calculated one, when there is one', function () {
        signedInForDrivers();
        $driver = testDriver();
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        DriverPayroll::create([
            'driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'hire_count' => 1,
            'our_hire_value_total' => 3500, 'expenses_total' => 0, 'salary' => 700,
            'advance_deduction_total' => 0, 'carryover_deduction_total' => 0, 'arrears_deduction_total' => 0,
            'deposit_balance' => 0, 'arrears_loan_offset' => 0, 'net_before_adjustment' => 700,
            'manual_adjustment' => 50, 'final_amount' => 750, 'status' => 'paid',
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();

        $response->assertJsonPath('summary.salary_payable', 750)
            ->assertJsonPath('payroll_status', 'paid');
    });

    it('is 404 for a driver that does not exist', function () {
        signedInForDrivers();

        $this->getJson('/api/admin/drivers/999/summary')->assertNotFound();
    });

    it('counts every expense category, not just the ones deducted from salary', function () {
        signedInForDrivers();
        $driver = testDriver();
        $hire = Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        // Deducted from salary (DriverSalaryCalculator::DEDUCTIBLE_CATEGORIES).
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 300]);
        // Deposit-only — never deducted from salary, but still a real expense
        // the web panel's "Total Expenses" card counts.
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'others', 'amount' => 150]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();

        // 300 fuel + 150 others = 450, matching the web panel's driver page,
        // not just the 300 that DriverSalaryCalculator deducts from salary.
        $response->assertJsonPath('summary.expenses_total', 450);
    });
});

describe('the expenses (Expenses tab)', function () {
    it('needs drivers.view', function () {
        $driver = testDriver();
        signedInForDrivers(['hires.view']);

        $this->getJson("/api/admin/drivers/{$driver->id}/expenses")->assertForbidden();
    });

    it('lists only this driver\'s expenses for the given month, not another driver\'s or another month\'s', function () {
        signedInForDrivers();
        $driver = testDriver('ZZZ Nimal');
        $someoneElse = testDriver('ZZZ Kamal', ['email' => 'zzz.kamal@example.test']);

        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 1500]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'parking', 'amount' => 250]);
        HireExpense::create(['driver_id' => $someoneElse->id, 'category' => 'fuel', 'amount' => 9999]);

        $this->travelTo(Carbon::parse('2026-08-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'repair', 'amount' => 7777]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/expenses?year=2026&month=9")->assertOk();

        expect(collect($response->json('data'))->pluck('category')->sort()->values()->all())
            ->toBe(['fuel', 'parking'])
            ->and($response->json('summary.count'))->toBe(2)
            ->and($response->json('summary.total'))->toBe(1750);
    });

    it('includes the category label, amount, receipt and which hire it was logged against', function () {
        signedInForDrivers();
        $driver = testDriver();
        $hire = Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 5000, 'our_hire_value' => 3500,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 1200]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/expenses?year=2026&month=9")->assertOk();

        $response->assertJsonPath('data.0.category', 'fuel')
            ->assertJsonPath('data.0.category_label', 'Fuel')
            ->assertJsonPath('data.0.amount', 1200)
            ->assertJsonPath('data.0.hire_id', $hire->id)
            ->assertJsonPath('data.0.hire_tour_type_label', Hire::TOUR_TYPES['drop_pickup'])
            ->assertJsonPath('data.0.receipt_url', null);
    });

    it('defaults to the current month when none is given', function () {
        signedInForDrivers();
        $driver = testDriver();

        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);

        $this->getJson("/api/admin/drivers/{$driver->id}/expenses")
            ->assertOk()
            ->assertJsonPath('summary.count', 1);
    });

    it('pages the list', function () {
        signedInForDrivers();
        $driver = testDriver();

        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        foreach (range(1, 23) as $number) {
            HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => $number]);
        }

        $first = $this->getJson("/api/admin/drivers/{$driver->id}/expenses?year=2026&month=9")->assertOk();
        $second = $this->getJson("/api/admin/drivers/{$driver->id}/expenses?year=2026&month=9&page=2")->assertOk();

        expect($first->json('data'))->toHaveCount(20)
            ->and($first->json('meta.last_page'))->toBe(2)
            ->and($first->json('summary.count'))->toBe(23)
            ->and($second->json('data'))->toHaveCount(3);
    });

    it('is 404 for a driver that does not exist', function () {
        signedInForDrivers();

        $this->getJson('/api/admin/drivers/999/expenses')->assertNotFound();
    });
});

describe('the deposit (Deposit tab)', function () {
    it('needs drivers.view', function () {
        $driver = testDriver();
        signedInForDrivers(['hires.view']);

        $this->getJson("/api/admin/drivers/{$driver->id}/deposit")->assertForbidden();
    });

    it('breaks down the deposit owed for the given month', function () {
        signedInForDrivers();
        $driver = testDriver();
        // Rs. 1000 collected in cash (owed to the company), driver keeps 20% of the 100 our-hire-value as salary.
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 100,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonPath('year', 2026)
            ->assertJsonPath('month', 9)
            ->assertJsonPath('period_label', 'September 2026')
            ->assertJsonPath('deposit.hire_full_value_total', 1000)
            ->assertJsonPath('deposit.cash_total', 1000)
            ->assertJsonPath('deposit.credit_total', 0)
            ->assertJsonPath('deposit.deposit_amount', 1000)
            ->assertJsonPath('deposit.transferred_total', 0)
            ->assertJsonPath('deposit.balance', 1000)
            ->assertJsonPath('arrears_loans', []);
    });

    it('deducts an expense logged without a hire (the Options page) from the deposit, same as one tied to a hire', function () {
        signedInForDrivers();
        $driver = testDriver();
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 100,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        // No hire_id at all — exactly what the driver app's Options page
        // sends when logging an expense that isn't tied to any specific hire.
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 300]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        // 1,000 hire value − 300 fuel = 700.
        $response->assertJsonPath('deposit.deposit_amount', 700)
            ->assertJsonPath('deposit.balance', 700);
    });

    it('deducts "Others" hire expenses and vehicle maintenance costs from the deposit, but never from salary', function () {
        signedInForDrivers();
        $driver = testDriver();
        $vehicle = Vehicle::create(['model' => 'ZZZ Van', 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 100,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'others', 'amount' => 150]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 300,
            'recorded_at' => now()->toDateString(), 'bill_path' => 'zzz-1.jpg',
        ]);
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'revenue_license', 'cost' => 50,
            'recorded_at' => now()->toDateString(), 'bill_path' => 'zzz-2.jpg',
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        // 1,000 hire value − 500 (150 others + 300 repair + 50 revenue license).
        $response->assertJsonPath('deposit.deposit_amount', 500)
            ->assertJsonPath('deposit.balance', 500);

        $salary = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();
        // Salary stays on the un-deducted 100 our-hire-value — 20% of it, Rs. 20.
        $salary->assertJsonPath('summary.salary_payable', 20);
    });

    it('deducts "Repair" and "Emergency" hire expenses from the deposit too, but never from salary', function () {
        signedInForDrivers();
        $driver = testDriver();
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 100,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'repair', 'amount' => 120]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'emergency', 'amount' => 80]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        // 1,000 hire value − 200 (120 repair + 80 emergency).
        $response->assertJsonPath('deposit.deposit_amount', 800)
            ->assertJsonPath('deposit.balance', 800);

        $salary = $this->getJson("/api/admin/drivers/{$driver->id}/summary?year=2026&month=9")->assertOk();
        // Salary stays on the un-deducted 100 our-hire-value — 20% of it, Rs. 20.
        $salary->assertJsonPath('summary.salary_payable', 20);
    });

    it('leaves another driver\'s or another month\'s maintenance costs out of this deposit', function () {
        signedInForDrivers();
        $driver = testDriver('ZZZ Nimal');
        $someoneElse = testDriver('ZZZ Kamal', ['email' => 'zzz.kamal@example.test']);
        $vehicle = Vehicle::create(['model' => 'ZZZ Van', 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 100,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);

        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $someoneElse->id, 'type' => 'repair', 'cost' => 999,
            'recorded_at' => '2026-09-16', 'bill_path' => 'zzz-3.jpg',
        ]);
        $this->travelTo(Carbon::parse('2026-08-16 12:00:00'));
        VehicleMaintenanceRecord::create([
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 999,
            'recorded_at' => '2026-08-16', 'bill_path' => 'zzz-4.jpg',
        ]);
        $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonPath('deposit.deposit_amount', 1000);
    });

    it('reduces the balance by what has already been transferred', function () {
        signedInForDrivers();
        $driver = testDriver();
        Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 100,
            'payment_type' => 'cash', 'start_time' => '2026-09-10 10:00:00', 'driver_id' => $driver->id,
        ]);
        DriverDepositTransfer::create([
            'driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 400, 'slip_path' => 'deposit-slips/zzz.jpg',
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonPath('deposit.transferred_total', 400)
            ->assertJsonPath('deposit.balance', 600);
    });

    it('lists the individual deposit transfers behind the total, most recent first', function () {
        signedInForDrivers();
        $driver = testDriver();
        $older = DriverDepositTransfer::create([
            'driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 150, 'slip_path' => 'deposit-slips/zzz-older.jpg',
        ]);
        $older->forceFill(['created_at' => '2026-09-05 09:00:00'])->save();
        $newer = DriverDepositTransfer::create([
            'driver_id' => $driver->id, 'year' => 2026, 'month' => 9, 'amount' => 250, 'slip_path' => 'deposit-slips/zzz-newer.jpg',
        ]);
        $newer->forceFill(['created_at' => '2026-09-20 09:00:00'])->save();

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonCount(2, 'deposit_transfers')
            ->assertJsonPath('deposit_transfers.0.id', $newer->id)
            ->assertJsonPath('deposit_transfers.0.amount', 250)
            ->assertJsonPath('deposit_transfers.1.id', $older->id)
            ->assertJsonPath('deposit_transfers.1.amount', 150);
        expect($response->json('deposit_transfers.0.slip_url'))->not->toBeNull();
    });

    it('shows an empty deposit transfer history for a month with none', function () {
        signedInForDrivers();
        $driver = testDriver();

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonPath('deposit_transfers', []);
    });

    it('leaves another month\'s deposit transfers out of this one\'s history', function () {
        signedInForDrivers();
        $driver = testDriver();
        DriverDepositTransfer::create([
            'driver_id' => $driver->id, 'year' => 2026, 'month' => 8, 'amount' => 999, 'slip_path' => 'deposit-slips/zzz-aug.jpg',
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonPath('deposit_transfers', []);
    });

    it('lists this period\'s arrears loans with their monthly deduction schedule', function () {
        signedInForDrivers();
        $driver = testDriver();
        $loan = DriverArrearsLoan::create([
            'driver_id' => $driver->id, 'source_year' => 2026, 'source_month' => 9,
            'amount' => 300, 'deduction_type' => 'installments',
        ]);
        DriverArrearsLoanDeduction::create([
            'arrears_loan_id' => $loan->id, 'driver_id' => $driver->id, 'year' => 2026, 'month' => 10, 'amount' => 150,
        ]);
        DriverArrearsLoanDeduction::create([
            'arrears_loan_id' => $loan->id, 'driver_id' => $driver->id, 'year' => 2026, 'month' => 11, 'amount' => 150,
        ]);

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit?year=2026&month=9")->assertOk();

        $response->assertJsonPath('arrears_loans.0.amount', 300)
            ->assertJsonPath('arrears_loans.0.deduction_type', 'installments')
            ->assertJsonCount(2, 'arrears_loans.0.deductions')
            ->assertJsonPath('arrears_loans.0.deductions.0.month', 10)
            ->assertJsonPath('arrears_loans.0.deductions.0.amount', 150);
    });

    it('defaults to the current month when none is given', function () {
        signedInForDrivers();
        $driver = testDriver();

        $response = $this->getJson("/api/admin/drivers/{$driver->id}/deposit")->assertOk();

        $response->assertJsonPath('year', (int) now()->format('Y'))
            ->assertJsonPath('month', (int) now()->format('n'));
    });

    it('is 404 for a driver that does not exist', function () {
        signedInForDrivers();

        $this->getJson('/api/admin/drivers/999/deposit')->assertNotFound();
    });
});

describe('deleting a driver', function () {
    it('removes the driver and their linked user', function () {
        signedInForDrivers();
        $driver = testDriver();
        $userId = $driver->user_id;

        $this->deleteJson("/api/admin/drivers/{$driver->id}")->assertOk();

        expect(Driver::find($driver->id))->toBeNull()
            ->and(User::find($userId))->toBeNull();
    });

    it('is 404 for a driver that does not exist', function () {
        signedInForDrivers();

        $this->deleteJson('/api/admin/drivers/999')->assertNotFound();
    });
});
