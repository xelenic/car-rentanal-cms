@extends('layouts.admin')

@section('title', $vehicle->model)
@section('subtitle', 'Vehicle history, revenue, and maintenance.')

@section('actions')
    <a href="{{ route('admin.vehicles.index') }}" class="btn btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back to Vehicles
    </a>
@endsection

@section('content')
    <div class="card border-0 mb-2">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="stat-icon" style="width: 48px; height: 48px; font-size: 1.2rem; background: #eef2ff; color: #4f46e5;">
                <i class="bi bi-car-front"></i>
            </div>
            <div class="flex-grow-1">
                <div class="d-flex align-items-center gap-2">
                    <span class="fs-5 fw-bold">{{ $vehicle->model }}</span>
                    @php
                        $conditionColor = match ($vehicle->condition) {
                            'New' => 'success',
                            'Excellent' => 'primary',
                            'Good' => 'info',
                            'Fair' => 'warning',
                            default => 'danger',
                        };
                    @endphp
                    <span class="badge rounded-pill bg-{{ $conditionColor }}-subtle text-{{ $conditionColor }}-emphasis">{{ $vehicle->condition }}</span>
                </div>
                <div class="text-muted" style="font-size: .8rem;">
                    {{ $vehicle->seats }} seats &middot; {{ $vehicle->pax }} PAX
                    @if ($vehicle->description)
                        &middot; {{ $vehicle->description }}
                    @endif
                </div>
            </div>
        </div>
    </div>

    @php
        // The month's own summary cards — whatever month the navbar's period
        // switcher (or this page's own year/month dropdowns below) picked.
        $vehicleSummaryCards = [
            [
                'label' => 'Total Full Value', 'value' => $periodSummary['hire_full_value_total'],
                'icon' => 'cash-coin', 'bg' => '#fef6e7', 'fg' => '#eda100',
                'caption' => $periodSummary['hire_count'].' '.\Illuminate\Support\Str::plural('hire', $periodSummary['hire_count']),
            ],
            [
                'label' => 'Our Hire Value', 'value' => $periodSummary['our_hire_value_total'],
                'icon' => 'building', 'bg' => '#eff6ff', 'fg' => '#2563eb',
                'caption' => 'Full value less commission',
            ],
            [
                'label' => 'Total Commission', 'value' => $periodSummary['commission_total'],
                'icon' => 'graph-up-arrow', 'bg' => '#eafbf3', 'fg' => '#1baf7a',
                'caption' => null,
            ],
            [
                'label' => 'Credit Hires', 'value' => $periodSummary['credit_hire_value_total'],
                'icon' => 'credit-card', 'bg' => '#f3effe', 'fg' => '#7c5cdb',
                'caption' => null,
                'breakdown' => [
                    'paid' => 'Paid Rs. '.number_format($periodSummary['credit_hire_paid_total'], 2),
                    'pending' => 'Pending Rs. '.number_format($periodSummary['credit_hire_pending_total'], 2),
                ],
            ],
            [
                'label' => 'Maintenance Cost', 'value' => $periodSummary['maintenance_total'],
                'icon' => 'tools', 'bg' => '#fdeee7', 'fg' => '#c95a26',
                'caption' => null,
            ],
            [
                'label' => 'Net Revenue', 'value' => $periodSummary['net_revenue'],
                'icon' => 'piggy-bank', 'bg' => '#fdeef3', 'fg' => '#e87ba4',
                'caption' => 'After maintenance',
            ],
        ];
    @endphp

    <div class="d-flex align-items-center gap-1 text-muted mb-1" style="font-size: .8rem;">
        <i class="bi bi-calendar3"></i>
        <span id="vehicle-summary-period">Summary &middot; {{ $periodLabel }}</span>
    </div>

    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-2 mb-2" id="vehicle-summary-cards">
        @foreach ($vehicleSummaryCards as $card)
            <div class="col">
                <div class="card border-0 h-100">
                    <div class="card-body vehicle-stat-card-body">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <div class="stat-icon vehicle-stat-icon" style="background: {{ $card['bg'] }}; color: {{ $card['fg'] }};">
                                <i class="bi bi-{{ $card['icon'] }}"></i>
                            </div>
                            <div class="text-muted vehicle-stat-label text-truncate">{{ $card['label'] }}</div>
                        </div>
                        <div class="vehicle-stat-value fw-bold {{ $card['value'] < 0 ? 'text-danger' : '' }}">
                            {{ $card['value'] < 0 ? '-' : '' }}Rs. {{ number_format(abs($card['value']), 2) }}
                        </div>
                        @isset($card['breakdown'])
                            <div class="vehicle-stat-caption">
                                <div class="text-success text-truncate">{{ $card['breakdown']['paid'] }}</div>
                                <div class="text-danger text-truncate">{{ $card['breakdown']['pending'] }}</div>
                            </div>
                        @else
                            <div class="text-muted vehicle-stat-caption text-truncate">{{ $card['caption'] }}</div>
                        @endisset
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 mb-2">
        <div class="card-header fw-semibold" style="font-size: .85rem;">Revenue Trend &middot; last {{ $trend->count() }} months</div>
        <div class="card-body">
            <div class="vehicle-trend-chart-container">
                <canvas id="vehicleTrendChart"></canvas>
            </div>
        </div>
    </div>

    <div class="card border-0 mb-2">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="fw-semibold" style="font-size: .85rem;">Hires &middot; {{ $periodLabel }}</span>
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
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
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Driver</th>
                        <th>Type</th>
                        <th>Full Value</th>
                        <th>Commission</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($periodHires as $hire)
                        <tr>
                            <td class="text-muted" style="font-size: .8rem;">{{ $hire->effective_month_date?->format('M j, Y') ?? '—' }}</td>
                            <td style="font-size: .8rem;">{{ $hire->customer->name ?? '—' }}</td>
                            <td class="text-muted" style="font-size: .8rem;">{{ $hire->driver->name ?? '—' }}</td>
                            <td><span class="badge rounded-pill bg-primary-subtle text-primary-emphasis">{{ \App\Models\Hire::TOUR_TYPES[$hire->tour_type] ?? $hire->tour_type }}</span></td>
                            <td class="text-muted" style="font-size: .8rem;">Rs. {{ number_format($hire->hire_full_value, 2) }}</td>
                            <td class="fw-semibold" style="color: #1baf7a; font-size: .8rem;">Rs. {{ number_format($hire->commission, 2) }}</td>
                            <td><span class="badge rounded-pill bg-light text-dark border">{{ $hire->status_label }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No hires for {{ $periodLabel }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card border-0 mb-2">
        <div class="card-header fw-semibold" style="font-size: .85rem;">Maintenance History</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Driver</th>
                        <th>Mileage</th>
                        <th>Cost</th>
                        <th>Bill</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($maintenanceRecords as $record)
                        <tr>
                            <td class="text-muted" style="font-size: .8rem;">{{ $record->recorded_at?->format('M j, Y') ?? $record->created_at->format('M j, Y') }}</td>
                            <td>{{ $record->type_label }}</td>
                            <td class="text-muted" style="font-size: .8rem;">{{ $record->driver->name ?? '—' }}</td>
                            <td class="text-muted" style="font-size: .8rem;">{{ $record->mileage ? number_format($record->mileage).' km' : '—' }}</td>
                            <td class="text-muted" style="font-size: .8rem;">Rs. {{ number_format($record->cost, 2) }}</td>
                            <td>
                                @if ($record->bill_url)
                                    <a href="{{ $record->bill_url }}" target="_blank" rel="noopener" class="btn btn-link btn-sm p-0" style="font-size: .75rem;">
                                        <i class="bi bi-receipt me-1"></i>View
                                    </a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No maintenance recorded for this vehicle yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($leasings->isNotEmpty())
        <div class="card border-0">
            <div class="card-header fw-semibold" style="font-size: .85rem;">Leasing &amp; Loans</div>
            <div class="card-body d-flex flex-column gap-3">
                @foreach ($leasings as $leasing)
                    <div class="border rounded p-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="fw-semibold" style="font-size: .85rem;">{{ $leasing->company }} &middot; {{ $leasing->type_label }}</div>
                            @php
                                $statusColor = match ($leasing->status) {
                                    'active' => 'success',
                                    'completed' => 'secondary',
                                    default => 'danger',
                                };
                            @endphp
                            <span class="badge rounded-pill bg-{{ $statusColor }}-subtle text-{{ $statusColor }}-emphasis">{{ $leasing->status_label }}</span>
                        </div>
                        <div class="row row-cols-2 row-cols-md-4 g-2 mb-2">
                            <div class="col">
                                <div class="text-muted" style="font-size: .7rem;">Loan Amount</div>
                                <div class="fw-semibold" style="font-size: .82rem;">Rs. {{ number_format($leasing->loan_amount, 2) }}</div>
                            </div>
                            <div class="col">
                                <div class="text-muted" style="font-size: .7rem;">Balance Remaining</div>
                                <div class="fw-semibold" style="font-size: .82rem;">Rs. {{ number_format($leasing->balance_remaining, 2) }}</div>
                            </div>
                            <div class="col">
                                <div class="text-muted" style="font-size: .7rem;">Monthly Installment</div>
                                <div class="fw-semibold" style="font-size: .82rem;">Rs. {{ number_format($leasing->monthly_installment, 2) }}</div>
                            </div>
                            <div class="col">
                                <div class="text-muted" style="font-size: .7rem;">Settlements Made</div>
                                <div class="fw-semibold" style="font-size: .82rem;">{{ $leasing->settlements->count() }}</div>
                            </div>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-success" role="progressbar" style="width: {{ $leasing->progress_percent }}%;"></div>
                        </div>
                        <div class="text-muted mt-1" style="font-size: .7rem;">{{ $leasing->progress_percent }}% paid off</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
@endsection

@push('styles')
    <style>
        .vehicle-trend-chart-container { position: relative; height: 300px; }
        .vehicle-stat-card-body { padding: .8rem .9rem; }
        .vehicle-stat-icon { width: 26px; height: 26px; font-size: .75rem; border-radius: .45rem; }
        .vehicle-stat-label { font-size: .72rem; font-weight: 600; }
        .vehicle-stat-value { font-size: 1.05rem; margin-bottom: .2rem; white-space: nowrap; }
        .vehicle-stat-caption { font-size: .68rem; min-height: 1rem; }

        @media (max-width: 575.98px) {
            .vehicle-stat-card-body { padding: .6rem .7rem; }
            .vehicle-stat-value { font-size: .9rem; }
        }
    </style>
@endpush

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const canvas = document.getElementById('vehicleTrendChart');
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
