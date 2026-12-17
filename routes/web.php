<?php

use App\Http\Controllers\Admin\ArrearsLoanController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\HireController;
use App\Http\Controllers\Admin\HirePaymentController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\MyExpenseCategoryController;
use App\Http\Controllers\Admin\MyExpenseController;
use App\Http\Controllers\Admin\OtherCompanyRevenueController;
use App\Http\Controllers\Admin\OtherIncomeController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SalaryAdvanceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VehicleController;
use App\Http\Controllers\Admin\VehicleInsuranceController;
use App\Http\Controllers\Admin\VehicleLeasingController;
use App\Http\Controllers\Admin\VehicleLeasingSettlementController;
use App\Http\Controllers\Admin\VehicleMaintenanceController;
use App\Http\Controllers\Admin\VehicleRevenueController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('admin.dashboard');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'sync-period'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('vehicles', VehicleController::class)->except(['create', 'edit']);
    Route::get('vehicle-revenue', [VehicleRevenueController::class, 'index'])->name('vehicle-revenue.index');
    Route::get('repairs', [VehicleMaintenanceController::class, 'index'])->name('repairs.index');
    Route::post('repairs', [VehicleMaintenanceController::class, 'store'])->name('repairs.store');
    Route::put('repairs/{vehicleMaintenanceRecord}', [VehicleMaintenanceController::class, 'update'])->name('repairs.update');
    Route::delete('repairs/{vehicleMaintenanceRecord}', [VehicleMaintenanceController::class, 'destroy'])->name('repairs.destroy');
    Route::get('insurance', [VehicleInsuranceController::class, 'index'])->name('insurance.index');
    Route::post('insurance', [VehicleInsuranceController::class, 'store'])->name('insurance.store');
    Route::delete('insurance/{vehicleMaintenanceRecord}', [VehicleInsuranceController::class, 'destroy'])->name('insurance.destroy');
    Route::get('leasing', [VehicleLeasingController::class, 'index'])->name('leasing.index');
    Route::post('leasing', [VehicleLeasingController::class, 'store'])->name('leasing.store');
    Route::put('leasing/{leasing}', [VehicleLeasingController::class, 'update'])->name('leasing.update');
    Route::delete('leasing/{leasing}', [VehicleLeasingController::class, 'destroy'])->name('leasing.destroy');
    Route::post('leasing/{leasing}/settlements', [VehicleLeasingSettlementController::class, 'store'])->name('leasing.settlements.store');
    Route::delete('leasing/{leasing}/settlements/{settlement}', [VehicleLeasingSettlementController::class, 'destroy'])->name('leasing.settlements.destroy');
    Route::resource('drivers', DriverController::class)->except(['create', 'edit']);
    Route::get('drivers/{driver}/hires/export', [DriverController::class, 'exportHires'])->name('drivers.hires.export');
    Route::post('drivers/{driver}/payroll', [PayrollController::class, 'finalize'])->name('drivers.payroll.finalize');
    Route::post('drivers/{driver}/payroll/{payroll}/mark-paid', [PayrollController::class, 'markPaid'])->name('drivers.payroll.mark-paid');
    Route::delete('drivers/{driver}/payroll/{payroll}/revert', [PayrollController::class, 'revert'])->name('drivers.payroll.revert');
    Route::get('drivers/{driver}/payroll/{payroll}/slip', [PayrollController::class, 'slip'])->name('drivers.payroll.slip');
    Route::post('drivers/{driver}/arrears-loan', [ArrearsLoanController::class, 'store'])->name('drivers.arrears-loan.store');
    Route::resource('locations', LocationController::class)->except(['show', 'create', 'edit']);
    Route::resource('packages', PackageController::class)->except(['show', 'create', 'edit']);
    Route::resource('customers', CustomerController::class)->except(['show', 'create', 'edit']);
    Route::resource('hires', HireController::class)->except(['show', 'create', 'edit']);
    Route::get('hires/export', [HireController::class, 'exportCsv'])->name('hires.export');
    Route::get('hires/{hire}/tracking', [HireController::class, 'tracking'])->name('hires.tracking');
    Route::post('hires/{hire}/payments', [HirePaymentController::class, 'store'])->name('hires.payments.store');
    Route::delete('hires/{hire}/payments/{payment}', [HirePaymentController::class, 'destroy'])->name('hires.payments.destroy');
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::put('expenses/{hireExpense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('expenses/{hireExpense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::resource('my-expenses', MyExpenseController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('my-expense-categories', MyExpenseCategoryController::class)->only(['store', 'update', 'destroy']);
    Route::resource('other-incomes', OtherIncomeController::class)->only(['store', 'update', 'destroy']);
    Route::resource('other-company-revenues', OtherCompanyRevenueController::class)->only(['store', 'update', 'destroy']);
    Route::get('salary-advances', [SalaryAdvanceController::class, 'index'])->name('salary-advances.index');
    Route::put('salary-advances/{salaryAdvance}', [SalaryAdvanceController::class, 'update'])->name('salary-advances.update');
    Route::resource('users', UserController::class)->except(['show', 'create', 'edit']);
    Route::resource('roles', RoleController::class)->except(['show', 'create', 'edit']);
    Route::resource('permissions', PermissionController::class)->except(['show', 'create', 'edit']);
    Route::get('logs', [LogController::class, 'index'])->name('logs.index');
    Route::get('logs/download', [LogController::class, 'download'])->name('logs.download');
});
