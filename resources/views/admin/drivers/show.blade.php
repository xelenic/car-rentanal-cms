@extends('layouts.admin')

@section('title', $driver->name)
@section('subtitle', 'Driver history, earnings, and payroll.')

@section('actions')
    <a href="{{ route('admin.drivers.index') }}" class="btn btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back to Drivers
    </a>
@endsection

@section('content')
    <div class="card border-0 mb-2">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <x-avatar :name="$driver->name" :size="48" />
            <div class="flex-grow-1">
                <div class="d-flex align-items-center gap-2">
                    <span class="fs-5 fw-bold">{{ $driver->name }}</span>
                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis">{{ $driver->license }}</span>
                </div>
                <div class="text-muted" style="font-size: .8rem;">
                    {{ $driver->contact_number }}
                    @if ($driver->additional_phone_number)
                        &middot; {{ $driver->additional_phone_number }}
                    @endif
                    &middot; {{ $driver->email }}
                </div>
            </div>
        </div>
    </div>

    @php
        // The month's own summary cards — whatever month the navbar's period
        // switcher (or this page's own year/month dropdowns) picked.
        $summaryCards = [
            [
                'label' => 'Total Full Hire Value', 'value' => $periodSummary['hire_full_value_total'],
                'icon' => 'cash-coin', 'bg' => '#fef6e7', 'fg' => '#eda100',
                'caption' => $periodSummary['hire_count'].' '.\Illuminate\Support\Str::plural('hire', $periodSummary['hire_count']),
                'modal' => 'modal-driver-full-value',
            ],
            [
                'label' => 'Our Hire Value', 'value' => $periodSummary['our_hire_value_total'],
                'icon' => 'building', 'bg' => '#eff6ff', 'fg' => '#2563eb',
                'caption' => 'Full value less commission',
                'modal' => 'modal-driver-our-value',
            ],
            [
                'label' => 'Total Commission', 'value' => $periodSummary['commission_total'],
                'icon' => 'graph-up-arrow', 'bg' => '#eafbf3', 'fg' => '#1baf7a',
                'caption' => null,
                'modal' => 'modal-driver-commission',
            ],
            [
                'label' => 'Credit Hires', 'value' => $periodSummary['credit_hire_value_total'],
                'icon' => 'credit-card', 'bg' => '#eef2ff', 'fg' => '#4f46e5',
                'caption' => null,
                'breakdown' => [
                    'paid' => 'Paid Rs. '.number_format($periodSummary['credit_hire_paid_total'], 2),
                    'pending' => 'Pending Rs. '.number_format($periodSummary['credit_hire_pending_total'], 2),
                ],
                'modal' => 'modal-driver-credit-hires',
            ],
            [
                'label' => 'Total Expenses', 'value' => $periodSummary['expenses_total'],
                'icon' => 'receipt', 'bg' => '#fdeee7', 'fg' => '#c95a26',
                'caption' => $periodSummary['expense_count'].' '.\Illuminate\Support\Str::plural('expense', $periodSummary['expense_count']).' logged',
                'modal' => 'modal-driver-expenses',
            ],
            [
                'label' => 'Driver Salary', 'value' => $periodSummary['salary_payable'],
                'icon' => 'wallet2', 'bg' => '#fdeef3', 'fg' => '#e87ba4',
                'caption' => ['paid' => 'Paid', 'finalized' => 'Finalized · awaiting payment'][$periodPayroll?->status] ?? 'Not finalized yet',
                'modal' => 'modal-driver-salary',
            ],
            [
                'label' => 'Driver Deposit Amount', 'value' => $periodSummary['deposit_amount'],
                'icon' => 'piggy-bank', 'bg' => '#f3effe', 'fg' => '#7c5cdb',
                'caption' => 'Cash collected, less expenses',
                'modal' => 'modal-driver-deposit',
            ],
            [
                'label' => 'To Be Deposited', 'value' => $periodSummary['to_be_deposited'],
                'icon' => 'hourglass-split', 'bg' => '#e7f7f9', 'fg' => '#1597a8',
                'caption' => $periodSummary['deposit_transferred_total'] > 0
                    ? 'Rs. '.number_format($periodSummary['deposit_transferred_total'], 2).' already transferred'
                    : 'Nothing transferred yet',
                'modal' => 'modal-driver-to-be-deposited',
            ],
        ];

        // Every expense this driver logged this period, by category — the
        // Total Expenses card's own full breakdown. Not the same set as
        // DriverSalaryCalculator's expenses_by_category (which only covers
        // the 5 categories that count against salary): this one covers
        // every category, including the ones that count against neither
        // salary nor deposit.
        $expensesByCategoryAll = $periodExpenses->groupBy('category')
            ->map(fn ($group) => round((float) $group->sum('amount'), 2))
            ->sortBy(fn ($amount, $category) => array_search($category, array_keys(\App\Models\HireExpense::CATEGORIES)));
    @endphp

    <div class="d-flex align-items-center gap-1 text-muted mb-1" style="font-size: .8rem;">
        <i class="bi bi-calendar3"></i>
        <span id="driver-summary-period">Summary &middot; {{ $periodLabel }}</span>
    </div>

    <div class="row g-2 mb-2" id="driver-summary-cards">
        @foreach ($summaryCards as $card)
            {{-- Four hire figures across, then the four salary/deposit ones. --}}
            <div class="col-6 col-lg-3">
                <div class="card border-0 h-100 {{ isset($card['modal']) ? 'driver-stat-card-clickable' : '' }}"
                    @if (isset($card['modal'])) role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#{{ $card['modal'] }}" @endif>
                    <div class="card-body driver-stat-card-body">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <div class="stat-icon driver-stat-icon" style="background: {{ $card['bg'] }}; color: {{ $card['fg'] }};">
                                <i class="bi bi-{{ $card['icon'] }}"></i>
                            </div>
                            <div class="text-muted driver-stat-label text-truncate">
                                {{ $card['label'] }}
                                @isset($card['modal'])
                                    <i class="bi bi-info-circle ms-1" title="Click for the full calculation"></i>
                                @endisset
                            </div>
                        </div>
                        <div class="driver-stat-value fw-bold {{ $card['value'] < 0 ? 'text-danger' : '' }}">
                            {{ $card['value'] < 0 ? '-' : '' }}Rs. {{ number_format(abs($card['value']), 2) }}
                        </div>
                        @isset($card['breakdown'])
                            <div class="driver-stat-caption">
                                <div class="text-success text-truncate">{{ $card['breakdown']['paid'] }}</div>
                                <div class="text-danger text-truncate">{{ $card['breakdown']['pending'] }}</div>
                            </div>
                        @else
                            <div class="text-muted driver-stat-caption text-truncate">{{ $card['caption'] }}</div>
                        @endisset
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @push('styles')
        <style>
            .driver-stat-card-clickable { cursor: pointer; }
        </style>
    @endpush

    <x-modal id="modal-driver-full-value" title="Total Full Hire Value — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Our Hire Value</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">+ Total Commission</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['commission_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Total Full Hire Value</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }}</span>
            </div>
            <div class="text-muted mt-1" style="font-size: .72rem;">
                The full amount charged to the customer across {{ $periodSummary['hire_count'] }}
                {{ \Illuminate\Support\Str::plural('hire', $periodSummary['hire_count']) }} this month (cancelled hires earned nothing, so they're left out).
                Our Hire Value (Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }})
                + Commission (Rs. {{ number_format($periodSummary['commission_total'], 2) }})
                = Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }}.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-our-value" title="Our Hire Value — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Total Full Hire Value</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">− Total Commission</span>
                <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSummary['commission_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Our Hire Value</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }}</span>
            </div>
            <div class="text-muted mt-1" style="font-size: .72rem;">
                What's recorded internally per hire, net of the company's own commission — this is what feeds the
                driver's salary calculation below, not the full amount the customer was charged.
                Total Full Hire Value (Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }})
                − Commission (Rs. {{ number_format($periodSummary['commission_total'], 2) }})
                = Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }}.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-commission" title="Total Commission — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Total Full Hire Value</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">− Our Hire Value</span>
                <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Total Commission</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSummary['commission_total'], 2) }}</span>
            </div>
            <div class="text-muted mt-1" style="font-size: .72rem;">
                The company's own margin on each hire this month.
                Total Full Hire Value (Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }})
                − Our Hire Value (Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }})
                = Rs. {{ number_format($periodSummary['commission_total'], 2) }}.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-credit-hires" title="Credit Hires — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Paid — settled via a Claim Payment</span>
                <span class="text-success fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['credit_hire_paid_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">+ Pending — not yet settled</span>
                <span class="text-danger fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['credit_hire_pending_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Credit Hires</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSummary['credit_hire_value_total'], 2) }}</span>
            </div>
            <div class="text-muted mt-1" style="font-size: .72rem;">
                The full value of this driver's hires paid on credit this month (payment type "credit") — cash the
                company hasn't collected yet, as opposed to a cash hire which is assumed collected on the spot.
                Paid (Rs. {{ number_format($periodSummary['credit_hire_paid_total'], 2) }})
                + Pending (Rs. {{ number_format($periodSummary['credit_hire_pending_total'], 2) }})
                = Rs. {{ number_format($periodSummary['credit_hire_value_total'], 2) }}.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-expenses" title="Total Expenses — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            @foreach ($expensesByCategoryAll as $category => $amount)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">{{ \App\Models\HireExpense::CATEGORIES[$category] ?? ucfirst($category) }}</span>
                    <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($amount, 2) }}</span>
                </div>
            @endforeach
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Total Expenses</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSummary['expenses_total'], 2) }}</span>
            </div>
            <div class="text-muted mt-1" style="font-size: .72rem;">
                Every expense this driver logged this month ({{ $periodSummary['expense_count'] }}
                {{ \Illuminate\Support\Str::plural('expense', $periodSummary['expense_count']) }}), across every category, whether tied to a hire
                or logged on its own. Not every category shown here reduces the same thing: some count against the
                driver's salary below (see the Driver Salary card), and the rest don't touch salary but still count
                against the Driver Deposit Amount instead, the same as vehicle maintenance costs do.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-salary" title="Driver Salary — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Our Hire Value</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($salaryBreakdown['our_hire_value_total'], 2) }}</span>
            </div>

            <div class="border-top pt-2">
                @if ($salaryBreakdown['source'] === 'live')
                    <div class="text-muted mb-1" style="font-size: .78rem;">Less: Expenses (count against salary)</div>
                    @foreach ($periodSalary['expenses_by_category'] as $category => $amount)
                        @if ($amount > 0)
                            <div class="d-flex align-items-center justify-content-between ps-2 mb-1">
                                <span class="text-muted" style="font-size: .8rem;">{{ \App\Models\HireExpense::CATEGORIES[$category] ?? ucfirst($category) }}</span>
                                <span class="text-danger" style="font-size: .8rem;">-Rs. {{ number_format($amount, 2) }}</span>
                            </div>
                        @endif
                    @endforeach
                    <div class="d-flex align-items-center justify-content-between ps-2">
                        <span class="text-muted fw-semibold" style="font-size: .8rem;">Total</span>
                        <span class="text-danger fw-semibold" style="font-size: .8rem;">-Rs. {{ number_format($salaryBreakdown['expenses_total'], 2) }}</span>
                    </div>
                @else
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="text-muted" style="font-size: .8rem;">Less: Expenses</span>
                        <span class="text-danger" style="font-size: .8rem;">-Rs. {{ number_format($salaryBreakdown['expenses_total'], 2) }}</span>
                    </div>
                @endif
            </div>

            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-semibold" style="font-size: .85rem;">Net Before Salary</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($salaryBreakdown['net_before_salary'], 2) }}</span>
            </div>

            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">&times; {{ $salaryBreakdown['salary_percentage'] }}%</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($salaryBreakdown['salary'], 2) }}</span>
            </div>

            @if ($salaryBreakdown['seniority_allowance'] > 0)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">+ Seniority Allowance (12+ months of service)</span>
                    <span class="text-success" style="font-size: .85rem;">+Rs. {{ number_format($salaryBreakdown['seniority_allowance'], 2) }}</span>
                </div>
            @endif

            @if ($salaryBreakdown['advance_deduction_total'] > 0)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">− Salary Advance Deductions</span>
                    <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($salaryBreakdown['advance_deduction_total'], 2) }}</span>
                </div>
            @endif

            @if ($salaryBreakdown['carryover_deduction_total'] > 0)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">− Carried Over From a Previous Month</span>
                    <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($salaryBreakdown['carryover_deduction_total'], 2) }}</span>
                </div>
            @endif

            @if ($salaryBreakdown['arrears_deduction_total'] > 0)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">− Arrears Loan Deductions</span>
                    <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($salaryBreakdown['arrears_deduction_total'], 2) }}</span>
                </div>
            @endif

            <div class="d-flex align-items-center justify-content-between border-top pt-2 mt-1">
                <span class="fw-bold">Net Salary Payable</span>
                <span class="fw-bold text-success" style="font-size: 1.1rem;">Rs. {{ number_format($salaryBreakdown['net_salary_payable'], 2) }}</span>
            </div>

            @if ($periodPayroll)
                <div class="d-flex align-items-center justify-content-between border-top pt-2 mt-1">
                    <span class="fw-bold">Final Amount (after deposit balance, arrears loan, and manual adjustment)</span>
                    <span class="fw-bold {{ (float) $periodPayroll->final_amount < 0 ? 'text-danger' : 'text-success' }}" style="font-size: 1.1rem;">
                        Rs. {{ number_format($periodPayroll->final_amount, 2) }}
                    </span>
                </div>
                <div class="text-muted mt-1" style="font-size: .72rem;">
                    This month's payroll has been {{ $periodPayroll->status }}{{ $periodPayroll->manual_adjustment != 0 ? ' (including a manual adjustment of Rs. '.number_format($periodPayroll->manual_adjustment, 2).($periodPayroll->adjustment_note ? ': "'.$periodPayroll->adjustment_note.'"' : '').')' : '' }} —
                    these are the locked-in figures the card above and the printed salary slip both show, not a live
                    recalculation, even if this driver's hires or expenses have since changed.
                </div>
            @else
                <div class="text-muted mt-1" style="font-size: .72rem;">
                    Not yet finalized — the card shows this live calculation, which will keep moving with this
                    month's hires and expenses until an admin finalizes payroll.
                </div>
            @endif
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-deposit" title="Driver Deposit Amount — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Total Full Hire Value</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['hire_full_value_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">− Credit Hires (not yet collected in cash)</span>
                <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSalary['hire_full_value_by_payment_type']['credit'] ?? 0, 2) }}</span>
            </div>

            <div class="border-top pt-2">
                <div class="text-muted mb-1" style="font-size: .78rem;">Less: Already Paid Out of Pocket by the Driver</div>
                <div class="d-flex align-items-center justify-content-between ps-2 mb-1">
                    <span class="text-muted" style="font-size: .8rem;">Salary-deductible expenses</span>
                    <span class="text-danger" style="font-size: .8rem;">-Rs. {{ number_format($periodSalary['expenses_total'], 2) }}</span>
                </div>
                <div class="d-flex align-items-center justify-content-between ps-2 mb-1">
                    <span class="text-muted" style="font-size: .8rem;">Other logged expenses</span>
                    <span class="text-danger" style="font-size: .8rem;">-Rs. {{ number_format($periodSalary['deposit_only_expense_total'], 2) }}</span>
                </div>
                <div class="d-flex align-items-center justify-content-between ps-2 mb-1">
                    <span class="text-muted" style="font-size: .8rem;">Vehicle Maintenance / Revenue License</span>
                    <span class="text-danger" style="font-size: .8rem;">-Rs. {{ number_format($periodSalary['vehicle_maintenance_total'], 2) }}</span>
                </div>
                <div class="d-flex align-items-center justify-content-between ps-2">
                    <span class="text-muted fw-semibold" style="font-size: .8rem;">Total</span>
                    <span class="text-danger fw-semibold" style="font-size: .8rem;">-Rs. {{ number_format($periodSalary['deposit_deduction_total'], 2) }}</span>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between border-top pt-2 mt-1">
                <span class="fw-bold">Driver Deposit Amount</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSalary['deposit_amount'], 2) }}</span>
            </div>

            <div class="text-muted mt-1" style="font-size: .72rem;">
                Cash the driver is holding that should be handed over to the company: every hire they collected in
                cash, minus whatever they already spent of their own pocket on fuel, tolls, meals, parking, other
                costs, or vehicle upkeep this month.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-driver-to-be-deposited" title="To Be Deposited — Full Calculation ({{ $periodLabel }})">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">Driver Deposit Amount</span>
                <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['deposit_amount'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
                <span style="font-size: .85rem;">− Already Transferred (bank-slip deposits this month)</span>
                <span class="text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSummary['deposit_transferred_total'], 2) }}</span>
            </div>
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">To Be Deposited</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($periodSummary['to_be_deposited'], 2) }}</span>
            </div>
            <div class="text-muted mt-1" style="font-size: .72rem;">
                What's still owed after this month's bank-slip transfers, floored at 0 — a driver who's transferred
                more than they owed just has nothing left to deposit, rather than a negative balance.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <div class="card border-0 mb-2">
        <div class="card-header fw-semibold" style="font-size: .85rem;">Earnings Trend &middot; last {{ $trend->count() }} months</div>
        <div class="card-body">
            <div class="vehicle-trend-chart-container">
                <canvas id="driverTrendChart"></canvas>
            </div>
        </div>
    </div>

    @php
        $periodQuery = ['year' => $selectedYear, 'month' => $selectedMonth];

        $arrearsLoanTotal = round((float) $arrearsLoans->sum('amount'), 2);
        // Balance: plain cash-flow figure — deposit owed minus what's
        // physically been transferred so far. Displayed floored at 0 —
        // the To Be Deposited card's figure (see DriverController::show()).
        $balance = round($periodSalary['deposit_amount'] - $transferredTotal, 2);
        $balanceDisplay = $periodSummary['to_be_deposited'];
        $netPayableBase = $periodSalary['net_salary_payable'];
        $finalNetPayable = round($netPayableBase - $balance, 2);
        // The deficit still available to convert into a NEW arrears
        // loan — nets out anything already converted, so the button
        // below can't create duplicate loans for the same shortfall.
        $unresolvedDeficit = round($netPayableBase - ($periodSalary['deposit_amount'] - $transferredTotal - $arrearsLoanTotal), 2);
    @endphp

    <ul class="nav nav-tabs mb-2" id="driver-period-tabs">
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'earnings' ? 'active' : '' }}" id="tab-earnings" href="{{ route('admin.drivers.show', ['driver' => $driver] + $periodQuery) }}">
                Hires
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'expenses' ? 'active' : '' }}" id="tab-expenses" href="{{ route('admin.drivers.show', ['driver' => $driver, 'tab' => 'expenses'] + $periodQuery) }}">
                Expenses
                @if ($periodExpenses->isNotEmpty())
                    <span class="badge rounded-pill bg-light text-dark border ms-1">{{ $periodExpenses->count() }}</span>
                @endif
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'salary' ? 'active' : '' }}" id="tab-salary" href="{{ route('admin.drivers.show', ['driver' => $driver, 'tab' => 'salary'] + $periodQuery) }}">
                Salary
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'deposit' ? 'active' : '' }}" id="tab-deposit" href="{{ route('admin.drivers.show', ['driver' => $driver, 'tab' => 'deposit'] + $periodQuery) }}">
                Deposit
                @if ($balanceDisplay > 0)
                    <span class="badge rounded-pill bg-light text-dark border ms-1">Rs. {{ number_format($balanceDisplay, 2) }}</span>
                @endif
            </a>
        </li>
    </ul>

    <div class="card border-0 mb-2">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="fw-semibold" style="font-size: .85rem;">
                {{ ['expenses' => 'Expenses', 'salary' => 'Salary', 'deposit' => 'Deposit'][$tab] ?? 'Hires' }} &middot; {{ $periodLabel }}
                @if (in_array($tab, ['earnings', 'salary'], true) && $periodPayroll?->status === 'paid')
                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis ms-1">Paid</span>
                @elseif (in_array($tab, ['earnings', 'salary'], true) && $periodPayroll?->status === 'finalized')
                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis ms-1">Finalized &middot; awaiting payment</span>
                @endif
            </span>
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                @if ($tab !== 'earnings')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                @endif

                <select name="year" class="form-select form-select-sm" style="max-width: 110px;" onchange="this.form.submit()">
                    @forelse ($availableYears as $year)
                        <option value="{{ $year }}" {{ (string) $selectedYear === (string) $year ? 'selected' : '' }}>{{ $year }}</option>
                    @empty
                        <option value="{{ $selectedYear }}" selected>{{ $selectedYear }}</option>
                    @endforelse
                </select>

                <select name="month" class="form-select form-select-sm" style="max-width: 140px;" onchange="this.form.submit()">
                    @forelse ($monthsByYear[$selectedYear] ?? [] as $month)
                        <option value="{{ $month }}" {{ (string) $selectedMonth === (string) $month ? 'selected' : '' }}>{{ \Carbon\Carbon::create()->month($month)->format('F') }}</option>
                    @empty
                        <option value="{{ $selectedMonth }}" selected>{{ \Carbon\Carbon::create()->month($selectedMonth)->format('F') }}</option>
                    @endforelse
                </select>

                @if ($tab === 'earnings')
                    <a href="{{ route('admin.drivers.hires.export', ['driver' => $driver] + $periodQuery) }}" class="btn btn-sm btn-light border" title="Export this month's hires as CSV">
                        <i class="bi bi-download me-1"></i> Export CSV
                    </a>
                @endif
            </form>
        </div>

        @if ($tab === 'earnings')
            <div class="row row-cols-2 row-cols-md-5 g-2 p-3 border-bottom">
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Hires</div>
                    <div class="fw-semibold" style="font-size: .85rem;">{{ $periodSummary['hire_count'] }}</div>
                </div>
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Full Value</div>
                    <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['hire_full_value_total'], 2) }}</div>
                </div>
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Our Hire Value</div>
                    <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSummary['our_hire_value_total'], 2) }}</div>
                </div>
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Commission</div>
                    <div class="fw-semibold" style="color: #1baf7a; font-size: .85rem;">Rs. {{ number_format($periodSummary['commission_total'], 2) }}</div>
                </div>
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Salary Payable</div>
                    <div class="fw-semibold" style="font-size: .85rem;">
                        <span class="{{ $periodSummary['salary_payable'] < 0 ? 'text-danger' : '' }}">Rs. {{ number_format($periodSummary['salary_payable'], 2) }}</span>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table align-middle mb-0 {{ auth()->user()->can('hires.view') ? 'driver-hires-table' : '' }}">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Type</th>
                            <th>Destination</th>
                            <th>Full Value</th>
                            <th>Commission</th>
                            <th>Status</th>
                            <th>Expenses</th>
                            @canany(['hires.view', 'hires.update', 'hires.delete'])
                                <th class="text-end">Actions</th>
                            @endcanany
                        </tr>
                    </thead>
                    <tbody>
                        @php $driverHiresColspan = auth()->user()->canAny(['hires.view', 'hires.update', 'hires.delete']) ? 10 : 9; @endphp
                        @forelse ($periodHires as $hire)
                            @php
                                $hireDetailUrl = route('admin.hires.index', ['driver_id' => $driver->id, 'hire_id' => $hire->id]);
                                $hireExpensesId = 'driver-hire-expenses-'.$hire->id;
                            @endphp
                            <tr @can('hires.view') onclick="window.location='{{ $hireDetailUrl }}';" @endcan>
                                <td class="text-muted" style="font-size: .8rem;">{{ $hire->effective_month_date?->format('M j, Y') ?? '—' }}</td>
                                <td style="font-size: .8rem;">{{ $hire->customer->name ?? '—' }}</td>
                                <td class="text-muted" style="font-size: .8rem;">{{ $hire->vehicle->model ?? '—' }}</td>
                                <td><span class="badge rounded-pill bg-primary-subtle text-primary-emphasis">{{ \App\Models\Hire::TOUR_TYPES[$hire->tour_type] ?? $hire->tour_type }}</span></td>
                                <td class="text-muted" style="font-size: .75rem; max-width: 220px; overflow: hidden; text-overflow: ellipsis;">
                                    @if ($hire->tour_type === 'package')
                                        {{ $hire->package?->name ?? '—' }}
                                    @elseif ($hire->tour_type === 'multi_day')
                                        {{ $hire->stayLocations->pluck('location.name')->join(' → ') ?: '—' }}
                                    @elseif ($hire->tour_type === 'day_tour' && $hire->stayLocations->isNotEmpty())
                                        {{ collect([$hire->fromLocation?->location?->name])->concat($hire->stayLocations->pluck('location.name'))->push($hire->toLocation?->location?->name)->filter()->join(' → ') }}
                                    @else
                                        {{ $hire->fromLocation?->location?->name ?? '—' }} → {{ $hire->toLocation?->location?->name ?? '—' }}
                                    @endif
                                </td>
                                <td class="text-muted" style="font-size: .8rem;">Rs. {{ number_format($hire->hire_full_value, 2) }}</td>
                                <td class="fw-semibold" style="color: #1baf7a; font-size: .8rem;">Rs. {{ number_format($hire->commission, 2) }}</td>
                                <td><span class="badge rounded-pill bg-light text-dark border">{{ $hire->status_label }}</span></td>
                                <td onclick="event.stopPropagation();">
                                    <button type="button" class="btn btn-sm btn-light border driver-hire-expenses-toggle" data-bs-toggle="collapse" data-bs-target="#{{ $hireExpensesId }}" aria-expanded="false" aria-controls="{{ $hireExpensesId }}">
                                        <i class="bi bi-receipt me-1"></i>{{ $hire->expenses->count() }}
                                        <i class="bi bi-chevron-down ms-1 driver-hire-expenses-chevron"></i>
                                    </button>
                                </td>
                                @canany(['hires.view', 'hires.update', 'hires.delete'])
                                    <td class="text-end" onclick="event.stopPropagation();">
                                        <div class="d-inline-flex gap-1">
                                            @can('hires.view')
                                                <a href="{{ $hireDetailUrl }}" class="btn btn-sm btn-light border btn-icon" title="View / Edit">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                            @endcan
                                            @can('hires.delete')
                                                <form method="POST" action="{{ route('admin.hires.destroy', $hire) }}" onsubmit="return confirm('Delete Hire #{{ $hire->id }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-light border btn-icon text-danger" title="Delete">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                @endcanany
                            </tr>
                            <tr class="collapse" id="{{ $hireExpensesId }}">
                                <td colspan="{{ $driverHiresColspan }}" class="p-0 border-0">
                                    <div class="driver-hire-expenses-panel">
                                        @if ($hire->expenses->isEmpty())
                                            <span class="text-muted" style="font-size: .75rem;">No expenses logged for this hire.</span>
                                        @else
                                            <table class="table table-sm mb-0">
                                                <tbody>
                                                    @foreach ($hire->expenses as $expense)
                                                        <tr>
                                                            <td style="font-size: .75rem;"><span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">{{ $expense->category_label }}</span></td>
                                                            <td class="fw-semibold" style="color: #c95a26; font-size: .78rem;">Rs. {{ number_format($expense->amount, 2) }}</td>
                                                            <td class="text-end" onclick="event.stopPropagation();">
                                                                <div class="d-inline-flex gap-1">
                                                                    @if ($expense->receipt_url)
                                                                        <a href="{{ $expense->receipt_url }}" target="_blank" class="btn btn-sm btn-light border btn-icon" title="View Receipt">
                                                                            <i class="bi bi-receipt"></i>
                                                                        </a>
                                                                    @endif
                                                                    @can('hires.update')
                                                                        <button type="button" class="btn btn-sm btn-light border btn-icon" data-bs-toggle="modal" data-bs-target="#modal-edit-expense-{{ $expense->id }}" title="Edit">
                                                                            <i class="bi bi-pencil"></i>
                                                                        </button>
                                                                    @endcan
                                                                    @can('hires.delete')
                                                                        <form method="POST" action="{{ route('admin.expenses.destroy', $expense) }}" onsubmit="return confirm('Delete this expense?');">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button type="submit" class="btn btn-sm btn-light border btn-icon text-danger" title="Delete">
                                                                                <i class="bi bi-trash"></i>
                                                                            </button>
                                                                        </form>
                                                                    @endcan
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $driverHiresColspan }}" class="text-center text-muted py-4">No hires for {{ $periodLabel }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @elseif ($tab === 'expenses')
            <div class="row row-cols-2 row-cols-md-2 g-2 p-3 border-bottom">
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Expenses</div>
                    <div class="fw-semibold" style="font-size: .85rem;">{{ $periodExpenses->count() }}</div>
                </div>
                <div class="col">
                    <div class="text-muted" style="font-size: .7rem;">Total</div>
                    <div class="fw-semibold" style="color: #c95a26; font-size: .85rem;">Rs. {{ number_format($periodSummary['expenses_total'], 2) }}</div>
                </div>
            </div>

            @php
                // "All", then one tab per category actually present this
                // period — ordered by HireExpense::CATEGORIES, not however
                // they happen to appear in the data.
                $expenseCategoryPanes = collect(['all' => ['label' => 'All', 'expenses' => $periodExpenses]])
                    ->merge(
                        collect(\App\Models\HireExpense::CATEGORIES)
                            ->filter(fn ($label, $key) => $periodExpenses->where('category', $key)->isNotEmpty())
                            ->map(fn ($label, $key) => ['label' => $label, 'expenses' => $periodExpenses->where('category', $key)->values()])
                    );
                $driverExpensesColspan = auth()->user()->canAny(['hires.update', 'hires.delete']) ? 6 : 5;
            @endphp

            <ul class="nav nav-pills gap-1 px-3 pt-3" id="driver-expense-category-tabs" role="tablist">
                @foreach ($expenseCategoryPanes as $key => $pane)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link {{ $key === 'all' ? 'active' : '' }}" style="font-size: .8rem;" id="tab-expense-cat-{{ $key }}" data-bs-toggle="tab" data-bs-target="#pane-expense-cat-{{ $key }}" type="button" role="tab" aria-controls="pane-expense-cat-{{ $key }}" aria-selected="{{ $key === 'all' ? 'true' : 'false' }}">
                            {{ $pane['label'] }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ $pane['expenses']->count() }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>

            <div class="tab-content" id="driver-expense-category-tab-content">
                @foreach ($expenseCategoryPanes as $key => $pane)
                    <div class="tab-pane fade {{ $key === 'all' ? 'show active' : '' }}" id="pane-expense-cat-{{ $key }}" role="tabpanel" aria-labelledby="tab-expense-cat-{{ $key }}">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Category</th>
                                        <th>Hire</th>
                                        <th>Amount</th>
                                        <th class="text-end">Receipt</th>
                                        @canany(['hires.update', 'hires.delete'])
                                            <th class="text-end">Actions</th>
                                        @endcanany
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($pane['expenses'] as $expense)
                                        <tr>
                                            <td class="text-muted" style="font-size: .8rem;">{{ $expense->created_at?->format('M j, Y') ?? '—' }}</td>
                                            <td><span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">{{ $expense->category_label }}</span></td>
                                            <td class="text-muted" style="font-size: .8rem;">
                                                @if ($expense->hire)
                                                    #{{ $expense->hire_id }} &middot; {{ \App\Models\Hire::TOUR_TYPES[$expense->hire->tour_type] ?? $expense->hire->tour_type }}
                                                @else
                                                    &mdash;
                                                @endif
                                            </td>
                                            <td class="fw-semibold" style="color: #c95a26; font-size: .82rem;">Rs. {{ number_format($expense->amount, 2) }}</td>
                                            <td class="text-end">
                                                @if ($expense->receipt_url)
                                                    <a href="{{ $expense->receipt_url }}" target="_blank" class="btn btn-sm btn-light border btn-icon" title="View Receipt">
                                                        <i class="bi bi-receipt"></i>
                                                    </a>
                                                @else
                                                    &mdash;
                                                @endif
                                            </td>
                                            @canany(['hires.update', 'hires.delete'])
                                                <td class="text-end">
                                                    <div class="d-inline-flex gap-1">
                                                        @can('hires.update')
                                                            <button type="button" class="btn btn-sm btn-light border btn-icon" data-bs-toggle="modal" data-bs-target="#modal-edit-expense-{{ $expense->id }}" title="Edit">
                                                                <i class="bi bi-pencil"></i>
                                                            </button>
                                                        @endcan
                                                        @can('hires.delete')
                                                            <form method="POST" action="{{ route('admin.expenses.destroy', $expense) }}" onsubmit="return confirm('Delete this expense?');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-sm btn-light border btn-icon text-danger" title="Delete">
                                                                    <i class="bi bi-trash"></i>
                                                                </button>
                                                            </form>
                                                        @endcan
                                                    </div>
                                                </td>
                                            @endcanany
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $driverExpensesColspan }}" class="text-center text-muted py-4">No {{ $key === 'all' ? '' : $pane['label'].' ' }}expenses for {{ $periodLabel }}.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif ($tab === 'salary')
            @php $creditHireCount = $periodHires->where('payment_type', 'credit')->count(); @endphp
            <div class="p-3">
                <div class="row row-cols-2 row-cols-md-4 g-2 mb-3">
                    <div class="col">
                        <div class="text-muted" style="font-size: .7rem;">Total Hired Value</div>
                        <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['hire_full_value_total'], 2) }}</div>
                    </div>
                    <div class="col">
                        <div class="text-muted" style="font-size: .7rem;">Our Hire Value</div>
                        <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['our_hire_value_total'], 2) }}</div>
                    </div>
                    <div class="col">
                        <div class="text-muted" style="font-size: .7rem;">Commission</div>
                        <div class="fw-semibold" style="color: #1baf7a; font-size: .85rem;">Rs. {{ number_format($periodSummary['commission_total'], 2) }}</div>
                    </div>
                    <div class="col">
                        <div class="text-muted" style="font-size: .7rem;">Credit Hires</div>
                        <div class="fw-semibold" style="color: #4f46e5; font-size: .85rem;">Rs. {{ number_format($periodSalary['hire_full_value_by_payment_type']['credit'] ?? 0, 2) }}</div>
                        <div class="text-muted" style="font-size: .7rem;">{{ $creditHireCount }} {{ \Illuminate\Support\Str::plural('hire', $creditHireCount) }}</div>
                        <div style="font-size: .68rem;">
                            <span class="text-success">Paid Rs. {{ number_format($periodSummary['credit_hire_paid_total'], 2) }}</span>
                            <span class="text-danger d-block">Pending Rs. {{ number_format($periodSummary['credit_hire_pending_total'], 2) }}</span>
                        </div>
                    </div>
                </div>

                @if ($periodSalary['hire_count'] === 0 && $periodSalary['advance_deduction_total'] <= 0 && $periodSalary['carryover_deduction_total'] <= 0 && $periodSalary['arrears_deduction_total'] <= 0 && $periodSalary['seniority_allowance'] <= 0)
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-cash-coin fs-3 d-block mb-2"></i>
                        No hires recorded for {{ $periodLabel }} yet.
                    </div>
                @else
                    <div class="fw-semibold mb-2" style="font-size: .82rem;">Expenses deducted from salary</div>
                    <div class="d-flex flex-column gap-2 mb-3">
                        @foreach ($periodSalary['expenses_by_category'] as $category => $amount)
                            <div class="d-flex align-items-center justify-content-between border rounded p-2">
                                <span style="font-size: .8rem;">{{ \App\Models\HireExpense::CATEGORIES[$category] ?? $category }}</span>
                                <span class="text-danger fw-semibold" style="font-size: .8rem;">-Rs. {{ number_format($amount, 2) }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-top pt-3">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-muted" style="font-size: .82rem;">Total Expenses</span>
                            <span class="fw-semibold text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSalary['expenses_total'], 2) }}</span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-muted" style="font-size: .82rem;">Net Before Salary</span>
                            <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['net_before_salary'], 2) }}</span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="fw-semibold" style="font-size: .9rem;">{{ $periodSalary['salary_percentage'] }}% Driver Salary</span>
                            <span class="fw-bold text-success" style="font-size: 1.1rem;">Rs. {{ number_format($periodSalary['salary'], 2) }}</span>
                        </div>
                        @if ($periodSalary['seniority_allowance'] > 0)
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted" style="font-size: .82rem;">Seniority Allowance (12+ months)</span>
                                <span class="fw-semibold text-success" style="font-size: .85rem;">+Rs. {{ number_format($periodSalary['seniority_allowance'], 2) }}</span>
                            </div>
                        @endif
                        @if ($periodSalary['advance_deduction_total'] > 0)
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted" style="font-size: .82rem;">Salary Advance Deduction</span>
                                <span class="fw-semibold text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSalary['advance_deduction_total'], 2) }}</span>
                            </div>
                        @endif
                        @if ($periodSalary['carryover_deduction_total'] > 0)
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted" style="font-size: .82rem;">Carried Over from Previous Month</span>
                                <span class="fw-semibold text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSalary['carryover_deduction_total'], 2) }}</span>
                            </div>
                        @endif
                        @if ($periodSalary['arrears_deduction_total'] > 0)
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted" style="font-size: .82rem;">Arrears Loan Deduction</span>
                                <span class="fw-semibold text-danger" style="font-size: .85rem;">-Rs. {{ number_format($periodSalary['arrears_deduction_total'], 2) }}</span>
                            </div>
                        @endif
                        <div class="d-flex align-items-center justify-content-between border-top pt-2">
                            <span class="fw-semibold" style="font-size: .9rem;">Net Salary Payable</span>
                            <span class="fw-bold {{ $periodSalary['net_salary_payable'] < 0 ? 'text-danger' : 'text-success' }}" style="font-size: 1.1rem;">Rs. {{ number_format($periodSalary['net_salary_payable'], 2) }}</span>
                        </div>
                    </div>
                @endif

                <div class="border-top pt-3 mt-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-semibold" style="font-size: .9rem;">Payroll</span>
                        @if ($periodPayroll?->status === 'paid')
                            <span class="badge rounded-pill bg-success-subtle text-success-emphasis">Paid</span>
                        @elseif ($periodPayroll?->status === 'finalized')
                            <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">Finalized &middot; awaiting payment</span>
                        @endif
                    </div>

                    @if (! $periodPayroll)
                        @can('payroll.manage')
                            <button type="button" class="btn btn-sm btn-outline-primary make-payroll-btn" data-target="#payroll-form-{{ $driver->id }}">
                                <i class="bi bi-cash-coin me-1"></i> Make Payroll
                            </button>

                            <div id="payroll-form-{{ $driver->id }}" class="d-none mt-3 border rounded p-3 payroll-form-wrapper" style="background: #f8f9fb;">
                                <form id="form-finalize-payroll-{{ $driver->id }}" method="POST" action="{{ route('admin.drivers.payroll.finalize', $driver) }}">
                                    @csrf
                                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                                    <input type="hidden" name="month" value="{{ $selectedMonth }}">
                                    <input type="hidden" name="redirect_to" value="show">

                                    <label class="form-label small">Manual correction (optional)</label>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <input type="number" step="0.01" name="manual_adjustment" class="form-control manual-adjustment-input" placeholder="0.00" data-base="{{ $finalNetPayable + $arrearsLoanTotal }}">
                                            <div class="form-text">Positive adds, negative deducts.</div>
                                        </div>
                                        <div class="col-6">
                                            <input type="text" name="adjustment_note" class="form-control" placeholder="Reason (optional)">
                                        </div>
                                    </div>
                                    <div class="payroll-final-preview mt-2 fw-semibold" style="font-size: .85rem;">
                                        Final Payable: Rs. {{ number_format($finalNetPayable + $arrearsLoanTotal, 2) }}
                                    </div>
                                    <div class="payroll-final-negative-note text-muted d-none mt-1" style="font-size: .75rem;">
                                        <i class="bi bi-info-circle me-1"></i>A negative amount can't be paid — the shortfall will be carried forward as a deduction on next month's salary.
                                    </div>
                                </form>
                                <div class="mt-3 text-end">
                                    <button type="submit" form="form-finalize-payroll-{{ $driver->id }}" class="btn btn-sm btn-success">Finalize Payroll</button>
                                </div>
                            </div>
                        @endcan
                    @else
                        <div class="d-flex flex-column gap-1 mb-2">
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="text-muted" style="font-size: .8rem;">Salary</span>
                                <span style="font-size: .8rem;">Rs. {{ number_format($periodPayroll->salary, 2) }}</span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="text-muted" style="font-size: .8rem;">Advance Deduction</span>
                                <span style="font-size: .8rem;">-Rs. {{ number_format($periodPayroll->advance_deduction_total, 2) }}</span>
                            </div>
                            @if ((float) $periodPayroll->carryover_deduction_total > 0)
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="text-muted" style="font-size: .8rem;">Carried Over from Previous Month</span>
                                    <span style="font-size: .8rem;">-Rs. {{ number_format($periodPayroll->carryover_deduction_total, 2) }}</span>
                                </div>
                            @endif
                            @if ((float) $periodPayroll->arrears_deduction_total > 0)
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="text-muted" style="font-size: .8rem;">Arrears Loan Deduction</span>
                                    <span style="font-size: .8rem;">-Rs. {{ number_format($periodPayroll->arrears_deduction_total, 2) }}</span>
                                </div>
                            @endif
                            @if ((float) $periodPayroll->deposit_balance > 0)
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="text-muted" style="font-size: .8rem;">Deposit Balance</span>
                                    <span style="font-size: .8rem;">-Rs. {{ number_format($periodPayroll->deposit_balance, 2) }}</span>
                                </div>
                            @endif
                            @if ((float) $periodPayroll->arrears_loan_offset > 0)
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="text-muted" style="font-size: .8rem;">Converted to Arrears Loan (Full Amount)</span>
                                    <span class="text-success" style="font-size: .8rem;">+Rs. {{ number_format($periodPayroll->arrears_loan_offset, 2) }}</span>
                                </div>
                            @endif
                            @if ((float) $periodPayroll->manual_adjustment !== 0.0)
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="text-muted" style="font-size: .8rem;">
                                        Manual Adjustment
                                        @if ($periodPayroll->adjustment_note)
                                            <span title="{{ $periodPayroll->adjustment_note }}">&ldquo;{{ \Illuminate\Support\Str::limit($periodPayroll->adjustment_note, 24) }}&rdquo;</span>
                                        @endif
                                    </span>
                                    <span style="font-size: .8rem;" class="{{ (float) $periodPayroll->manual_adjustment < 0 ? 'text-danger' : 'text-success' }}">
                                        {{ (float) $periodPayroll->manual_adjustment < 0 ? '-' : '+' }}Rs. {{ number_format(abs($periodPayroll->manual_adjustment), 2) }}
                                    </span>
                                </div>
                            @endif
                            <div class="d-flex align-items-center justify-content-between border-top pt-2 mt-1">
                                <span class="fw-semibold" style="font-size: .9rem;">Final Amount</span>
                                <span class="fw-bold {{ (float) $periodPayroll->final_amount < 0 ? 'text-danger' : 'text-success' }}" style="font-size: 1.1rem;">
                                    {{ (float) $periodPayroll->final_amount < 0 ? '-' : '' }}Rs. {{ number_format(abs($periodPayroll->final_amount), 2) }}
                                </span>
                            </div>
                        </div>
                        <div class="text-muted" style="font-size: .72rem;">
                            Finalized by {{ $periodPayroll->finalizedBy?->name ?? '—' }} &middot; {{ $periodPayroll->finalized_at?->format('M j, Y g:i A') }}
                        </div>
                        @if ($periodPayroll->status === 'paid')
                            <div class="text-muted" style="font-size: .72rem;">
                                Paid by {{ $periodPayroll->paidBy?->name ?? '—' }} &middot; {{ $periodPayroll->paid_at?->format('M j, Y g:i A') }}
                            </div>
                            @if ((float) $periodPayroll->final_amount < 0)
                                @php
                                    $carryTarget = \Carbon\Carbon::create($periodPayroll->year, $periodPayroll->month, 1)->addMonthNoOverflow();
                                @endphp
                                <div class="alert alert-danger py-2 px-3 mt-2 mb-0" style="font-size: .78rem;">
                                    <i class="bi bi-arrow-return-right me-1"></i>
                                    This payroll had a shortfall of <strong>Rs. {{ number_format(abs($periodPayroll->final_amount), 2) }}</strong> —
                                    carried forward as a deduction on {{ $carryTarget->format('F Y') }}'s salary.
                                </div>
                            @endif
                        @endif

                        <a href="{{ route('admin.drivers.payroll.slip', [$driver, $periodPayroll]) }}" target="_blank" class="btn btn-sm btn-outline-secondary mt-2">
                            <i class="bi bi-printer me-1"></i> Print Salary Slip
                        </a>

                        @can('payroll.manage')
                            @if ($periodPayroll->status === 'finalized')
                                <div class="d-flex gap-2 mt-2">
                                    <form method="POST" action="{{ route('admin.drivers.payroll.mark-paid', [$driver, $periodPayroll]) }}" onsubmit="return confirm('Mark this payroll as paid? This cannot be undone.');">
                                        @csrf
                                        <input type="hidden" name="year" value="{{ $selectedYear }}">
                                        <input type="hidden" name="month" value="{{ $selectedMonth }}">
                                        <input type="hidden" name="redirect_to" value="show">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="bi bi-check-circle me-1"></i> Mark as Paid
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.drivers.payroll.revert', [$driver, $periodPayroll]) }}" onsubmit="return confirm('Revert this finalized payroll? It will be deleted so you can make it again with different figures.');">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="year" value="{{ $selectedYear }}">
                                        <input type="hidden" name="month" value="{{ $selectedMonth }}">
                                        <input type="hidden" name="redirect_to" value="show">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i> Revert
                                        </button>
                                    </form>
                                </div>
                            @endif
                        @endcan
                    @endif
                </div>
            </div>
        @elseif ($tab === 'deposit')
            <div class="p-3">
                @if ($periodSalary['deposit_amount'] != 0 || $transferredTotal > 0)
                    <div class="row row-cols-2 row-cols-md-3 g-2 mb-3">
                        <div class="col">
                            <div class="text-muted" style="font-size: .7rem;">Total Hire Value</div>
                            <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['hire_full_value_total'], 2) }}</div>
                        </div>
                        <div class="col">
                            <div class="text-muted" style="font-size: .7rem;">Cash Payments</div>
                            <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['hire_full_value_by_payment_type']['cash'] ?? 0, 2) }}</div>
                        </div>
                        <div class="col">
                            <div class="text-muted" style="font-size: .7rem;">Credit Payments</div>
                            <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['hire_full_value_by_payment_type']['credit'] ?? 0, 2) }}</div>
                        </div>
                    </div>

                    <div class="border-top pt-3">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-muted" style="font-size: .82rem;">Deposit Amount</span>
                            <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($periodSalary['deposit_amount'], 2) }}</span>
                        </div>
                        @if ($transferredTotal > 0)
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted" style="font-size: .82rem;">Already Transferred</span>
                                <span class="fw-semibold text-danger" style="font-size: .85rem;">-Rs. {{ number_format($transferredTotal, 2) }}</span>
                            </div>
                        @endif

                        @if ($depositTransfers->isNotEmpty())
                            <div class="mb-3">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none driver-deposit-history-toggle" style="font-size: .78rem;" data-bs-toggle="collapse" data-bs-target="#driver-deposit-history-{{ $driver->id }}" aria-expanded="false" aria-controls="driver-deposit-history-{{ $driver->id }}">
                                    <i class="bi bi-clock-history me-1"></i>Deposit History ({{ $depositTransfers->count() }})
                                    <i class="bi bi-chevron-down ms-1 driver-deposit-history-chevron"></i>
                                </button>
                                <div class="collapse mt-2" id="driver-deposit-history-{{ $driver->id }}">
                                    <table class="table table-sm mb-0">
                                        <tbody>
                                            @foreach ($depositTransfers as $transfer)
                                                <tr>
                                                    <td class="text-muted" style="font-size: .75rem;">{{ $transfer->created_at?->format('M j, Y g:i A') ?? '—' }}</td>
                                                    <td class="fw-semibold" style="font-size: .78rem;">Rs. {{ number_format($transfer->amount, 2) }}</td>
                                                    <td class="text-end">
                                                        @if ($transfer->slip_url)
                                                            <a href="{{ $transfer->slip_url }}" target="_blank" class="btn btn-sm btn-light border btn-icon" title="View Slip">
                                                                <i class="bi bi-receipt"></i>
                                                            </a>
                                                        @else
                                                            &mdash;
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                        <div class="d-flex align-items-center justify-content-between border-top pt-2">
                            <span class="fw-semibold" style="font-size: .9rem;">Balance</span>
                            <span class="fw-bold text-success" style="font-size: 1.1rem;">Rs. {{ number_format($balanceDisplay, 2) }}</span>
                        </div>

                        <div class="d-flex align-items-center justify-content-between mt-3 pt-3 border-top">
                            <span class="fw-semibold" style="font-size: .9rem;">Net Payable Salary</span>
                            <span class="fw-bold {{ $finalNetPayable < 0 ? 'text-danger' : 'text-success' }}" style="font-size: 1.1rem;">
                                {{ $finalNetPayable < 0 ? '-' : '' }}Rs. {{ number_format(abs($finalNetPayable), 2) }}
                            </span>
                        </div>
                        <div class="text-muted mt-1" style="font-size: .75rem;">
                            Net Salary Payable (Rs. {{ number_format($netPayableBase, 2) }}) - Deposit Balance (Rs. {{ number_format($balanceDisplay, 2) }})
                            = {{ $finalNetPayable < 0 ? '-' : '' }}Rs. {{ number_format(abs($finalNetPayable), 2) }}.
                        </div>

                        @if ($arrearsLoans->isNotEmpty())
                            <div class="mt-2">
                                @foreach ($arrearsLoans as $loan)
                                    <button type="button" class="btn btn-link btn-sm p-0 d-block" style="font-size: .72rem;" data-bs-toggle="modal" data-bs-target="#modal-arrears-schedule-{{ $loan->id }}">
                                        <i class="bi bi-receipt me-1"></i>Arrears Loan: Rs. {{ number_format($loan->amount, 2) }} &middot; {{ $loan->deduction_type_label }}
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @can('payroll.manage')
                            @if ($unresolvedDeficit < 0)
                                <button type="button" class="btn btn-sm btn-outline-danger mt-2" data-bs-toggle="modal" data-bs-target="#modal-arrears-{{ $driver->id }}">
                                    <i class="bi bi-arrow-repeat me-1"></i> Change as Arrears Loan
                                </button>
                            @endif
                        @endcan
                    </div>
                @else
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-piggy-bank fs-3 d-block mb-2"></i>
                        No deposit activity for {{ $periodLabel }}.
                    </div>
                @endif
            </div>
        @endif
    </div>

    @can('payroll.manage')
        @if (in_array($tab, ['salary', 'deposit'], true) && $unresolvedDeficit < 0)
            <x-modal id="modal-arrears-{{ $driver->id }}" title="Change as Arrears Loan — {{ $driver->name }}">
                <form id="form-arrears-{{ $driver->id }}" class="arrears-loan-form" method="POST" action="{{ route('admin.drivers.arrears-loan.store', $driver) }}" data-amount="{{ abs($unresolvedDeficit) }}">
                    @csrf
                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                    <input type="hidden" name="month" value="{{ $selectedMonth }}">
                    <input type="hidden" name="redirect_to" value="show">

                    <div class="mb-3">
                        <div class="text-muted small">Deficit</div>
                        <div class="fw-semibold fs-5 text-danger">-Rs. {{ number_format(abs($unresolvedDeficit), 2) }}</div>
                    </div>

                    <label class="form-label">How should this be recovered?</label>

                    <div class="form-check mb-2">
                        <input class="form-check-input arrears-type-radio" type="radio" name="deduction_type" id="arrears-full-{{ $driver->id }}" value="full" checked>
                        <label class="form-check-label" for="arrears-full-{{ $driver->id }}">
                            Deduct fully from next month's salary
                        </label>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input arrears-type-radio" type="radio" name="deduction_type" id="arrears-installments-{{ $driver->id }}" value="installments">
                        <label class="form-check-label" for="arrears-installments-{{ $driver->id }}">
                            Split across upcoming months
                        </label>
                    </div>

                    <div class="arrears-installment-fields d-none border rounded p-3 mb-2" style="background: #f8f9fb;">
                        <label for="arrears-months-{{ $driver->id }}" class="form-label small">Split over how many months</label>
                        <input type="number" step="1" min="1" max="60" name="installment_months" id="arrears-months-{{ $driver->id }}" class="form-control arrears-months-input" placeholder="e.g. 3">
                        <div class="arrears-installment-preview text-muted mt-2" style="font-size: .78rem;"></div>
                    </div>
                </form>
                <x-slot:footer>
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="form-arrears-{{ $driver->id }}" class="btn btn-danger">Create Arrears Loan</button>
                </x-slot:footer>
            </x-modal>
        @endif

        @if (in_array($tab, ['salary', 'deposit'], true))
            @foreach ($arrearsLoans as $loan)
                <x-modal id="modal-arrears-schedule-{{ $loan->id }}" title="Arrears Loan Schedule — {{ $driver->name }}">
                    <div class="mb-2">
                        <div class="text-muted small">{{ $loan->deduction_type_label }}</div>
                        <div class="fw-semibold">Rs. {{ number_format($loan->amount, 2) }} total</div>
                    </div>
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($loan->deductions as $deduction)
                                <tr>
                                    <td>{{ \Carbon\Carbon::createFromDate($deduction->year, $deduction->month, 1)->format('F Y') }}</td>
                                    <td class="text-end">Rs. {{ number_format($deduction->amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <x-slot:footer>
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
                    </x-slot:footer>
                </x-modal>
            @endforeach
        @endif
    @endcan

    @can('hires.update')
        @php
            // Every expense shown anywhere on this page — the Expenses tab's
            // own list, plus each hire's expenses on the Hires tab — needs
            // its own edit modal. The two sets usually overlap completely,
            // but an expense logged in a different calendar month than its
            // hire's effective month would only appear in one; unique() by
            // id avoids ever rendering the same modal id twice.
            $allExpenseModals = $periodExpenses->merge($periodHires->flatMap(fn ($hire) => $hire->expenses))->unique('id');
        @endphp
        @foreach ($allExpenseModals as $expense)
            <x-modal id="modal-edit-expense-{{ $expense->id }}" title="Edit Expense">
                <form id="form-edit-expense-{{ $expense->id }}" method="POST" action="{{ route('admin.expenses.update', $expense) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label for="edit-expense-{{ $expense->id }}-category" class="form-label">Category</label>
                            <select id="edit-expense-{{ $expense->id }}-category" name="category" class="form-select" required>
                                @foreach (\App\Models\HireExpense::CATEGORIES as $key => $label)
                                    <option value="{{ $key }}" {{ $expense->category === $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit-expense-{{ $expense->id }}-amount" class="form-label">Amount (Rs.)</label>
                            <input id="edit-expense-{{ $expense->id }}-amount" type="number" step="0.01" min="0.01" name="amount"
                                value="{{ $expense->amount }}" class="form-control" placeholder="0.00" required>
                        </div>
                        <div class="col-md-6">
                            <label for="edit-expense-{{ $expense->id }}-date" class="form-label">Date</label>
                            <input id="edit-expense-{{ $expense->id }}-date" type="date" name="date"
                                value="{{ $expense->created_at->format('Y-m-d') }}" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label for="edit-expense-{{ $expense->id }}-receipt" class="form-label">Bill</label>
                            <input id="edit-expense-{{ $expense->id }}-receipt" type="file" name="receipt" accept="image/*" class="form-control">
                            @if ($expense->receipt_url)
                                <div class="form-text">
                                    <a href="{{ $expense->receipt_url }}" target="_blank">View current bill</a> &middot; leave blank to keep it.
                                </div>
                            @endif
                        </div>
                    </div>
                </form>
                <x-slot:footer>
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="form-edit-expense-{{ $expense->id }}" class="btn btn-primary">Update Expense</button>
                </x-slot:footer>
            </x-modal>
        @endforeach
    @endcan
@endsection

@push('styles')
    <style>
        .vehicle-trend-chart-container { position: relative; height: 300px; }

        /* Summary cards: label (with its icon), value and caption one line
           each — the Dashboard's arrangement, so figures never wrap even
           two cards across on a phone. */
        .driver-stat-card-body { padding: .8rem .9rem; }
        .driver-stat-icon { width: 26px; height: 26px; font-size: .75rem; border-radius: .45rem; }
        .driver-stat-label { font-size: .72rem; font-weight: 600; }
        .driver-stat-value { font-size: 1.05rem; margin-bottom: .2rem; white-space: nowrap; }
        .driver-stat-caption { font-size: .68rem; min-height: 1rem; }

        @media (max-width: 767.98px) {
            .driver-stat-card-body { padding: .6rem .7rem; }
            .driver-stat-value { font-size: .9rem; }
        }

        /* The tabs in the panel's own colours, not Bootstrap's default blue. */
        #driver-period-tabs .nav-link { color: var(--text-muted); font-weight: 500; }
        #driver-period-tabs .nav-link:hover { color: var(--text-dark); }
        #driver-period-tabs .nav-link.active { color: var(--primary); font-weight: 600; }

        /* A hire row here opens that hire on the Hires page (its own Edit
           modal — the closest thing this app has to a hire detail view). */
        .driver-hires-table tbody tr { cursor: pointer; }
        .driver-hires-table tbody tr:hover { background: var(--primary-light); }

        /* The per-hire expenses toggle and its collapsible panel row. */
        .driver-hire-expenses-toggle { font-size: .72rem; padding: .15rem .5rem; }
        .driver-hire-expenses-chevron { transition: transform .2s ease; font-size: .65rem; }
        .driver-hire-expenses-toggle[aria-expanded="true"] .driver-hire-expenses-chevron { transform: rotate(180deg); }
        .driver-hire-expenses-panel { padding: .6rem 1rem .6rem 2.5rem; background: var(--primary-light); }

        /* The Deposit tab's own collapsible transfer history list. */
        .driver-deposit-history-chevron { transition: transform .2s ease; font-size: .65rem; }
        .driver-deposit-history-toggle[aria-expanded="true"] .driver-deposit-history-chevron { transform: rotate(180deg); }
    </style>
@endpush

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const canvas = document.getElementById('driverTrendChart');
            if (!canvas) return;

            const trend = @json($trend);
            const series = [
                { key: 'hire_full_value_total', label: 'Full Value', color: '#eda100' },
                { key: 'commission_total', label: 'Commission', color: '#1baf7a' },
            ];

            const money = (value) => 'Rs. ' + Number(value).toLocaleString(undefined, { maximumFractionDigits: 0 });

            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: trend.map((row) => row.label),
                    datasets: series.map((s) => ({
                        label: s.label,
                        data: trend.map((row) => row[s.key]),
                        borderColor: s.color,
                        backgroundColor: s.color,
                        pointBackgroundColor: s.color,
                        pointBorderColor: '#fcfcfb',
                        pointBorderWidth: 2,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.3,
                        fill: false,
                    })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#52514e', font: { size: 11, weight: '600' } } },
                        y: {
                            beginAtZero: true,
                            grid: { color: '#eee' },
                            ticks: { color: '#8a887f', callback: (value) => money(value) },
                        },
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'start',
                            labels: {
                                usePointStyle: true,
                                pointStyle: 'line',
                                color: '#52514e',
                                font: { size: 12, weight: '600' },
                                padding: 14,
                            },
                        },
                        tooltip: {
                            backgroundColor: '#0b0b0b',
                            padding: 10,
                            titleFont: { size: 12, weight: '600' },
                            bodyFont: { size: 12 },
                            callbacks: {
                                label: (ctx) => ' ' + ctx.dataset.label + ':  ' + money(ctx.parsed.y),
                            },
                        },
                    },
                },
            });
        })();
    </script>
