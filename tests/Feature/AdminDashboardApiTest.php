<?php

use App\Models\Driver;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\HirePayment;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLeasing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday midday, mid-September — "this month" below is September 2026.
    $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
});

function apiDashboardAdmin(array $permissions = ['drivers.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    Sanctum::actingAs($user);

    return $user;
}

function apiDashboardVehicle(array $attributes = []): Vehicle
{
    return Vehicle::create($attributes + ['model' => 'ZZZ Prius', 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

function apiDashboardHire(array $attributes = []): Hire
{
    return Hire::create($attributes + [
        'tour_type' => 'drop_pickup', 'hire_full_value' => 10000, 'our_hire_value' => 7000,
        'payment_type' => 'cash', 'start_time' => '2026-09-10 09:00:00',
    ]);
}

it('is forbidden without the drivers.view permission', function () {
    apiDashboardAdmin([]);

    $this->getJson('/api/admin/dashboard')->assertForbidden();
});

it('defaults to the current month and returns the six summary figures', function () {
    apiDashboardAdmin();
    $hire = apiDashboardHire();
    HireExpense::create(['hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);

    $response = $this->getJson('/api/admin/dashboard');

    $response->assertOk();
    $response->assertJson([
        'year' => 2026,
        'month' => 9,
        'period_label' => 'September 2026',
        'summary' => [
            'hire_full_value_total' => 10000,
            'our_hire_value_total' => 7000,
            'commission_total' => 3000,
            'expenses_total' => 500,
            'salary_total' => 1300, // 20% of (7000 - 500)
            'profit_total' => 5200, // (7000 - 500) - 1300
        ],
    ]);
});

it('includes the credit hire total, for hires paid on credit this month', function () {
    apiDashboardAdmin();
    apiDashboardHire(['payment_type' => 'credit', 'hire_full_value' => 10000, 'our_hire_value' => 7000]);
    apiDashboardHire(['payment_type' => 'cash', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);

    $response = $this->getJson('/api/admin/dashboard');

    $response->assertOk();
    $response->assertJson(['summary' => ['credit_hire_value_total' => 10000]]);
});

it('splits the credit hire total into how much has been paid vs. is still pending', function () {
    apiDashboardAdmin();
    $paid = apiDashboardHire(['payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
    HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-16']);
    apiDashboardHire(['payment_type' => 'credit', 'hire_full_value' => 1000, 'our_hire_value' => 800]);

    $response = $this->getJson('/api/admin/dashboard');

    $response->assertOk();
    $response->assertJson(['summary' => [
        'credit_hire_value_total' => 5000,
        'credit_hire_paid_total' => 4000,
        'credit_hire_pending_total' => 1000,
    ]]);
});

it('accepts an explicit year and month', function () {
    apiDashboardAdmin();
    apiDashboardHire(['hire_full_value' => 20000, 'our_hire_value' => 15000, 'start_time' => '2026-07-10 09:00:00']);

    $response = $this->getJson('/api/admin/dashboard?year=2026&month=7');

    $response->assertOk();
    $response->assertJson([
        'year' => 2026,
        'month' => 7,
        'period_label' => 'July 2026',
        'summary' => [
            'hire_full_value_total' => 20000,
            'our_hire_value_total' => 15000,
        ],
    ]);
});

it('computes a percent delta against the previous month', function () {
    apiDashboardAdmin();
    apiDashboardHire(['hire_full_value' => 10000, 'our_hire_value' => 10000, 'start_time' => '2026-08-10 09:00:00']);
    apiDashboardHire(['hire_full_value' => 15000, 'our_hire_value' => 15000, 'start_time' => '2026-09-10 09:00:00']);

    $response = $this->getJson('/api/admin/dashboard');

    $response->assertJson(['deltas' => ['our_hire_value_total' => 50.0]]); // 10000 -> 15000
});

it('returns one vehicle card per vehicle, scoped to only that vehicle\'s hires', function () {
    apiDashboardAdmin();
    $prius = apiDashboardVehicle(['model' => 'ZZZ Prius']);
    $axio = apiDashboardVehicle(['model' => 'ZZZ Axio']);
    apiDashboardHire(['vehicle_id' => $prius->id, 'hire_full_value' => 10000, 'our_hire_value' => 7000]);
    apiDashboardHire(['vehicle_id' => $axio->id, 'hire_full_value' => 4000, 'our_hire_value' => 3000]);

    $response = $this->getJson('/api/admin/dashboard');

    $response->assertOk();
    $cards = collect($response->json('vehicle_cards'));
    expect($cards)->toHaveCount(2);

    $priusCard = $cards->firstWhere('id', $prius->id);
    expect($priusCard['hire_full_value_total'])->toEqual(10000);
    expect($priusCard['our_hire_value_total'])->toEqual(7000);

    $axioCard = $cards->firstWhere('id', $axio->id);
    expect($axioCard['hire_full_value_total'])->toEqual(4000);
    expect($axioCard['our_hire_value_total'])->toEqual(3000);
});

it('includes each vehicle card\'s own credit hire total', function () {
    apiDashboardAdmin();
    $prius = apiDashboardVehicle(['model' => 'ZZZ Prius']);
    apiDashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 10000, 'our_hire_value' => 7000]);
    apiDashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'cash', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);

    $response = $this->getJson('/api/admin/dashboard');

    $card = collect($response->json('vehicle_cards'))->firstWhere('id', $prius->id);
    expect($card['credit_hire_value_total'])->toEqual(10000);
});

it('splits each vehicle card\'s own credit hire total into paid vs. pending', function () {
    apiDashboardAdmin();
    $prius = apiDashboardVehicle(['model' => 'ZZZ Prius']);
    $paid = apiDashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 4000, 'our_hire_value' => 3000]);
    HirePayment::create(['hire_id' => $paid->id, 'amount' => 4000, 'paid_at' => '2026-09-16']);
    apiDashboardHire(['vehicle_id' => $prius->id, 'payment_type' => 'credit', 'hire_full_value' => 1000, 'our_hire_value' => 800]);

    $response = $this->getJson('/api/admin/dashboard');

    $card = collect($response->json('vehicle_cards'))->firstWhere('id', $prius->id);
    expect($card['credit_hire_paid_total'])->toEqual(4000);
    expect($card['credit_hire_pending_total'])->toEqual(1000);
});

it('includes each vehicle card\'s own leasing installment and maintenance cost totals', function () {
    apiDashboardAdmin();
    $prius = apiDashboardVehicle(['model' => 'ZZZ Prius']);
    $leasing = VehicleLeasing::create([
        'vehicle_id' => $prius->id, 'type' => 'leasing', 'company' => 'ZZZ Finance',
        'loan_amount' => 1000000, 'monthly_installment' => 15000, 'balance_remaining' => 1000000,
        'start_date' => '2026-01-01', 'status' => 'active',
    ]);
    $leasing->settlements()->create(['year' => 2026, 'month' => 9, 'amount' => 15000]);
    $driver = Driver::create([
        'name' => 'ZZZ Test Driver', 'license' => 'ZZZ-LIC-001', 'contact_number' => '0770000001',
        'email' => 'zzz.driver@example.test', 'password' => 'irrelevant-hashed-value',
    ]);
    $prius->maintenanceRecords()->create([
        'driver_id' => $driver->id, 'type' => 'repair', 'cost' => 3000, 'mileage' => 1000,
        'recorded_at' => '2026-09-16', 'bill_path' => 'vehicle-maintenance/bill.jpg',
    ]);

    $response = $this->getJson('/api/admin/dashboard');

    $card = collect($response->json('vehicle_cards'))->firstWhere('id', $prius->id);
    expect($card['leasing_installment_total'])->toEqual(15000);
    expect($card['maintenance_cost_total'])->toEqual(3000);
});

it('shows a vehicle card with all-zero figures when it has no hires this month', function () {
    apiDashboardAdmin();
    $idle = apiDashboardVehicle(['model' => 'ZZZ Idle']);

    $response = $this->getJson('/api/admin/dashboard');

    $card = collect($response->json('vehicle_cards'))->firstWhere('id', $idle->id);
    expect($card['hire_full_value_total'])->toEqual(0);
    expect($card['profit_total'])->toEqual(0);
});
