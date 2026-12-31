<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\DriverArrearsLoan;
use App\Models\DriverDepositTransfer;
use App\Models\DriverPayroll;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\User;
use App\Services\DriverSalaryCalculator;
use App\Services\HireCsvExport;
use App\Support\MonthlyPeriods;
use App\Support\SelectedPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DriverController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:drivers.view', only: ['index', 'show', 'exportHires']),
            new Middleware('permission:drivers.create', only: ['store']),
            new Middleware('permission:drivers.update', only: ['update']),
            new Middleware('permission:drivers.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $drivers = Driver::query()
            ->when($request->string('search')->toString(), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('contact_number', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $periods = MonthlyPeriods::fromTimestamps(
            Hire::query()->get(['start_time', 'created_at'])->pluck('effective_month_date')
        );
        $availableYears = $periods['years'];
        $monthsByYear = $periods['months_by_year'];

        // Defaults to the navbar's own period switcher (see SelectedPeriod)
        // rather than always the most recent month with data.
        $selectedYear = $request->filled('year')
            ? $request->integer('year')
            : SelectedPeriod::year($availableYears[0] ?? null);

        $selectedMonth = $request->filled('month')
            ? $request->integer('month')
            : SelectedPeriod::month($monthsByYear[$selectedYear][0] ?? null);

        $salaries = $drivers->getCollection()->mapWithKeys(
            fn (Driver $driver) => [$driver->id => DriverSalaryCalculator::calculate($driver, $selectedYear, $selectedMonth)]
        );

        $summary = DriverSalaryCalculator::calculateForAllDrivers($selectedYear, $selectedMonth);
        // Company profit: what's left of the net after paying out driver
        // salaries. Deliberately kept out of DriverSalaryCalculator's shared
        // return shape since that same method feeds the driver-facing API —
        // this figure is admin-only.
        $summary['profit'] = round($summary['net_before_salary'] - $summary['salary'], 2);

        $driverIds = $drivers->getCollection()->pluck('id');

        $payrolls = DriverPayroll::query()
            ->whereIn('driver_id', $driverIds)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->with(['finalizedBy', 'paidBy'])
            ->get()
            ->keyBy('driver_id');

        $hiresByDriver = Hire::query()
            ->whereIn('driver_id', $driverIds)
            ->inMonth($selectedYear, $selectedMonth)
            ->with(['fromLocation', 'toLocation'])
            ->latest()
            ->get()
            ->groupBy('driver_id');

        $depositTransferTotals = DriverDepositTransfer::query()
            ->whereIn('driver_id', $driverIds)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->get()
            ->groupBy('driver_id')
            ->map(fn ($group) => round((float) $group->sum('amount'), 2));

        $arrearsLoansByDriver = DriverArrearsLoan::query()
            ->whereIn('driver_id', $driverIds)
            ->where('source_year', $selectedYear)
            ->where('source_month', $selectedMonth)
            ->with('deductions')
            ->latest()
            ->get()
            ->groupBy('driver_id');

        return view('admin.drivers.index', [
            'drivers' => $drivers,
            'salaries' => $salaries,
            'summary' => $summary,
            'payrolls' => $payrolls,
            'hiresByDriver' => $hiresByDriver,
            'depositTransferTotals' => $depositTransferTotals,
            'arrearsLoansByDriver' => $arrearsLoansByDriver,
            'periodLabel' => now()->setDate($selectedYear, $selectedMonth, 1)->format('F Y'),
            'availableYears' => $availableYears,
            'monthsByYear' => $monthsByYear,
            'selectedYear' => $selectedYear,
            'selectedMonth' => $selectedMonth,
            'search' => $request->string('search')->toString(),
        ]);
    }

    /** How many trailing months (including the current one) the hire trend chart covers. */
    private const TREND_MONTHS = 6;

    public function show(Request $request, Driver $driver): View
    {
        // Earnings view: cancelled hires earned nothing, so they are left out.
        $hires = Hire::query()
            ->counted()
            ->where('driver_id', $driver->id)
            ->with([
                'customer', 'vehicle', 'expenses', 'package', 'payments',
                'fromLocation.location', 'toLocation.location', 'stayLocations.location',
            ])
            ->get()
            ->sortByDesc(fn (Hire $hire) => $hire->effective_month_date)
            ->values();

        $now = now();
        $trend = collect(range(self::TREND_MONTHS - 1, 0))
            ->map(function (int $monthsAgo) use ($now, $hires) {
                $date = $now->copy()->subMonthsNoOverflow($monthsAgo);
                $monthHires = $hires->filter(fn (Hire $hire) => $hire->effective_month_date?->isSameMonth($date) ?? false);

                return [
                    'label' => $date->format('M Y'),
                    'hire_full_value_total' => round((float) $monthHires->sum('hire_full_value'), 2),
                    'commission_total' => round((float) $monthHires->sum('commission'), 2),
                ];
            })
            ->values();

        // Defaults to exactly the month the navbar's period switcher shows
        // (see SelectedPeriod) — this real month until one's been picked —
        // so the summary cards and the tabs always match the navbar.
        $selectedYear = $request->filled('year') ? $request->integer('year') : SelectedPeriod::year();
        $selectedMonth = $request->filled('month') ? $request->integer('month') : SelectedPeriod::month();

        // The card's own year/month dropdowns offer the periods this driver
        // has hires in, plus the one on screen — the navbar can pick a month
        // they have none in, and the dropdowns must still show that month.
        $periods = MonthlyPeriods::fromTimestamps(
            $hires->pluck('effective_month_date')->filter()->push(now()->setDate($selectedYear, $selectedMonth, 1))
        );
        $availableYears = $periods['years'];
        $monthsByYear = $periods['months_by_year'];

        $periodHires = $hires->filter(
            fn (Hire $hire) => $hire->effective_month_date?->year === $selectedYear
                && $hire->effective_month_date?->month === $selectedMonth
        )->values();

        $periodSalary = DriverSalaryCalculator::calculate($driver, $selectedYear, $selectedMonth);
        $periodPayroll = DriverPayroll::query()
            ->where('driver_id', $driver->id)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->first();

        // This driver's logged expenses for the same period the Earnings
        // table above shows — fuel, repairs, and the rest of
        // HireExpense::CATEGORIES, whether tied to a hire or logged
        // directly (see Admin\ExpenseController for the all-drivers view
        // this mirrors, scoped here to just this one driver).
        $periodExpenses = HireExpense::query()
            ->where('driver_id', $driver->id)
            ->whereYear('created_at', $selectedYear)
            ->whereMonth('created_at', $selectedMonth)
            ->with('hire')
            ->latest()
            ->get();

        // The Salary tab's Deposit section and its "Change as Arrears Loan"
        // button need these same two inputs the index page's salary modal
        // uses — see DriverSalaryCalculator::deposit_amount and
        // ArrearsLoanController::currentUnresolvedDeficit() for the formula
        // built on top of them.
        $transferredTotal = round((float) DriverDepositTransfer::query()
            ->where('driver_id', $driver->id)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->sum('amount'), 2);

        // Every individual bank-slip transfer behind that total — the
        // Deposit tab's own history list, most recent first.
        $depositTransfers = DriverDepositTransfer::query()
            ->where('driver_id', $driver->id)
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->latest()
            ->get();

        // The month's figures behind the summary cards (and the Hires tab's
        // own summary row). to_be_deposited is the Deposit tab's Balance:
        // what's still owed after transfers, floored at 0 — a driver who
        // transferred more than they owed just has nothing left to deposit.
        $periodSummary = [
            'hire_count' => $periodHires->count(),
            'hire_full_value_total' => round((float) $periodHires->sum('hire_full_value'), 2),
            'our_hire_value_total' => round((float) $periodHires->sum('our_hire_value'), 2),
            'commission_total' => round((float) $periodHires->sum('commission'), 2),
            'expense_count' => $periodExpenses->count(),
            'expenses_total' => round((float) $periodExpenses->sum('amount'), 2),
            'salary_payable' => round((float) ($periodPayroll->final_amount ?? $periodSalary['net_salary_payable']), 2),
            'deposit_amount' => $periodSalary['deposit_amount'],
            'deposit_transferred_total' => $transferredTotal,
            'to_be_deposited' => max(round($periodSalary['deposit_amount'] - $transferredTotal, 2), 0.0),
            'credit_hire_value_total' => $periodSalary['hire_full_value_by_payment_type']['credit'] ?? 0.0,
            'credit_hire_paid_total' => round((float) $periodHires->where('payment_type', 'credit')->sum('paid_amount'), 2),
            'credit_hire_pending_total' => round((float) $periodHires->where('payment_type', 'credit')->sum('balance_remaining'), 2),
        ];

        // The Driver Salary card's full-calculation modal: once this period's
        // payroll has been finalized, its figures are locked in (and that's
        // what the printed salary slip shows), so the modal must break down
        // those same frozen numbers rather than $periodSalary's live
        // recalculation — otherwise hires/expenses/driver changes made after
        // finalizing would make the modal's breakdown disagree with both its
        // own total and the slip. Before finalization there's no snapshot
        // yet, so the live calculation is the only figure there is.
        $salaryBreakdown = $periodPayroll
            ? [
                'source' => 'payroll',
                'our_hire_value_total' => round((float) $periodPayroll->our_hire_value_total, 2),
                'expenses_total' => round((float) $periodPayroll->expenses_total, 2),
                'net_before_salary' => round((float) $periodPayroll->our_hire_value_total - (float) $periodPayroll->expenses_total, 2),
                'salary_percentage' => $periodSalary['salary_percentage'],
                'salary' => round((float) $periodPayroll->salary, 2),
                'seniority_allowance' => round((float) $periodPayroll->seniority_allowance, 2),
                'advance_deduction_total' => round((float) $periodPayroll->advance_deduction_total, 2),
                'carryover_deduction_total' => round((float) $periodPayroll->carryover_deduction_total, 2),
                'arrears_deduction_total' => round((float) $periodPayroll->arrears_deduction_total, 2),
                'net_salary_payable' => round((float) $periodPayroll->net_before_adjustment, 2),
            ]
            : [
                'source' => 'live',
                'our_hire_value_total' => $periodSalary['our_hire_value_total'],
                'expenses_total' => $periodSalary['expenses_total'],
                'net_before_salary' => $periodSalary['net_before_salary'],
                'salary_percentage' => $periodSalary['salary_percentage'],
                'salary' => $periodSalary['salary'],
                'seniority_allowance' => $periodSalary['seniority_allowance'],
                'advance_deduction_total' => $periodSalary['advance_deduction_total'],
                'carryover_deduction_total' => $periodSalary['carryover_deduction_total'],
                'arrears_deduction_total' => $periodSalary['arrears_deduction_total'],
                'net_salary_payable' => $periodSalary['net_salary_payable'],
            ];

        $arrearsLoans = DriverArrearsLoan::query()
            ->where('driver_id', $driver->id)
            ->where('source_year', $selectedYear)
            ->where('source_month', $selectedMonth)
            ->with('deductions')
            ->latest()
            ->get();

        $tab = $request->string('tab')->toString();
        $tab = in_array($tab, ['earnings', 'expenses', 'salary', 'deposit'], true) ? $tab : 'earnings';

        return view('admin.drivers.show', [
            'driver' => $driver,
            'tab' => $tab,
            'periodHires' => $periodHires,
            'periodExpenses' => $periodExpenses,
            'periodSummary' => $periodSummary,
            'periodSalary' => $periodSalary,
            'periodPayroll' => $periodPayroll,
            'salaryBreakdown' => $salaryBreakdown,
            'transferredTotal' => $transferredTotal,
            'depositTransfers' => $depositTransfers,
            'arrearsLoans' => $arrearsLoans,
            'periodLabel' => now()->setDate($selectedYear, $selectedMonth, 1)->format('F Y'),
            'availableYears' => $availableYears,
            'monthsByYear' => $monthsByYear,
            'selectedYear' => $selectedYear,
            'selectedMonth' => $selectedMonth,
            'trend' => $trend,
        ]);
    }

    /**
     * The Hires tab's own CSV download — one row per hire for the given
     * month (the same $periodHires the tab shows), with the per-hire
     * breakdown (full value, our value, commission, expense categories,
     * driver's cut, saving) plus a Total row carrying the month's
     * non-per-hire figures: salary payable, deposit transferred, credit-hire
     * total, and vehicle maintenance cost (see DriverSalaryCalculator).
     */
    public function exportHires(Request $request, Driver $driver): StreamedResponse
    {
        $year = $request->filled('year') ? $request->integer('year') : (int) now()->format('Y');
        $month = $request->filled('month') ? $request->integer('month') : (int) now()->format('n');

        $hires = Hire::query()
            ->counted()
            ->where('driver_id', $driver->id)
            ->with(['fromLocation.location', 'toLocation.location', 'stayLocations.location', 'package', 'expenses'])
            ->get()
            ->filter(fn (Hire $hire) => $hire->effective_month_date?->year === $year && $hire->effective_month_date?->month === $month)
            ->sortBy(fn (Hire $hire) => $hire->effective_month_date)
            ->values();

        $salary = DriverSalaryCalculator::calculate($driver, $year, $month);

        $transferredTotal = round((float) DriverDepositTransfer::query()
            ->where('driver_id', $driver->id)
            ->where('year', $year)
            ->where('month', $month)
            ->sum('amount'), 2);

        $filename = Str::slug($driver->name).'-hires-'.$year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.csv';

        return HireCsvExport::stream($hires, $filename, [
            'salary_payable' => round((float) $salary['net_salary_payable'], 2),
            'transferred_total' => $transferredTotal,
            'vehicle_maintenance_total' => round((float) $salary['vehicle_maintenance_total'], 2),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        unset($data['driver_id_softcopy'], $data['tourism_board_license']);

        $data['joined_at'] = $data['joined_at'] ?? now()->toDateString();
        $data['seniority_allowance_amount'] = $data['seniority_allowance_amount'] ?? DriverSalaryCalculator::SENIORITY_ALLOWANCE_AMOUNT;

        $plainPassword = $data['password'];
        $data['driver_id_softcopy_path'] = $this->storeFile($request, 'driver_id_softcopy');
        $data['tourism_board_license_path'] = $this->storeFile($request, 'tourism_board_license');

        $driver = DB::transaction(function () use ($data, $plainPassword) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($plainPassword),
            ]);
            $user->syncRoles(['Driver']);

            $data['user_id'] = $user->id;
            $data['password'] = Hash::make($plainPassword);

            return Driver::create($data);
        });

        return redirect()->route('admin.drivers.index')->with('status', "Driver \"{$driver->name}\" was created and registered as a user with the Driver role.");
    }

    public function update(Request $request, Driver $driver): RedirectResponse
    {
        $data = $this->validated($request, $driver);
        unset($data['driver_id_softcopy'], $data['tourism_board_license']);

        // The column disallows null — if the field was cleared rather than
        // given a new value, keep whatever this driver already had.
        $data['seniority_allowance_amount'] = $data['seniority_allowance_amount'] ?? $driver->seniority_allowance_amount;

        $plainPassword = $data['password'] ?? null;
        unset($data['password']);

        if ($path = $this->storeFile($request, 'driver_id_softcopy')) {
            $this->deleteFile($driver->driver_id_softcopy_path);
            $data['driver_id_softcopy_path'] = $path;
        }

        if ($path = $this->storeFile($request, 'tourism_board_license')) {
            $this->deleteFile($driver->tourism_board_license_path);
            $data['tourism_board_license_path'] = $path;
        }

        DB::transaction(function () use ($data, $plainPassword, $driver) {
            if ($plainPassword) {
                $data['password'] = Hash::make($plainPassword);
            }

            $user = $driver->user;

            if ($user) {
                $user->update([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    ...($plainPassword ? ['password' => Hash::make($plainPassword)] : []),
                ]);
                $user->syncRoles(['Driver']);
            } else {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => Hash::make($plainPassword ?? Str::random(24)),
                ]);
                $user->syncRoles(['Driver']);
                $data['user_id'] = $user->id;
            }

            $driver->update($data);
        });

        return redirect()->route('admin.drivers.index')->with('status', "Driver \"{$driver->name}\" was updated.");
    }

    public function destroy(Driver $driver): RedirectResponse
    {
        DB::transaction(function () use ($driver) {
            $this->deleteFile($driver->driver_id_softcopy_path);
            $this->deleteFile($driver->tourism_board_license_path);

            $driver->user?->delete();
            $driver->delete();
        });

        return redirect()->route('admin.drivers.index')->with('status', "Driver \"{$driver->name}\" was deleted.");
    }

    private function validated(Request $request, ?Driver $driver = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'license' => ['required', 'string', 'max:255'],
            'driver_id_softcopy' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'contact_number' => ['required', 'string', 'max:30'],
            'additional_phone_number' => ['nullable', 'string', 'max:30'],
            'tourism_board_license' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('drivers', 'email')->ignore($driver?->id),
                Rule::unique('users', 'email')->ignore($driver?->user_id),
            ],
            'joined_at' => ['nullable', 'date'],
            'seniority_allowance_amount' => ['nullable', 'numeric', 'min:0'],
            'password' => [$driver ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ]);
    }

    private function storeFile(Request $request, string $field): ?string
    {
        if (! $request->hasFile($field)) {
            return null;
        }

        return $request->file($field)->store('drivers', 'public');
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
