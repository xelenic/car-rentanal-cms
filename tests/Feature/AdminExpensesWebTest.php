<?php

use App\Models\Driver;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function expensesWebAdmin(array $permissions = ['hires.view', 'hires.update', 'hires.delete']): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

function expensesWebDriver(string $name = 'ZZZ Nimal'): Driver
{
    return Driver::create([
        'name' => $name,
        'license' => 'ZZZ-'.$name,
        'contact_number' => '0770000000',
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
        'password' => bcrypt('testpass123'),
    ]);
}

describe('viewing', function () {
    it('needs hires.view', function () {
        expensesWebAdmin([]);

        $this->get('/admin/expenses')->assertForbidden();
    });
});

describe('the Without Hire table\'s Edit and Delete controls', function () {
    it('offers Edit and Delete on a without-hire expense to someone with those permissions', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin(['hires.view', 'hires.update', 'hires.delete']);

        $response = $this->get('/admin/expenses');

        $response->assertOk();
        $response->assertSee('modal-edit-expense-'.$expense->id, false);
        $response->assertSee(route('admin.expenses.update', $expense), false);
        $response->assertSee(route('admin.expenses.destroy', $expense), false);
    });

    it('hides Edit and Delete from someone without those permissions', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin(['hires.view']);

        $response = $this->get('/admin/expenses');

        $response->assertOk();
        $response->assertDontSee('modal-edit-expense-'.$expense->id, false);
        $response->assertDontSee(route('admin.expenses.destroy', $expense), false);
    });

    it('does not offer Edit to someone who can only delete, or Delete to someone who can only edit', function () {
        // Both actions post to the same URL (only the HTTP method differs),
        // so the method field itself — not the route URL — is what
        // distinguishes an edit form from a delete one in the markup.
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);

        expensesWebAdmin(['hires.view', 'hires.delete']);
        $deleteOnly = $this->get('/admin/expenses');
        $deleteOnly->assertDontSee('modal-edit-expense-'.$expense->id, false);
        $deleteOnly->assertDontSee('value="PUT"', false);
        $deleteOnly->assertSee('value="DELETE"', false);

        expensesWebAdmin(['hires.view', 'hires.update']);
        $editOnly = $this->get('/admin/expenses');
        $editOnly->assertSee('modal-edit-expense-'.$expense->id, false);
        $editOnly->assertSee('value="PUT"', false);
        $editOnly->assertDontSee('value="DELETE"', false);
    });

    it('can actually edit and delete a without-hire expense from this page, end to end', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        $indexUrl = '/admin/expenses';
        expensesWebAdmin();

        $editResponse = $this->from($indexUrl)->put(route('admin.expenses.update', $expense), ['category' => 'parking', 'amount' => 777, 'date' => '2026-09-16']);
        $editResponse->assertRedirect($indexUrl);
        expect($expense->refresh()->category)->toBe('parking');
        expect((float) $expense->amount)->toBe(777.0);

        $deleteResponse = $this->from($indexUrl)->delete(route('admin.expenses.destroy', $expense));
        $deleteResponse->assertRedirect($indexUrl);
        expect(HireExpense::find($expense->id))->toBeNull();
    });
});

describe('editing', function () {
    it('needs hires.update', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin(['hires.view']);

        $this->put("/admin/expenses/{$expense->id}", ['category' => 'repair', 'amount' => 999, 'date' => '2026-09-16'])->assertForbidden();
        expect($expense->fresh()->category)->toBe('fuel');
    });

    it('updates the category and amount', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $this->put("/admin/expenses/{$expense->id}", ['category' => 'repair', 'amount' => 1250.50, 'date' => '2026-09-16'])
            ->assertRedirect();

        $fresh = $expense->fresh();
        expect($fresh->category)->toBe('repair')
            ->and((float) $fresh->amount)->toBe(1250.50);
    });

    it('rejects an unknown category', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $this->put("/admin/expenses/{$expense->id}", ['category' => 'not-a-real-category', 'amount' => 500, 'date' => '2026-09-16'])
            ->assertSessionHasErrors('category');
    });

    it('rejects an amount of zero or less', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 0, 'date' => '2026-09-16'])
            ->assertSessionHasErrors('amount');
    });

    it('rejects a missing or invalid date', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 500])
            ->assertSessionHasErrors('date');
        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 500, 'date' => 'not-a-date'])
            ->assertSessionHasErrors('date');
    });

    it('changes the expense\'s date, keeping its original time of day', function () {
        $driver = expensesWebDriver();
        test()->travelTo(Carbon::parse('2026-09-16 14:30:00'));
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 500, 'date' => '2026-08-02'])
            ->assertRedirect();

        $fresh = $expense->fresh();
        expect($fresh->created_at->format('Y-m-d H:i:s'))->toBe('2026-08-02 14:30:00');
    });

    it('replaces the bill photo, deleting the old one, and leaves it alone when none is uploaded', function () {
        Storage::fake('public');
        $driver = expensesWebDriver();
        $oldPath = UploadedFile::fake()->image('old.jpg')->store('hire-expenses/driver-'.$driver->id, 'public');
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500, 'receipt_path' => $oldPath]);
        expensesWebAdmin();

        // No file uploaded — the existing bill must survive untouched.
        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 500, 'date' => '2026-09-16'])
            ->assertRedirect();
        expect($expense->fresh()->receipt_path)->toBe($oldPath);
        Storage::disk('public')->assertExists($oldPath);

        $newFile = UploadedFile::fake()->image('new.jpg');
        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 500, 'date' => '2026-09-16', 'receipt' => $newFile])
            ->assertRedirect();

        $fresh = $expense->fresh();
        expect($fresh->receipt_path)->not->toBe($oldPath);
        Storage::disk('public')->assertExists($fresh->receipt_path);
        Storage::disk('public')->assertMissing($oldPath);
    });

    it('can add a first bill photo to an expense that didn\'t have one', function () {
        Storage::fake('public');
        $driver = expensesWebDriver();
        $hire = Hire::create([
            'tour_type' => 'drop_pickup', 'hire_full_value' => 1000, 'our_hire_value' => 800,
            'payment_type' => 'cash', 'driver_id' => $driver->id,
        ]);
        $expense = HireExpense::create(['driver_id' => $driver->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $newFile = UploadedFile::fake()->image('bill.jpg');
        $this->put("/admin/expenses/{$expense->id}", ['category' => 'fuel', 'amount' => 500, 'date' => '2026-09-16', 'receipt' => $newFile])
            ->assertRedirect();

        $fresh = $expense->fresh();
        expect($fresh->receipt_path)->not->toBeNull();
        Storage::disk('public')->assertExists($fresh->receipt_path);
    });

    it('is 404 for an expense that does not exist', function () {
        expensesWebAdmin();

        $this->put('/admin/expenses/999', ['category' => 'fuel', 'amount' => 500, 'date' => '2026-09-16'])->assertNotFound();
    });
});

