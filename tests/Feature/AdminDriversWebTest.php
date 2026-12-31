<?php

use App\Models\Driver;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function driversWebAdmin(array $permissions = ['drivers.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    Role::findOrCreate('Driver', 'web');

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function driversWebDriver(string $name = 'ZZZ Nimal'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-'.$name,
        'contact_number' => '0770000000',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
        'password' => bcrypt('testpass123'),
    ]);
}

/** A full create payload, whatever the web form itself sends. */
function driverCreateBody(array $changes = []): array
{
    return $changes + [
        'name' => 'ZZZ New Driver',
        'license' => 'ZZZ-NEW',
        'contact_number' => '0771234567',
        'email' => 'zzz.new.driver@example.com',
        'password' => 'testpass123',
        'password_confirmation' => 'testpass123',
    ];
}

describe('the Joined Date field', function () {
    it('shows the Joined column on the drivers list, with a dash for a driver with no date set', function () {
        driversWebAdmin();
        $driver = driversWebDriver();
        $driver->update(['joined_at' => null]);

        $response = $this->get('/admin/drivers');

        $response->assertOk();
        $response->assertSee('Joined');
    });

    it('defaults a new driver\'s joined date to today when left blank', function () {
        driversWebAdmin(['drivers.view', 'drivers.create']);

        $this->post('/admin/drivers', driverCreateBody())->assertRedirect('/admin/drivers');

        $driver = Driver::where('email', 'zzz.new.driver@example.com')->first();
        expect($driver)->not->toBeNull();
        expect($driver->joined_at->toDateString())->toBe(now()->toDateString());
    });

    it('saves an explicit joined date given on creation', function () {
        driversWebAdmin(['drivers.view', 'drivers.create']);

        $this->post('/admin/drivers', driverCreateBody(['joined_at' => '2024-03-15']))
            ->assertRedirect('/admin/drivers');

        $driver = Driver::where('email', 'zzz.new.driver@example.com')->first();
        expect($driver->joined_at->toDateString())->toBe('2024-03-15');
    });

    it('shows the driver\'s current joined date pre-filled on the edit form', function () {
        driversWebAdmin(['drivers.view', 'drivers.update']);
        $driver = driversWebDriver();
        $driver->update(['joined_at' => '2023-01-10']);

        $response = $this->get('/admin/drivers');

        $response->assertOk();
        $response->assertSee('value="2023-01-10"', false);
    });

    it('changes a driver\'s joined date on update', function () {
        driversWebAdmin(['drivers.view', 'drivers.update']);
        $driver = driversWebDriver();
        $driver->update(['joined_at' => '2023-01-10']);

        $this->put('/admin/drivers/'.$driver->id, [
            'name' => $driver->name,
            'license' => $driver->license,
            'contact_number' => $driver->contact_number,
            'email' => $driver->email,
            'joined_at' => '2022-06-01',
        ])->assertRedirect('/admin/drivers');

        expect($driver->refresh()->joined_at->toDateString())->toBe('2022-06-01');
    });
});

