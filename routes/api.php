<?php

use App\Http\Controllers\Admin\OtherCompanyRevenueController;
use App\Http\Controllers\Api\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\DriverController as AdminDriverController;
use App\Http\Controllers\Api\Admin\HireController as AdminHireController;
use App\Http\Controllers\Api\Admin\HireExpenseController as AdminHireExpenseController;
use App\Http\Controllers\Api\Admin\HirePaymentController as AdminHirePaymentController;
use App\Http\Controllers\Api\Admin\MyExpenseCategoryController as AdminMyExpenseCategoryController;
use App\Http\Controllers\Api\Admin\MyExpenseController as AdminMyExpenseController;
use App\Http\Controllers\Api\Admin\OtherCompanyRevenueController as AdminOtherCompanyRevenueController;
use App\Http\Controllers\Api\Admin\OtherIncomeController as AdminOtherIncomeController;
use App\Http\Controllers\Api\Admin\PlaceController as AdminPlaceController;
use App\Http\Controllers\Api\Admin\VehicleController as AdminVehicleController;
use App\Http\Controllers\Api\Admin\VehicleMaintenanceController as AdminVehicleMaintenanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DriverArrearsLoanController;
use App\Http\Controllers\Api\DriverDepositTransferController;
use App\Http\Controllers\Api\DriverHireController;
use App\Http\Controllers\Api\DriverSalaryController;
use App\Http\Controllers\Api\HireExpenseController;
use App\Http\Controllers\Api\HireRouteController;
use App\Http\Controllers\Api\HireTrackingController;
use App\Http\Controllers\Api\SalaryAdvanceController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VehicleMaintenanceController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/admin/auth/login', [AdminAuthController::class, 'login']);

Route::get('/hire-expenses/{hireExpense}/receipt', [HireExpenseController::class, 'receipt'])
    ->name('hire-expenses.receipt');

Route::get('/deposit-transfers/{depositTransfer}/slip', [DriverDepositTransferController::class, 'slip'])
    ->name('driver-deposit-transfers.slip');

Route::get('/vehicle-maintenance/{vehicleMaintenanceRecord}/bill', [VehicleMaintenanceController::class, 'bill'])
    ->name('vehicle-maintenance.bill');

