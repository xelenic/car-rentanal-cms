<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\DriverDepositTransfer;
use App\Models\Hire;
use App\Models\HireExpense;
use App\Models\SalaryAdvanceRequest;
use App\Models\Vehicle;
use App\Models\VehicleLeasingSettlement;
use App\Models\VehicleMaintenanceRecord;
use App\Services\DriverSalaryCalculator;
use App\Services\ProfitCalculator;
use App\Support\SelectedPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** How many trailing months (including the current one) the trend chart covers. */
    private const TREND_MONTHS = 6;

    public function index(Request $request): View
    {
        // Defaults to the navbar's own period switcher (see SelectedPeriod)
        // rather than always "this month" — every figure below, and the
        // trend's trailing months, follow from whichever month this is.
        $year = $request->filled('year') ? $request->integer('year') : SelectedPeriod::year();
        $month = $request->filled('month') ? $request->integer('month') : SelectedPeriod::month();
        $now = Carbon::create($year, $month, 1);

        $current = $this->metricsFor($now);
        $previous = $this->metricsFor($now->copy()->subMonthNoOverflow());

        $summary = [
            'our_hire_value_total' => $current['our_hire_value_total'],
            'salary_total' => $current['salary_total'],
            'commission_total' => $current['commission_total'],
            'hire_full_value_total' => $current['hire_full_value_total'],
            'expenses_total' => $current['expenses_total'],
            'profit_total' => $current['profit_total'],
            'credit_hire_value_total' => $current['credit_hire_value_total'],
            'credit_hire_paid_total' => $current['credit_hire_paid_total'],
            'credit_hire_pending_total' => $current['credit_hire_pending_total'],
        ];

        $deltas = [
            'our_hire_value_total' => $this->percentDelta($current['our_hire_value_total'], $previous['our_hire_value_total']),
            'salary_total' => $this->percentDelta($current['salary_total'], $previous['salary_total']),
            'commission_total' => $this->percentDelta($current['commission_total'], $previous['commission_total']),
            'hire_full_value_total' => $this->percentDelta($current['hire_full_value_total'], $previous['hire_full_value_total']),
            'expenses_total' => $this->percentDelta($current['expenses_total'], $previous['expenses_total']),
            'profit_total' => $this->percentDelta($current['profit_total'], $previous['profit_total']),
            'credit_hire_value_total' => $this->percentDelta($current['credit_hire_value_total'], $previous['credit_hire_value_total']),
        ];

        $trend = collect(range(self::TREND_MONTHS - 1, 0))
            ->map(function (int $monthsAgo) use ($now) {
                $date = $now->copy()->subMonthsNoOverflow($monthsAgo);

                return array_merge(['label' => $date->format('M Y')], $this->metricsFor($date));
            })
            ->values();

        return view('admin.dashboard', [
            'summary' => $summary,
            'deltas' => $deltas,
            'trend' => $trend,
            'periodLabel' => $now->format('F Y'),
            'secondary' => $this->secondaryMetricsFor($now),
            'profitBreakdown' => $this->profitBreakdownFor($now),
            'vehicleCards' => $this->vehicleCardsFor($now),
            'driverDeposits' => $this->driverDepositsFor($now),
            'selectedYear' => $year,
            'selectedMonth' => $month,
        ]);
    }

    /**
     * This month's deposited amount (bank-slip transfers already recorded)
     * for every driver, richest depositor first — the dashboard's own
     * right-hand "who's deposited how much" panel. Zero for anyone who
     * hasn't transferred anything yet this month.
     *
     * @return array<int, array{driver: Driver, amount: float}>
     */
    private function driverDepositsFor(Carbon $date): array
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        $deposited = DriverDepositTransfer::query()
            ->where('year', $year)
            ->where('month', $month)
            ->selectRaw('driver_id, SUM(amount) as total')
            ->groupBy('driver_id')
            ->pluck('total', 'driver_id');

        return Driver::orderBy('name')->get()
            ->map(fn (Driver $driver) => [
                'driver' => $driver,
                'amount' => round((float) ($deposited->get($driver->id) ?? 0), 2),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * The same summary figures as the page's main cards, one set per
     * vehicle — so an admin can see at a glance which vehicles are actually
     * earning this month. Salary here is the 20% cut on this vehicle's own
     * hires (the same linear formula as the fleet-wide total, just scoped
     * down — see DriverSalaryCalculator::calculateForVehicle), not a literal
     * payment to the vehicle.
     */
    private function vehicleCardsFor(Carbon $date): array
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        return Vehicle::all()->map(function (Vehicle $vehicle) use ($year, $month) {
            $data = DriverSalaryCalculator::calculateForVehicle($vehicle, $year, $month);
            $leasingInstallmentTotal = ProfitCalculator::leasingInstallmentTotalForVehicle($vehicle, $year, $month);
            $repairCostTotal = ProfitCalculator::repairCostTotalForVehicle($vehicle, $year, $month);
            $creditHireBreakdown = Hire::creditBreakdownFor($year, $month, vehicleId: $vehicle->id);
            $commissionTotal = round($data['hire_full_value_total'] - $data['our_hire_value_total'], 2);
            $profitTotal = ProfitCalculator::profitFrom($data, $leasingInstallmentTotal, $repairCostTotal);

            return [
                'vehicle' => $vehicle,
                'hire_full_value_total' => $data['hire_full_value_total'],
                'our_hire_value_total' => $data['our_hire_value_total'],
                'commission_total' => $commissionTotal,
                'expenses_total' => $data['expenses_total'],
                'salary_total' => $data['salary'],
                'leasing_installment_total' => $leasingInstallmentTotal,
                'maintenance_cost_total' => $repairCostTotal,
                'profit_total' => $profitTotal,
                'credit_hire_value_total' => $data['hire_full_value_by_payment_type']['credit'] ?? 0.0,
                'credit_hire_paid_total' => $creditHireBreakdown['paid'],
                'credit_hire_pending_total' => $creditHireBreakdown['pending'],
                'metric_modals' => $this->vehicleMetricModalsFor(
                    $vehicle, $data, $leasingInstallmentTotal, $repairCostTotal,
                    $creditHireBreakdown, $commissionTotal, $profitTotal, $year, $month
                ),
            ];
        })->values()->all();
    }

    /**
     * The "full calculation" breakdown behind each of this vehicle's own
     * metric tiles in the Vehicle Cards section — rendered into the single
     * shared modal-vehicle-metric-breakdown modal via JavaScript when a
     * tile is clicked, since a modal per vehicle per metric wouldn't scale
     * with a larger fleet. Every value here is already formatted
     * ("Rs. X.XX"), so the view's JS can render it verbatim with no further
     * number handling of its own.
     *
     * @param  array<string, mixed>  $data  from DriverSalaryCalculator::calculateForVehicle()
     * @param  array{paid: float, pending: float}  $creditHireBreakdown
     * @return array<string, array{rows: array<int, array{label: string, value: string, labelClass?: string, valueClass?: string}>, total: array{label: string, value: string}, note: string}>
     */
    private function vehicleMetricModalsFor(
        Vehicle $vehicle,
        array $data,
        float $leasingInstallmentTotal,
        float $repairCostTotal,
        array $creditHireBreakdown,
        float $commissionTotal,
        float $profitTotal,
        int $year,
        int $month
    ): array {
        $money = fn (float $amount) => 'Rs. '.number_format(abs($amount), 2);
        $signed = fn (float $amount) => ($amount < 0 ? '-' : '').$money($amount);

        $maintenanceRecords = $vehicle->maintenanceRecords()
            ->whereYear('recorded_at', $year)
            ->whereMonth('recorded_at', $month)
            ->orderByDesc('recorded_at')
            ->get();

        $leasingSettlements = VehicleLeasingSettlement::query()
            ->whereIn('leasing_id', $vehicle->leasings()->pluck('id'))
            ->where('year', $year)
            ->where('month', $month)
            ->with('leasing')
            ->get();

        return [
            'hire_value' => [
                'rows' => [
                    ['label' => 'Our Hire Value', 'value' => $money($data['our_hire_value_total'])],
                    ['label' => 'Total Commission', 'value' => $money($commissionTotal)],
                ],
                'total' => ['label' => 'Total Hire Value', 'value' => $signed($data['hire_full_value_total'])],
                'note' => 'Our Hire Value ('.$money($data['our_hire_value_total']).') + Commission ('.$money($commissionTotal).') = '.$signed($data['hire_full_value_total']).' — the full amount charged to customers on this vehicle this month.',
            ],
            'our_value' => [
                'rows' => [
                    ['label' => 'Total Hire Value', 'value' => $money($data['hire_full_value_total'])],
                    ['label' => 'Less: Total Commission', 'value' => '-'.$money($commissionTotal), 'valueClass' => 'text-danger'],
                ],
                'total' => ['label' => 'Our Hire Value', 'value' => $signed($data['our_hire_value_total'])],
                'note' => 'Total Hire Value ('.$money($data['hire_full_value_total']).') − Commission ('.$money($commissionTotal).') = '.$signed($data['our_hire_value_total']).'.',
            ],
            'commission' => [
                'rows' => [
                    ['label' => 'Total Hire Value', 'value' => $money($data['hire_full_value_total'])],
                    ['label' => 'Less: Our Hire Value', 'value' => '-'.$money($data['our_hire_value_total']), 'valueClass' => 'text-danger'],
                ],
                'total' => ['label' => 'Total Commission', 'value' => $signed($commissionTotal)],
                'note' => 'Total Hire Value ('.$money($data['hire_full_value_total']).') − Our Hire Value ('.$money($data['our_hire_value_total']).') = '.$signed($commissionTotal).'.',
            ],
            'credit_hire' => [
                'rows' => [
                    ['label' => 'Paid', 'value' => $money($creditHireBreakdown['paid']), 'labelClass' => 'text-success', 'valueClass' => 'text-success fw-semibold'],
                    ['label' => 'Pending', 'value' => $money($creditHireBreakdown['pending']), 'labelClass' => 'text-danger', 'valueClass' => 'text-danger fw-semibold'],
                ],
                'total' => ['label' => 'Credit Hire', 'value' => $money($creditHireBreakdown['paid'] + $creditHireBreakdown['pending'])],
                'note' => 'Every hire on this vehicle paid on credit this month. Paid ('.$money($creditHireBreakdown['paid']).') has already been settled via a recorded payment; Pending ('.$money($creditHireBreakdown['pending']).") hasn't yet.",
            ],
            'expenses' => [
                'rows' => collect($data['expenses_by_category'])
                    ->filter(fn ($amount) => $amount > 0)
                    ->map(fn ($amount, $category) => [
                        'label' => HireExpense::CATEGORIES[$category] ?? ucfirst($category),
                        'value' => $money($amount),
                    ])
                    ->values()
                    ->all(),
                'total' => ['label' => 'Expenses', 'value' => $signed($data['expenses_total'])],
                'note' => "Fuel, highway, food, room, and parking expenses logged against this vehicle's hires this month — the categories that count against driver salary.",
            ],
            'leasing' => [
                'rows' => $leasingSettlements->map(fn (VehicleLeasingSettlement $settlement) => [
                    'label' => ($settlement->leasing?->company ?? 'Leasing').' settlement',
                    'value' => $money((float) $settlement->amount),
                ])->values()->all(),
                'total' => ['label' => 'Leasing', 'value' => $signed($leasingInstallmentTotal)],
                'note' => $leasingSettlements->isEmpty()
                    ? 'No leasing or loan settlements recorded against this vehicle this month.'
                    : "This vehicle's own leasing/loan settlements actually paid this month.",
            ],
            'maintenance' => [
                'rows' => $maintenanceRecords->map(fn (VehicleMaintenanceRecord $record) => [
                    'label' => $record->type_label.' — '.$record->recorded_at->format('M j'),
                    'value' => $money((float) $record->cost),
                ])->values()->all(),
                'total' => ['label' => 'Maintain Cost', 'value' => $signed($repairCostTotal)],
                'note' => $maintenanceRecords->isEmpty()
                    ? 'No service, repair, parts, revenue license, or insurance costs recorded against this vehicle this month.'
                    : 'Every service, repair, parts, revenue license, and insurance cost recorded against this vehicle this month.',
            ],
            'profit' => [
                'rows' => [
                    ['label' => 'Our Hire Value', 'value' => $money($data['our_hire_value_total'])],
                    ['label' => 'Less: Expenses', 'value' => '-'.$money($data['expenses_total']), 'valueClass' => 'text-danger'],
                    ['label' => 'Net Before Salary', 'value' => $money($data['net_before_salary']), 'labelClass' => 'fw-semibold', 'valueClass' => 'fw-semibold'],
                    ['label' => 'Less: Salary ('.$data['salary_percentage'].'%)', 'value' => '-'.$money($data['salary']), 'valueClass' => 'text-danger'],
                    ['label' => 'Less: Leasing', 'value' => '-'.$money($leasingInstallmentTotal), 'valueClass' => 'text-danger'],
                    ['label' => 'Less: Maintain Cost', 'value' => '-'.$money($repairCostTotal), 'valueClass' => 'text-danger'],
                ],
                'total' => ['label' => 'Monthly Profit', 'value' => $signed($profitTotal)],
                'note' => 'Our Hire Value ('.$money($data['our_hire_value_total']).') − Expenses ('.$money($data['expenses_total']).') − Salary ('.$money($data['salary']).') − Leasing ('.$money($leasingInstallmentTotal).') − Maintain Cost ('.$money($repairCostTotal).') = '.$signed($profitTotal).'.',
            ],
        ];
    }

    /**
     * The full working behind this month's Total Profit figure, for the
     * "why is it this number" breakdown on the dashboard's Profit card.
     */
    private function profitBreakdownFor(Carbon $date): array
    {
        return ProfitCalculator::breakdownFor((int) $date->format('Y'), (int) $date->format('n'));
    }

    /**
     * The smaller, secondary stat row — current month only, no trend/delta.
     */
    private function secondaryMetricsFor(Carbon $date): array
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        $repairCostTotal = ProfitCalculator::repairCostTotalFor($year, $month);

        // Same total as above, broken down by vehicle — for the Repair Cost
        // card's own "full calculation" modal.
        $repairCostByVehicle = Vehicle::all()
            ->map(fn (Vehicle $vehicle) => [
                'vehicle' => $vehicle,
                'amount' => ProfitCalculator::repairCostTotalForVehicle($vehicle, $year, $month),
            ])
            ->filter(fn ($row) => $row['amount'] > 0)
            ->sortByDesc('amount')
            ->values()
            ->all();

        // "Average Day Hire Rate": the average hire_full_value among this
        // month's Day Tour hires specifically (Hire::TOUR_TYPES['day_tour']).
        $dayTourHires = Hire::query()
            ->counted()
            ->inMonth($year, $month)
            ->where('tour_type', 'day_tour')
            ->get(['hire_full_value']);
        $dayTourHireCount = $dayTourHires->count();
        $dayTourHireValueTotal = round((float) $dayTourHires->sum('hire_full_value'), 2);
        $avgDayHireRate = $dayTourHires->isNotEmpty()
            ? round((float) $dayTourHires->avg('hire_full_value'), 2)
            : 0.0;

        // Advances actually approved (given out) this month — not the
        // deductions recovering them, which already feed net_salary_payable.
        $salaryAdvanceRequests = SalaryAdvanceRequest::query()
            ->where('status', 'approved')
            ->whereYear('reviewed_at', $year)
            ->whereMonth('reviewed_at', $month)
            ->with('driver')
            ->get();
        $salaryAdvancedTotal = round((float) $salaryAdvanceRequests->sum('amount'), 2);
        $salaryAdvancedByDriver = $salaryAdvanceRequests
            ->groupBy('driver.name')
            ->map(fn ($group) => round((float) $group->sum('amount'), 2))
            ->sortDesc()
            ->all();

        $creditHiresCount = Hire::query()
            ->counted()
            ->inMonth($year, $month)
            ->where('payment_type', 'credit')
            ->count();

        $cashHiresCount = Hire::query()
            ->counted()
            ->inMonth($year, $month)
            ->where('payment_type', 'cash')
            ->count();

        // Total outstanding deposit balance across all drivers this month —
        // each driver's shortfall clamped at 0 before summing (mirrors the
        // per-driver "Balance" on the Drivers page exactly), so one driver
        // being ahead never offsets another driver still owing.
        $pendingDepositByDriver = Driver::orderBy('name')->get()
            ->map(function (Driver $driver) use ($year, $month) {
                $salary = DriverSalaryCalculator::calculate($driver, $year, $month);
                $transferred = (float) DriverDepositTransfer::query()
                    ->where('driver_id', $driver->id)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->sum('amount');

                return [
                    'driver' => $driver,
                    'amount' => round(max($salary['deposit_amount'] - $transferred, 0.0), 2),
                ];
            })
            ->filter(fn ($row) => $row['amount'] > 0)
            ->sortByDesc('amount')
            ->values()
            ->all();
        $pendingDepositTotal = collect($pendingDepositByDriver)->sum('amount');

        return [
            'repair_cost_total' => $repairCostTotal,
            'repair_cost_by_vehicle' => $repairCostByVehicle,
            'avg_day_hire_rate' => $avgDayHireRate,
            'day_tour_hire_count' => $dayTourHireCount,
            'day_tour_hire_value_total' => $dayTourHireValueTotal,
            'salary_advanced_total' => $salaryAdvancedTotal,
            'salary_advanced_by_driver' => $salaryAdvancedByDriver,
            'credit_hires_count' => $creditHiresCount,
            'cash_hires_count' => $cashHiresCount,
            'pending_deposit_total' => round($pendingDepositTotal, 2),
            'pending_deposit_by_driver' => $pendingDepositByDriver,
        ];
    }

    /**
     * The dashboard metrics for the month containing $date:
     * - our_hire_value_total: what's recorded internally per hire (feeds driver salary).
     * - salary_total: the 20% driver cut across all drivers (DriverSalaryCalculator).
     * - commission_total: the company's margin per hire — hire_full_value - our_hire_value
     *   (mirrors Hire::getCommissionAttribute(), summed across the month).
     * - hire_full_value_total: the full amount charged to customers.
     * - expenses_total: deductible hire expenses (fuel, highway, food, room,
     *   parking) across the month — see DriverSalaryCalculator::DEDUCTIBLE_CATEGORIES.
     * - profit_total: our_hire_value_total, minus expenses, minus the driver salary
     *   paid out of it, minus that month's leasing/loan settlements and vehicle
     *   repair costs — Our Hire Value's net_before_salary minus salary minus
     *   those two (mirrors the Drivers page's "My Profit" card, plus the
     *   fleet-financing costs it doesn't need to know about).
     * - credit_hire_value_total: full value of hires paid on credit (payment_type
     *   "credit") this month — cash still owed to the company, not yet collected.
     * - credit_hire_paid_total / credit_hire_pending_total: that same credit-hire
     *   value split by whether it's since been settled via a HirePayment (see
     *   Hire::paid_amount/balance_remaining) — paid + pending always sums back
     *   to credit_hire_value_total.
     */
    private function metricsFor(Carbon $date): array
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        $data = DriverSalaryCalculator::calculateForAllDrivers($year, $month);
        $creditHireBreakdown = Hire::creditBreakdownFor($year, $month);

        return [
            'our_hire_value_total' => $data['our_hire_value_total'],
            'salary_total' => $data['salary'],
            'commission_total' => round($data['hire_full_value_total'] - $data['our_hire_value_total'], 2),
            'hire_full_value_total' => $data['hire_full_value_total'],
            'expenses_total' => $data['expenses_total'],
            'profit_total' => ProfitCalculator::profitFrom(
                $data,
                ProfitCalculator::leasingInstallmentTotalFor($year, $month),
                ProfitCalculator::repairCostTotalFor($year, $month),
            ),
            'credit_hire_value_total' => $data['hire_full_value_by_payment_type']['credit'] ?? 0.0,
            'credit_hire_paid_total' => $creditHireBreakdown['paid'],
            'credit_hire_pending_total' => $creditHireBreakdown['pending'],
        ];
    }

    /**
     * Percent change vs. the previous month. Null means "not computable"
     * (previous was zero but current isn't) — the view renders that as "New".
     */
    private function percentDelta(float $current, float $previous): ?float
    {
        if (abs($previous) < 0.005) {
            return abs($current) < 0.005 ? 0.0 : null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }
}