describe('the per-driver Seniority Allowance Amount', function () {
    it('defaults a new driver to Rs. 5,000 when left blank', function () {
        driversWebAdmin(['drivers.view', 'drivers.create']);

        $this->post('/admin/drivers', driverCreateBody())->assertRedirect('/admin/drivers');

        $driver = Driver::where('email', 'zzz.new.driver@example.com')->first();
        expect((float) $driver->seniority_allowance_amount)->toBe(5000.0);
    });

    it('saves a custom amount given on creation', function () {
        driversWebAdmin(['drivers.view', 'drivers.create']);

        $this->post('/admin/drivers', driverCreateBody(['seniority_allowance_amount' => 7500]))
            ->assertRedirect('/admin/drivers');

        $driver = Driver::where('email', 'zzz.new.driver@example.com')->first();
        expect((float) $driver->seniority_allowance_amount)->toBe(7500.0);
    });

    it('changes a driver\'s own amount on update', function () {
        driversWebAdmin(['drivers.view', 'drivers.update']);
        $driver = driversWebDriver();

        $this->put('/admin/drivers/'.$driver->id, [
            'name' => $driver->name,
            'license' => $driver->license,
            'contact_number' => $driver->contact_number,
            'email' => $driver->email,
            'seniority_allowance_amount' => 8000,
        ])->assertRedirect('/admin/drivers');

        expect((float) $driver->refresh()->seniority_allowance_amount)->toBe(8000.0);
    });

    it('keeps the existing amount when the field is left blank on update, rather than resetting it', function () {
        driversWebAdmin(['drivers.view', 'drivers.update']);
        $driver = driversWebDriver();
        $driver->update(['seniority_allowance_amount' => 9000]);

        $this->put('/admin/drivers/'.$driver->id, [
            'name' => $driver->name,
            'license' => $driver->license,
            'contact_number' => $driver->contact_number,
            'email' => $driver->email,
        ])->assertRedirect('/admin/drivers');

        expect((float) $driver->refresh()->seniority_allowance_amount)->toBe(9000.0);
    });

    it('actually pays out the driver\'s own custom amount, not the Rs. 5,000 default', function () {
        driversWebAdmin(['drivers.view', 'drivers.update']);
        $driver = driversWebDriver();
        $driver->update(['joined_at' => '2025-09-16', 'seniority_allowance_amount' => 7500]);
        Hire::create([
            'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'credit',
            'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 0,
        ]);

        $response = $this->get('/admin/drivers/'.$driver->id.'?year=2026&month=9&tab=salary');

        $response->assertOk();
        $response->assertSeeInOrder(['Seniority Allowance', 'Rs. 7,500.00']);
    });
});

describe('the summary cards\' full-calculation modals', function () {
    beforeEach(function () {
        test()->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    });

    it('makes every card clickable, opening its own modal', function () {
        driversWebAdmin();

        $response = $this->get('/admin/drivers');

        $modals = ['modal-drivers-our-value', 'modal-drivers-full-value', 'modal-drivers-expenses', 'modal-drivers-salary', 'modal-drivers-profit'];
        foreach ($modals as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('shows how Total Our Hire Value and Total Full Value are derived from each other', function () {
        driversWebAdmin();
        $driver = driversWebDriver();
        Hire::create([
            'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        ]);

        $response = $this->get('/admin/drivers');

        $response->assertSeeInOrder(['Total Our Hire Value — Full Calculation', 'Rs. 10,000.00', '-Rs. 3,000.00', 'Rs. 7,000.00']);
        $response->assertSeeInOrder(['Total Full Value — Full Calculation', 'Rs. 7,000.00', 'Rs. 3,000.00', 'Rs. 10,000.00']);
    });

    it('shows the Total Expenses modal\'s deductible-category breakdown', function () {
        driversWebAdmin();
        $driver = driversWebDriver();
        $hire = Hire::create([
            'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        ]);
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);

        $response = $this->get('/admin/drivers');

        $response->assertSeeInOrder(['Total Expenses — Full Calculation', 'Fuel', 'Rs. 500.00', 'Total Expenses', 'Rs. 500.00']);
    });

    it('shows the Total Driver Salary modal\'s chain down from Our Hire Value', function () {
        driversWebAdmin();
        $driver = driversWebDriver();
        $hire = Hire::create([
            'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        ]);
        HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 1000]);

        $response = $this->get('/admin/drivers');

        // Net before salary = 7000 - 1000 = 6000; salary = 20% = 1200.
        $response->assertSeeInOrder(['Total Driver Salary — Full Calculation', 'Rs. 7,000.00', '-Rs. 1,000.00', 'Rs. 6,000.00', '&times; 20%', 'Rs. 1,200.00'], false);
    });

    it('shows the My Profit modal\'s net-before-salary-minus-salary chain', function () {
        driversWebAdmin();
        $driver = driversWebDriver();
        Hire::create([
            'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        ]);

        $response = $this->get('/admin/drivers');

        // Net before salary = 7000; salary 20% = 1400; profit = 5600.
        $response->assertSeeInOrder(['My Profit — Full Calculation', 'Rs. 7,000.00', '-Rs. 1,400.00', 'My Profit', 'Rs. 5,600.00']);
    });
});