@endpush

@push('scripts')
    <script>
        (function () {
            function updatePreview(input) {
                var wrapper = input.closest('.payroll-form-wrapper');
                var preview = wrapper.querySelector('.payroll-final-preview');
                var base = parseFloat(input.dataset.base || '0');
                var adjustment = parseFloat(input.value) || 0;
                var final = Math.round((base + adjustment) * 100) / 100;
                var sign = final < 0 ? '-' : '';
                preview.textContent = 'Final Payable: ' + sign + 'Rs. ' + Math.abs(final).toFixed(2);
                preview.classList.toggle('text-danger', final < 0);
                var note = wrapper.querySelector('.payroll-final-negative-note');
                if (note) {
                    note.classList.toggle('d-none', final >= 0);
                }
            }

            document.addEventListener('click', function (event) {
                var button = event.target.closest('.make-payroll-btn');
                if (!button) return;
                var target = document.querySelector(button.dataset.target);
                if (target) {
                    target.classList.remove('d-none');
                    button.classList.add('d-none');
                }
            });

            document.addEventListener('input', function (event) {
                if (event.target.classList.contains('manual-adjustment-input')) {
                    updatePreview(event.target);
                }
            });

            function toggleArrearsFields(form) {
                var installmentsSelected = form.querySelector('.arrears-type-radio[value="installments"]').checked;
                var fields = form.querySelector('.arrears-installment-fields');
                fields.classList.toggle('d-none', !installmentsSelected);
            }

            function updateArrearsPreview(form) {
                var totalAmount = parseFloat(form.dataset.amount || '0');
                var monthsInput = form.querySelector('.arrears-months-input');
                var preview = form.querySelector('.arrears-installment-preview');
                if (!monthsInput || !preview) return;

                var months = Math.max(parseInt(monthsInput.value, 10) || 0, 0);
                if (months <= 0) {
                    preview.textContent = 'Enter how many months to split it over.';
                    return;
                }

                var perMonth = Math.floor((totalAmount / months) * 100) / 100;
                var last = Math.round((totalAmount - perMonth * (months - 1)) * 100) / 100;

                var text;
                if (months === 1) {
                    text = 'Rs. ' + last.toFixed(2) + ' next month.';
                } else if (perMonth === last) {
                    text = 'Rs. ' + perMonth.toFixed(2) + '/month for ' + months + ' upcoming months.';
                } else {
                    text = 'Rs. ' + perMonth.toFixed(2) + '/month for ' + (months - 1) + ' months, then Rs. ' + last.toFixed(2) + ' in the final month.';
                }
                preview.textContent = text;
            }

            document.addEventListener('change', function (event) {
                var form = event.target.closest('.arrears-loan-form');
                if (!form) return;
                if (event.target.classList.contains('arrears-type-radio')) {
                    toggleArrearsFields(form);
                    updateArrearsPreview(form);
                }
            });

            document.addEventListener('input', function (event) {
                var form = event.target.closest('.arrears-loan-form');
                if (!form) return;
                if (event.target.classList.contains('arrears-months-input')) {
                    updateArrearsPreview(form);
                }
            });
        })();
    </script>
@endpush