describe('deleting', function () {
    it('needs hires.delete', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin(['hires.view']);

        $this->delete("/admin/expenses/{$expense->id}")->assertForbidden();
        expect(HireExpense::find($expense->id))->not->toBeNull();
    });

    it('removes the expense', function () {
        $driver = expensesWebDriver();
        $expense = HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        expensesWebAdmin();

        $this->delete("/admin/expenses/{$expense->id}")->assertRedirect();

        expect(HireExpense::find($expense->id))->toBeNull();
    });

    it('deletes the receipt file along with it', function () {
        Storage::fake('public');
        $driver = expensesWebDriver();
        $path = UploadedFile::fake()->image('receipt.jpg')->store('hire-expenses/'.$driver->id, 'public');
        $expense = HireExpense::create([
            'driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500, 'receipt_path' => $path,
        ]);
        expensesWebAdmin();

        $this->delete("/admin/expenses/{$expense->id}")->assertRedirect();

        Storage::disk('public')->assertMissing($path);
    });

    it('is 404 for an expense that does not exist', function () {
        expensesWebAdmin();

        $this->delete('/admin/expenses/999')->assertNotFound();
    });
});

describe('the summary cards\' full-calculation modals', function () {
    it('makes every card clickable, opening its own modal', function () {
        expensesWebAdmin();

        $response = $this->get('/admin/expenses');

        foreach (['modal-expenses-total', 'modal-expenses-with-hire', 'modal-expenses-without-hire'] as $modalId) {
            $response->assertSee('data-bs-target="#'.$modalId.'"', false);
            $response->assertSee('id="'.$modalId.'"', false);
        }
    });

    it('shows the Total Expenses modal\'s category breakdown', function () {
        $driver = expensesWebDriver();
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['driver_id' => $driver->id, 'category' => 'parking', 'amount' => 150]);
        expensesWebAdmin();

        $response = $this->get('/admin/expenses');

        $response->assertSeeInOrder(['Total Expenses — Full Calculation', 'Fuel', 'Rs. 500.00', 'Parking Tickets', 'Rs. 150.00', 'Total Expenses', 'Rs. 650.00']);
    });

    it('breaks With Hire and Without Hire down by driver', function () {
        $nimal = expensesWebDriver('ZZZ Nimal');
        $kamal = expensesWebDriver('ZZZ Kamal');
        $hire = Hire::create([
            'driver_id' => $nimal->id, 'tour_type' => 'drop_pickup', 'payment_type' => 'cash',
            'start_time' => now(), 'hire_full_value' => 5000, 'our_hire_value' => 3500,
        ]);
        HireExpense::create(['driver_id' => $nimal->id, 'hire_id' => $hire->id, 'category' => 'fuel', 'amount' => 500]);
        HireExpense::create(['driver_id' => $kamal->id, 'category' => 'fuel', 'amount' => 300]);
        expensesWebAdmin();

        $response = $this->get('/admin/expenses');

        $response->assertSeeInOrder(['With Hire — Full Calculation', 'ZZZ Nimal', 'Rs. 500.00', 'With Hire', 'Rs. 500.00']);
        $response->assertSeeInOrder(['Without Hire — Full Calculation', 'ZZZ Kamal', 'Rs. 300.00', 'Without Hire', 'Rs. 300.00']);
    });
});
