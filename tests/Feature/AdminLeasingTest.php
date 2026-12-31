<?php

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLeasing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function leasingAdmin(array $permissions = ['vehicles.view']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function leasingVehicle(string $model = 'ZZZ Prius'): Vehicle
{
    return Vehicle::create(['model' => $model, 'condition' => 'Good', 'seats' => 4, 'pax' => 4]);
}

it('is forbidden without the vehicles.view permission', function () {
    leasingAdmin([]);

    $this->get('/admin/leasing')->assertForbidden();
});

describe('the summary cards\' full-calculation modals', function () {
    it('makes every card clickable, opening its own modal', function () {
        leasingAdmin();

        $response = $this->get('/admin/leasing');

        $response->assertOk();
        foreach (['modal-leasing-loan-amount', 'modal-leasing-monthly-installment', 'modal-leasing-balance-remaining'] as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('breaks Total Loan Amount down by vehicle, across every record regardless of status', function () {
        leasingAdmin();
        $prius = leasingVehicle('ZZZ Prius');
        $axio = leasingVehicle('ZZZ Axio');
        VehicleLeasing::create([
            'vehicle_id' => $prius->id, 'type' => 'leasing', 'company' => 'ZZZ Finance',
            'loan_amount' => 500000, 'monthly_installment' => 10000, 'balance_remaining' => 400000,
            'start_date' => '2026-01-01', 'status' => 'active',
        ]);
        VehicleLeasing::create([
            'vehicle_id' => $axio->id, 'type' => 'loan', 'company' => 'ZZZ Bank',
            'loan_amount' => 200000, 'monthly_installment' => 5000, 'balance_remaining' => 0,
            'start_date' => '2025-01-01', 'status' => 'completed',
        ]);

        $response = $this->get('/admin/leasing');

        // Both records count toward Total Loan Amount regardless of status.
        $response->assertSeeInOrder(['Total Loan Amount — Full Calculation', 'ZZZ Prius', 'Rs. 500,000.00', 'ZZZ Axio', 'Rs. 200,000.00', 'Total Loan Amount', 'Rs. 700,000.00']);
    });

    it('breaks Monthly Installments and Balance Remaining down by vehicle, active records only', function () {
        leasingAdmin();
        $prius = leasingVehicle('ZZZ Prius');
        $axio = leasingVehicle('ZZZ Axio');
        VehicleLeasing::create([
            'vehicle_id' => $prius->id, 'type' => 'leasing', 'company' => 'ZZZ Finance',
            'loan_amount' => 500000, 'monthly_installment' => 10000, 'balance_remaining' => 400000,
            'start_date' => '2026-01-01', 'status' => 'active',
        ]);
        // Completed — must not count toward either active-only total.
        VehicleLeasing::create([
            'vehicle_id' => $axio->id, 'type' => 'loan', 'company' => 'ZZZ Bank',
            'loan_amount' => 200000, 'monthly_installment' => 5000, 'balance_remaining' => 0,
            'start_date' => '2025-01-01', 'status' => 'completed',
        ]);

        $response = $this->get('/admin/leasing');

        $response->assertSeeInOrder(['Monthly Installments — Full Calculation', 'ZZZ Prius', 'Rs. 10,000.00', 'Monthly Installments', 'Rs. 10,000.00']);
        $response->assertSeeInOrder(['Balance Remaining — Full Calculation', 'ZZZ Prius', 'Rs. 400,000.00', 'Balance Remaining', 'Rs. 400,000.00']);
        $response->assertViewHas('monthlyInstallmentByVehicle', fn ($breakdown) => $breakdown->keys()->all() === ['ZZZ Prius']);
        $response->assertViewHas('balanceRemainingByVehicle', fn ($breakdown) => $breakdown->keys()->all() === ['ZZZ Prius']);
    });
});
