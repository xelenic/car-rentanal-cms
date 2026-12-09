<?php

use App\Models\Driver;
use App\Models\DriverPayroll;
use App\Models\Hire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function payrollSeniorityAdmin(array $permissions = ['drivers.view', 'payroll.manage']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function payrollSeniorityDriver(string $name = 'ZZZ Nimal'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-'.$name,
        'contact_number' => '0770000000',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
        'password' => bcrypt('testpass123'),
    ]);
}

it('includes the Seniority Allowance in a finalized payroll\'s final amount, for a driver with 12+ months of service', function () {
    payrollSeniorityAdmin();
    $driver = payrollSeniorityDriver();
    $driver->update(['joined_at' => '2025-09-16']); // exactly 12 months before 2026-09-30
    // A credit-paid hire: the driver never collects cash upfront, so there's
    // no deposit balance to offset the allowance in final_amount below.
    Hire::create([
        'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'credit',
        'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 1000,
    ]);

    $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9])
        ->assertRedirect();

    $payroll = DriverPayroll::where('driver_id', $driver->id)->first();
    expect($payroll)->not->toBeNull();
    expect((float) $payroll->seniority_allowance)->toBe(5000.0);
    // 20% of 1000 our-hire-value = 200, plus the 5,000 allowance, less nothing else owed.
    expect((float) $payroll->final_amount)->toBe(5200.0);
});

it('leaves the Seniority Allowance at zero for a driver under 12 months of service', function () {
    payrollSeniorityAdmin();
    $driver = payrollSeniorityDriver();
    $driver->update(['joined_at' => '2026-01-01']);
    Hire::create([
        'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'credit',
        'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 1000,
    ]);

    $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9])
        ->assertRedirect();

    $payroll = DriverPayroll::where('driver_id', $driver->id)->first();
    expect((float) $payroll->seniority_allowance)->toBe(0.0);
    expect((float) $payroll->final_amount)->toBe(200.0);
});

it('uses a driver\'s own custom Seniority Allowance Amount, not the Rs. 5,000 default', function () {
    payrollSeniorityAdmin();
    $driver = payrollSeniorityDriver();
    $driver->update(['joined_at' => '2025-09-16', 'seniority_allowance_amount' => 9000]);
    Hire::create([
        'driver_id' => $driver->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'credit',
        'start_time' => '2026-09-10 10:00:00', 'hire_full_value' => 5000, 'our_hire_value' => 1000,
    ]);

    $this->post("/admin/drivers/{$driver->id}/payroll", ['year' => 2026, 'month' => 9])
        ->assertRedirect();

    $payroll = DriverPayroll::where('driver_id', $driver->id)->first();
    expect((float) $payroll->seniority_allowance)->toBe(9000.0);
    expect((float) $payroll->final_amount)->toBe(9200.0);
});
