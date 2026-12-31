<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\DriverDepositTransfer;
use App\Models\Hire;
use App\Models\SalaryAdvanceRequest;
use App\Models\Vehicle;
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
            $creditHireBreakdown = $this->creditHireBreakdownFor($year, $month, vehicleId: $vehicle->id);

            return [
                'vehicle' => $vehicle,
                'hire_full_value_total' => $data['hire_full_value_total'],
                'our_hire_value_total' => $data['our_hire_value_total'],
                'commission_total' => round($data['hire_full_value_total'] - $data['our_hire_value_total'], 2),
                'expenses_total' => $data['expenses_total'],
                'salary_total' => $data['salary'],
                'leasing_installment_total' => $leasingInstallmentTotal,
                'maintenance_cost_total' => $repairCostTotal,
                'profit_total' => ProfitCalculator::profitFrom($data, $leasingInstallmentTotal, $repairCostTotal),
                'credit_hire_value_total' => $data['hire_full_value_by_payment_type']['credit'] ?? 0.0,
                'credit_hire_paid_total' => $creditHireBreakdown['paid'],
                'credit_hire_pending_total' => $creditHireBreakdown['pending'],
            ];
        })->values()->all();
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

        // "Average Day Hire Rate": the average hire_full_value among this
        // month's Day Tour hires specifically (Hire::TOUR_TYPES['day_tour']).
        $dayTourHires = Hire::query()
            ->counted()
            ->inMonth($year, $month)
            ->where('tour_type', 'day_tour')
            ->get(['hire_full_value']);
        $avgDayHireRate = $dayTourHires->isNotEmpty()
            ? round((float) $dayTourHires->avg('hire_full_value'), 2)
            : 0.0;

        // Advances actually approved (given out) this month — not the
        // deductions recovering them, which already feed net_salary_payable.
        $salaryAdvancedTotal = round((float) SalaryAdvanceRequest::query()
            ->where('status', 'approved')
            ->whereYear('reviewed_at', $year)
            ->whereMonth('reviewed_at', $month)
            ->sum('amount'), 2);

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
        $pendingDepositTotal = Driver::all()->sum(function (Driver $driver) use ($year, $month) {
            $salary = DriverSalaryCalculator::calculate($driver, $year, $month);
            $transferred = (float) DriverDepositTransfer::query()
                ->where('driver_id', $driver->id)
                ->where('year', $year)
                ->where('month', $month)
                ->sum('amount');

            return max($salary['deposit_amount'] - $transferred, 0.0);
        });

        return [
            'repair_cost_total' => $repairCostTotal,
            'avg_day_hire_rate' => $avgDayHireRate,
            'salary_advanced_total' => $salaryAdvancedTotal,
            'credit_hires_count' => $creditHiresCount,
            'cash_hires_count' => $cashHiresCount,
            'pending_deposit_total' => round($pendingDepositTotal, 2),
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
        $creditHireBreakdown = $this->creditHireBreakdownFor($year, $month);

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
     * This month's credit hires (payment_type "credit"), split into how much
     * has actually been settled via a HirePayment vs. how much is still
     * outstanding — see Hire::paid_amount/balance_remaining, the same figures
     * behind the Hires page's "Claim Payment" vs. "Fully Paid" badge. Pass
     * $vehicleId to scope it down to one vehicle's own card.
     *
     * @return array{paid: float, pending: float}
     */
    private function creditHireBreakdownFor(int $year, int $month, ?int $vehicleId = null): array
    {
        $creditHires = Hire::query()
            ->counted()
            ->inMonth($year, $month)
            ->where('payment_type', 'credit')
            ->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->with('payments')
            ->get(['id', 'hire_full_value']);

        return [
            'paid' => round((float) $creditHires->sum('paid_amount'), 2),
            'pending' => round((float) $creditHires->sum('balance_remaining'), 2),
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
