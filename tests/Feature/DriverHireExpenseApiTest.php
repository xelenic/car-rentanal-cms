<?php

use App\Models\Driver;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function expenseDriver(): Driver
{
    $user = User::factory()->create();
    $driver = Driver::create([
        'user_id' => $user->id, 'name' => 'Driver', 'license' => 'B1', 'contact_number' => '077',
        'email' => uniqid('driver').'@example.test', 'password' => 'secret-pass',
    ]);
    Sanctum::actingAs($user);

    return $driver;
}

function expenseHire(Driver $driver, array $attributes = []): Hire
{
    return Hire::create($attributes + [
        'tour_type' => 'drop_pickup', 'hire_full_value' => 100, 'our_hire_value' => 80,
        'payment_type' => 'cash', 'driver_id' => $driver->id,
    ]);
}

describe('logging an expense against a hire', function () {
    test('an optional reason is saved and returned', function () {
        $driver = expenseDriver();
        $hire = expenseHire($driver);

        $response = $this->postJson("/api/driver/hires/{$hire->id}/expenses", [
            'category' => 'parking',
            'amount' => 250,
            'reason' => 'Overnight parking at the hotel',
        ])->assertCreated();

        $response->assertJsonPath('data.reason', 'Overnight parking at the hotel');
        expect(HireExpense::first()->reason)->toBe('Overnight parking at the hotel');
    });

    test('the reason can be left out entirely', function () {
        $driver = expenseDriver();
        $hire = expenseHire($driver);

        $response = $this->postJson("/api/driver/hires/{$hire->id}/expenses", [
            'category' => 'fuel',
            'amount' => 500,
        ])->assertCreated();

        $response->assertJsonPath('data.reason', null);
    });

    test('listing a hire\'s expenses includes each one\'s reason', function () {
        $driver = expenseDriver();
        $hire = expenseHire($driver);
        HireExpense::create([
            'hire_id' => $hire->id, 'driver_id' => $driver->id, 'category' => 'highway',
            'amount' => 120, 'reason' => 'Southern Expressway toll',
        ]);

        $response = $this->getJson("/api/driver/hires/{$hire->id}/expenses")->assertOk();

        $response->assertJsonPath('data.0.reason', 'Southern Expressway toll');
    });
});

describe('editing an expense', function () {
    test('a driver can fix their own category, amount and reason', function () {
        $driver = expenseDriver();
        $hire = expenseHire($driver);
        $expense = HireExpense::create([
            'hire_id' => $hire->id, 'driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 100,
        ]);

        $response = $this->putJson("/api/driver/expenses/{$expense->id}", [
            'category' => 'highway',
            'amount' => 150,
            'reason' => 'Toll receipt was for the wrong category',
        ])->assertOk();

        $response->assertJsonPath('data.category', 'highway');
        $response->assertJsonPath('data.amount', 150);
        $response->assertJsonPath('data.reason', 'Toll receipt was for the wrong category');
    });

    test('the date can be changed, keeping the time of day it was logged at', function () {
        $driver = expenseDriver();
        $expense = HireExpense::create([
            'hire_id' => null, 'driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 100,
        ]);
        $expense->created_at = '2026-11-10 14:35:00';
        $expense->save();

        $response = $this->putJson("/api/driver/expenses/{$expense->id}", [
            'category' => 'fuel',
            'amount' => 100,
            'date' => '2026-11-08',
        ])->assertOk();

        $response->assertJsonPath('data.created_at', '2026-11-08T14:35:00+00:00');
        expect($expense->fresh()->created_at->format('Y-m-d H:i:s'))->toBe('2026-11-08 14:35:00');
    });

    test('leaving the date out keeps the original date', function () {
        $driver = expenseDriver();
        $expense = HireExpense::create([
            'hire_id' => null, 'driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 100,
        ]);
        $expense->created_at = '2026-11-10 14:35:00';
        $expense->save();

        $this->putJson("/api/driver/expenses/{$expense->id}", [
            'category' => 'fuel',
            'amount' => 120,
        ])->assertOk();

        expect($expense->fresh()->created_at->format('Y-m-d H:i:s'))->toBe('2026-11-10 14:35:00');
    });

    test('a driver cannot edit another driver\'s expense', function () {
        $owner = expenseDriver();
        $hire = expenseHire($owner);
        $expense = HireExpense::create([
            'hire_id' => $hire->id, 'driver_id' => $owner->id, 'category' => 'fuel', 'amount' => 100,
        ]);

        $otherDriver = expenseDriver(); // re-authenticates as a second driver

        $this->putJson("/api/driver/expenses/{$expense->id}", [
            'category' => 'highway',
            'amount' => 150,
        ])->assertForbidden();
    });
});

describe('deleting an expense', function () {
    test('a driver can delete their own expense', function () {
        $driver = expenseDriver();
        $expense = HireExpense::create([
            'hire_id' => null, 'driver_id' => $driver->id, 'category' => 'others', 'amount' => 50,
        ]);

        $this->deleteJson("/api/driver/expenses/{$expense->id}")->assertOk();

        expect(HireExpense::find($expense->id))->toBeNull();
    });

    test('a driver cannot delete another driver\'s expense', function () {
        $owner = expenseDriver();
        $expense = HireExpense::create([
            'hire_id' => null, 'driver_id' => $owner->id, 'category' => 'others', 'amount' => 50,
        ]);

        expenseDriver(); // re-authenticates as a second driver

        $this->deleteJson("/api/driver/expenses/{$expense->id}")->assertForbidden();
        expect(HireExpense::find($expense->id))->not->toBeNull();
    });
});

describe('logging an expense directly against the driver (Options page)', function () {
    test('an optional reason is saved and returned', function () {
        $driver = expenseDriver();

        $response = $this->postJson('/api/driver/expenses', [
            'category' => 'others',
            'amount' => 75,
            'reason' => 'Lost key replacement',
        ])->assertCreated();

        $response->assertJsonPath('data.reason', 'Lost key replacement');
        expect(HireExpense::first()->reason)->toBe('Lost key replacement');
    });

    test('listing the driver\'s own expenses includes each one\'s reason', function () {
        $driver = expenseDriver();
        HireExpense::create([
            'hire_id' => null, 'driver_id' => $driver->id, 'category' => 'food',
            'amount' => 300, 'reason' => 'Breakfast on a multi-day tour',
        ]);

        $response = $this->getJson('/api/driver/expenses')->assertOk();

        $response->assertJsonPath('data.0.reason', 'Breakfast on a multi-day tour');
    });
});