Route::get('/other-company-revenues/{otherCompanyRevenue}/slip', [OtherCompanyRevenueController::class, 'slip'])
    ->name('other-company-revenues.slip');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/driver/me', [AuthController::class, 'me']);
    Route::get('/driver/hires', [DriverHireController::class, 'index']);
    Route::get('/driver/hires/periods', [DriverHireController::class, 'periods']);
    Route::get('/driver/hires/{hire}', [DriverHireController::class, 'show']);
    Route::get('/driver/expenses', [HireExpenseController::class, 'driverIndex']);
    Route::post('/driver/expenses', [HireExpenseController::class, 'storeForDriver']);
    Route::put('/driver/expenses/{hireExpense}', [HireExpenseController::class, 'update']);
    Route::delete('/driver/expenses/{hireExpense}', [HireExpenseController::class, 'destroy']);
    Route::get('/driver/salary', [DriverSalaryController::class, 'index']);
    Route::get('/driver/salary-advances', [SalaryAdvanceController::class, 'index']);
    Route::post('/driver/salary-advances', [SalaryAdvanceController::class, 'store']);
    Route::get('/driver/arrears-loans', [DriverArrearsLoanController::class, 'index']);
    Route::get('/driver/deposit-transfers', [DriverDepositTransferController::class, 'index']);
    Route::post('/driver/deposit-transfers', [DriverDepositTransferController::class, 'store']);
    Route::get('/driver/vehicles', [VehicleController::class, 'index']);
    Route::get('/driver/vehicle-maintenance', [VehicleMaintenanceController::class, 'index']);
    Route::post('/driver/vehicle-maintenance', [VehicleMaintenanceController::class, 'store']);

    Route::get('/driver/hires/{hire}/route', [HireRouteController::class, 'show'])->middleware('throttle:30,1');
    Route::get('/driver/hires/{hire}/tracking', [HireTrackingController::class, 'show']);
    Route::post('/driver/hires/{hire}/cancel', [HireTrackingController::class, 'cancel']);
    Route::post('/driver/hires/{hire}/tracking/start', [HireTrackingController::class, 'start']);
    Route::post('/driver/hires/{hire}/tracking/stop', [HireTrackingController::class, 'stop']);
    Route::post('/driver/hires/{hire}/tracking/complete', [HireTrackingController::class, 'complete']);
    Route::post('/driver/hires/{hire}/tracking/points', [HireTrackingController::class, 'storePoint']);

    Route::get('/driver/hires/{hire}/expenses', [HireExpenseController::class, 'index']);
    Route::post('/driver/hires/{hire}/expenses', [HireExpenseController::class, 'store']);

    Route::post('/admin/auth/logout', [AdminAuthController::class, 'logout']);
    Route::get('/admin/me', [AdminAuthController::class, 'me']);
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index']);
    Route::get('/admin/hires', [AdminHireController::class, 'index']);
    Route::get('/admin/hires/reference-data', [AdminHireController::class, 'referenceData']);
    Route::get('/admin/hires/{hire}', [AdminHireController::class, 'show']);
    Route::post('/admin/hires', [AdminHireController::class, 'store']);
    Route::put('/admin/hires/{hire}', [AdminHireController::class, 'update']);
    Route::delete('/admin/hires/{hire}', [AdminHireController::class, 'destroy']);
    Route::post('/admin/hires/{hire}/payments', [AdminHirePaymentController::class, 'store']);
    Route::delete('/admin/hires/{hire}/payments/{payment}', [AdminHirePaymentController::class, 'destroy']);

    Route::get('/admin/vehicles', [AdminVehicleController::class, 'index']);
    Route::post('/admin/vehicles', [AdminVehicleController::class, 'store']);
    Route::get('/admin/vehicles/{vehicle}', [AdminVehicleController::class, 'show']);
    Route::put('/admin/vehicles/{vehicle}', [AdminVehicleController::class, 'update']);
    Route::delete('/admin/vehicles/{vehicle}', [AdminVehicleController::class, 'destroy']);
    Route::get('/admin/vehicles/{vehicle}/hires', [AdminVehicleController::class, 'hires']);
    Route::get('/admin/vehicles/{vehicle}/periods', [AdminVehicleController::class, 'periods']);
    Route::get('/admin/vehicles/{vehicle}/maintenance', [AdminVehicleMaintenanceController::class, 'index']);
    Route::post('/admin/vehicle-maintenance', [AdminVehicleMaintenanceController::class, 'store']);
    Route::delete('/admin/vehicle-maintenance/{vehicleMaintenanceRecord}', [AdminVehicleMaintenanceController::class, 'destroy']);

    Route::get('/admin/drivers', [AdminDriverController::class, 'index']);
    Route::post('/admin/drivers', [AdminDriverController::class, 'store']);
    Route::get('/admin/drivers/{driver}', [AdminDriverController::class, 'show']);
    Route::put('/admin/drivers/{driver}', [AdminDriverController::class, 'update']);
    Route::delete('/admin/drivers/{driver}', [AdminDriverController::class, 'destroy']);
    Route::get('/admin/drivers/{driver}/summary', [AdminDriverController::class, 'summary']);
    Route::get('/admin/drivers/{driver}/deposit', [AdminDriverController::class, 'deposit']);
    Route::get('/admin/drivers/{driver}/expenses', [AdminDriverController::class, 'expenses']);
    Route::post('/admin/drivers/{driver}/expenses', [AdminHireExpenseController::class, 'store']);
    Route::put('/admin/expenses/{hireExpense}', [AdminHireExpenseController::class, 'update']);
    Route::delete('/admin/expenses/{hireExpense}', [AdminHireExpenseController::class, 'destroy']);

    Route::get('/admin/customers', [AdminCustomerController::class, 'index']);
    Route::post('/admin/customers', [AdminCustomerController::class, 'store']);
    Route::get('/admin/customers/{customer}', [AdminCustomerController::class, 'show']);
    Route::put('/admin/customers/{customer}', [AdminCustomerController::class, 'update']);
    Route::delete('/admin/customers/{customer}', [AdminCustomerController::class, 'destroy']);

    Route::get('/admin/my-expenses', [AdminMyExpenseController::class, 'index']);
    Route::post('/admin/my-expenses', [AdminMyExpenseController::class, 'store']);
    Route::put('/admin/my-expenses/{myExpense}', [AdminMyExpenseController::class, 'update']);
    Route::delete('/admin/my-expenses/{myExpense}', [AdminMyExpenseController::class, 'destroy']);
    Route::get('/admin/other-incomes', [AdminOtherIncomeController::class, 'index']);
    Route::post('/admin/other-incomes', [AdminOtherIncomeController::class, 'store']);
    Route::put('/admin/other-incomes/{otherIncome}', [AdminOtherIncomeController::class, 'update']);
    Route::delete('/admin/other-incomes/{otherIncome}', [AdminOtherIncomeController::class, 'destroy']);
    Route::get('/admin/other-company-revenues', [AdminOtherCompanyRevenueController::class, 'index']);
    Route::post('/admin/other-company-revenues', [AdminOtherCompanyRevenueController::class, 'store']);
    Route::put('/admin/other-company-revenues/{otherCompanyRevenue}', [AdminOtherCompanyRevenueController::class, 'update']);
    Route::delete('/admin/other-company-revenues/{otherCompanyRevenue}', [AdminOtherCompanyRevenueController::class, 'destroy']);
    Route::get('/admin/my-expense-categories', [AdminMyExpenseCategoryController::class, 'index']);
    Route::post('/admin/my-expense-categories', [AdminMyExpenseCategoryController::class, 'store']);
    Route::put('/admin/my-expense-categories/{myExpenseCategory}', [AdminMyExpenseCategoryController::class, 'update']);
    Route::delete('/admin/my-expense-categories/{myExpenseCategory}', [AdminMyExpenseCategoryController::class, 'destroy']);

    Route::get('/admin/places/autocomplete', [AdminPlaceController::class, 'autocomplete']);
    Route::get('/admin/places/details', [AdminPlaceController::class, 'details']);
});
