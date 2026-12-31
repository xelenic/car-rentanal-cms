@extends('layouts.admin')

@section('title', 'Expenses')
@section('subtitle', 'Fuel, foods, room, parking and highway costs — driver-wise, hire-wise, and logged without a hire.')

@section('content')
    <div class="row row-cols-1 row-cols-md-3 g-2 mb-2">
        <div class="col">
            <div class="card border-0 profit-card-clickable" role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#modal-expenses-total">
                <div class="card-body d-flex align-items-center gap-2">
                    <div class="stat-icon" style="background: #fdeee7; color: #c95a26;">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Total Expenses
                            <i class="bi bi-info-circle ms-1" title="Click for the full calculation"></i>
                        </div>
                        <div class="fs-5 fw-bold">Rs. {{ number_format($totalExpenses, 2) }}</div>
                        <div class="text-muted" style="font-size: .7rem;">{{ number_format($recordCount) }} record{{ $recordCount === 1 ? '' : 's' }}</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 profit-card-clickable" role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#modal-expenses-with-hire">
                <div class="card-body d-flex align-items-center gap-2">
                    <div class="stat-icon" style="background: #eaf2fc; color: #2a78d6;">
                        <i class="bi bi-journal-check"></i>
                    </div>
                    <div>
                        <div class="text-muted small">With Hire
                            <i class="bi bi-info-circle ms-1" title="Click for the full calculation"></i>
                        </div>
                        <div class="fs-5 fw-bold">Rs. {{ number_format($withHireTotal, 2) }}</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 profit-card-clickable" role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#modal-expenses-without-hire">
                <div class="card-body d-flex align-items-center gap-2">
                    <div class="stat-icon" style="background: #fdeee4; color: #b5551a;">
                        <i class="bi bi-person-badge"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Without Hire
                            <i class="bi bi-info-circle ms-1" title="Click for the full calculation"></i>
                        </div>
                        <div class="fs-5 fw-bold">Rs. {{ number_format($withoutHireTotal, 2) }}</div>
                        <div class="text-muted" style="font-size: .7rem;">Logged directly by driver</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('styles')
        <style>
            .profit-card-clickable { cursor: pointer; }
        </style>
    @endpush

    <x-modal id="modal-expenses-total" title="Total Expenses — Full Calculation">
        <div class="d-flex flex-column gap-2">
            @forelse ($byCategory as $category => $amount)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">{{ $categories[$category] ?? ucfirst($category) }}</span>
                    <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($amount, 2) }}</span>
                </div>
            @empty
                <div class="text-muted text-center py-2" style="font-size: .85rem;">No expenses match the current filter.</div>
            @endforelse
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Total Expenses</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($totalExpenses, 2) }}</span>
            </div>
            <div class="text-muted mt-2" style="font-size: .72rem;">
                Every expense matching the current filter, by category — With Hire (Rs. {{ number_format($withHireTotal, 2) }})
                + Without Hire (Rs. {{ number_format($withoutHireTotal, 2) }}) = Rs. {{ number_format($totalExpenses, 2) }}.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-expenses-with-hire" title="With Hire — Full Calculation">
        <div class="d-flex flex-column gap-2">
            @forelse ($byDriver->filter(fn ($row) => $row['total'] - $row['without_hire_total'] > 0) as $row)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">{{ $row['driver']->name }}</span>
                    <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($row['total'] - $row['without_hire_total'], 2) }}</span>
                </div>
            @empty
                <div class="text-muted text-center py-2" style="font-size: .85rem;">No expenses tied to a hire match the current filter.</div>
            @endforelse
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">With Hire</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($withHireTotal, 2) }}</span>
            </div>
            <div class="text-muted mt-2" style="font-size: .72rem;">
                Every expense tied to a specific hire, by the driver who logged it, added up.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="modal-expenses-without-hire" title="Without Hire — Full Calculation">
        <div class="d-flex flex-column gap-2">
            @forelse ($byDriver->filter(fn ($row) => $row['without_hire_total'] > 0) as $row)
                <div class="d-flex align-items-center justify-content-between">
                    <span style="font-size: .85rem;">{{ $row['driver']->name }}</span>
                    <span class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($row['without_hire_total'], 2) }}</span>
                </div>
            @empty
                <div class="text-muted text-center py-2" style="font-size: .85rem;">No expenses logged without a hire match the current filter.</div>
            @endforelse
            <div class="d-flex align-items-center justify-content-between border-top pt-2">
                <span class="fw-bold">Without Hire</span>
                <span class="fw-bold" style="font-size: 1.1rem;">Rs. {{ number_format($withoutHireTotal, 2) }}</span>
            </div>
            <div class="text-muted mt-2" style="font-size: .72rem;">
                Every expense logged directly by a driver, not tied to any hire, by driver, added up.
            </div>
        </div>
        <x-slot:footer>
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    <div class="card border-0 mb-2">
        <div class="card-header">
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                <div class="position-relative" style="max-width: 220px; flex: 1 1 180px;">
                    <i class="bi bi-search position-absolute" style="left: .65rem; top: 50%; transform: translateY(-50%); color: #a3aab8; font-size: .8rem;"></i>
                    <input type="search" name="search" value="{{ $search }}" class="form-control" style="padding-left: 1.85rem;" placeholder="Search driver...">
                </div>

                <select name="driver_id" class="form-select" style="max-width: 170px;" onchange="this.form.submit()">
                    <option value="">All Drivers</option>
                    @foreach ($drivers as $driver)
                        <option value="{{ $driver->id }}" {{ (string) $selectedDriverId === (string) $driver->id ? 'selected' : '' }}>{{ $driver->name }}</option>
                    @endforeach
                </select>

                <select name="category" class="form-select" style="max-width: 160px;" onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" {{ $selectedCategory === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <select name="attribution" class="form-select" style="max-width: 160px;" onchange="this.form.submit()">
                    <option value="">With & Without Hire</option>
                    <option value="with_hire" {{ $selectedAttribution === 'with_hire' ? 'selected' : '' }}>With Hire Only</option>
                    <option value="without_hire" {{ $selectedAttribution === 'without_hire' ? 'selected' : '' }}>Without Hire Only</option>
                </select>

                <select name="year" class="form-select" style="max-width: 110px;" onchange="this.form.submit()">
                    <option value="">All Years</option>
                    @foreach ($availableYears as $year)
                        <option value="{{ $year }}" {{ (string) $selectedYear === (string) $year ? 'selected' : '' }}>{{ $year }}</option>
                    @endforeach
                </select>

                <select name="month" class="form-select" style="max-width: 140px;" onchange="this.form.submit()">
                    <option value="">All Months</option>
                    @foreach ($monthsByYear[$selectedYear] ?? [] as $month)
                        <option value="{{ $month }}" {{ (string) $selectedMonth === (string) $month ? 'selected' : '' }}>{{ \Carbon\Carbon::create()->month($month)->format('F') }}</option>
                    @endforeach
                </select>

                @if ($selectedDriverId || $selectedCategory || $selectedAttribution || $selectedYear || $selectedMonth || $search)
                    <a href="{{ route('admin.expenses.index') }}" class="btn btn-light border">Clear</a>
                @endif
            </form>
        </div>
    </div>

    <div class="card border-0 mb-2">
        <div class="card-header">
            <span class="fw-semibold">Trend &middot; Last 6 Months</span>
        </div>
        <div class="card-body">
            @if (collect($trend)->sum('with_hire') + collect($trend)->sum('without_hire') == 0)
                <div class="text-center text-muted py-5">
                    <i class="bi bi-graph-up fs-3 d-block mb-2"></i>
                    No expenses recorded yet — the trend will fill in once there's data to chart.
                </div>
            @else
                <div style="position: relative; height: 300px;">
                    <canvas id="expenseTrendChart"></canvas>
                </div>
            @endif
        </div>
    </div>

    @if ($byCategory->isNotEmpty())
        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-2 mb-2">
            @foreach ($byCategory as $category => $amount)
                <div class="col">
                    <div class="card border-0">
                        <div class="card-body py-2 px-3">
                            <div class="text-muted" style="font-size: .68rem;">{{ $categories[$category] ?? $category }}</div>
                            <div class="fw-semibold" style="font-size: .85rem;">Rs. {{ number_format($amount, 2) }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="row g-2">
        <div class="col-lg-6">
            <div class="card border-0 h-100">
                <div class="card-header">
                    <span class="fw-semibold">By Driver</span>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Driver</th>
                                <th>Records</th>
                                <th>Without Hire</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($byDriver as $row)
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <x-avatar :name="$row['driver']->name" :size="26" />
                                            <span class="fw-semibold" style="font-size: .8rem;">{{ $row['driver']->name }}</span>
                                        </div>
                                    </td>
                                    <td class="text-muted">{{ $row['count'] }}</td>
                                    <td class="text-muted">
                                        @if ($row['without_hire_total'] > 0)
                                            Rs. {{ number_format($row['without_hire_total'], 2) }}
                                        @else
                                            &mdash;
                                        @endif
                                    </td>
                                    <td class="fw-semibold" style="font-size: .82rem;">Rs. {{ number_format($row['total'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">No expenses found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card border-0 h-100">
                <div class="card-header">
                    <span class="fw-semibold">By Hire</span>
                </div>
                <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Hire</th>
                                <th>Driver</th>
                                <th>Records</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($byHire as $row)
                                <tr>
                                    <td>
                                        <div class="fw-semibold" style="font-size: .8rem;">#{{ $row['hire']->id }}</div>
                                        <div class="text-muted" style="font-size: .72rem;">{{ \App\Models\Hire::TOUR_TYPES[$row['hire']->tour_type] ?? $row['hire']->tour_type }} &middot; {{ $row['hire']->created_at->format('M j, Y') }}</div>
                                    </td>
                                    <td class="text-muted" style="font-size: .8rem;">{{ $row['driver']->name ?? '—' }}</td>
                                    <td class="text-muted">{{ $row['count'] }}</td>
                                    <td class="fw-semibold" style="font-size: .82rem;">Rs. {{ number_format($row['total'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">No hire-tied expenses found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 mt-2">
        <div class="card-header d-flex align-items-center justify-content-between">
            <span class="fw-semibold">Without Hire</span>
            <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">Logged directly from the Options page, not tied to a hire</span>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Driver</th>
                        <th>Category</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th class="text-end">Bill</th>
                        @canany(['hires.update', 'hires.delete'])
                            <th class="text-end">Actions</th>
                        @endcanany
                    </tr>
                </thead>
                <tbody>
                    @forelse ($withoutHireExpenses as $expense)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <x-avatar :name="$expense->driver->name ?? '—'" :size="26" />
                                    <span class="fw-semibold" style="font-size: .8rem;">{{ $expense->driver->name ?? '—' }}</span>
                                </div>
                            </td>
                            <td>
                                <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">{{ $categories[$expense->category] ?? $expense->category }}</span>
                            </td>
                            <td class="fw-semibold" style="font-size: .82rem;">Rs. {{ number_format($expense->amount, 2) }}</td>
                            <td class="text-muted" style="font-size: .8rem;">{{ $expense->created_at->format('M j, Y') }}</td>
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
                            <td colspan="{{ auth()->user()->canAny(['hires.update', 'hires.delete']) ? 6 : 5 }}" class="text-center text-muted py-4">
                                <i class="bi bi-person-badge fs-4 d-block mb-1"></i>
                                No expenses logged without a hire yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('hires.update')
        @foreach ($withoutHireExpenses as $expense)
            <x-modal id="modal-edit-expense-{{ $expense->id }}" title="Edit Expense">
                <form id="form-edit-expense-{{ $expense->id }}" method="POST" action="{{ route('admin.expenses.update', $expense) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label for="edit-expense-{{ $expense->id }}-category" class="form-label">Category</label>
                            <select id="edit-expense-{{ $expense->id }}-category" name="category" class="form-select" required>
                                @foreach ($categories as $key => $label)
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

    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
        <script>
            (function () {
                const canvas = document.getElementById('expenseTrendChart');
                if (!canvas) return;

                const trend = @json($trend);

                const series = [
                    { key: 'with_hire', label: 'With Hire', color: '#2a78d6' },
                    { key: 'without_hire', label: 'Without Hire', color: '#eb6834' },
                ];

                const money = (value, decimals = 0) => 'Rs. ' + Number(value).toLocaleString(undefined, {
                    minimumFractionDigits: decimals,
                    maximumFractionDigits: decimals,
                });

                // Direct end-of-line labels in neutral ink — the line itself
                // (right beside the label) carries identity, matching the
                // dashboard's trend chart.
                const endLabelsPlugin = {
                    id: 'endLabels',
                    afterDatasetsDraw(chart) {
                        const { ctx } = chart;
                        const items = [];

                        chart.data.datasets.forEach((dataset, i) => {
                            const meta = chart.getDatasetMeta(i);
                            if (meta.hidden) return;
                            const point = meta.data[meta.data.length - 1];
                            const value = dataset.data[dataset.data.length - 1];
                            if (!point || value == null) return;
                            items.push({ x: point.x, y: point.y, value });
                        });

                        items.sort((a, b) => a.y - b.y);
                        const minGap = 14;
                        for (let i = 1; i < items.length; i++) {
                            if (items[i].y - items[i - 1].y < minGap) {
                                items[i].y = items[i - 1].y + minGap;
                            }
                        }

                        ctx.save();
                        ctx.font = '600 11px system-ui, -apple-system, "Segoe UI", sans-serif';
                        ctx.fillStyle = '#52514e';
                        ctx.textBaseline = 'middle';
                        items.forEach((item) => ctx.fillText(money(item.value), item.x + 10, item.y));
                        ctx.restore();
                    },
                };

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
                        layout: { padding: { right: 70 } },
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: {
                                position: 'top',
                                align: 'start',
                                labels: {
                                    usePointStyle: true,
                                    pointStyle: 'line',
                                    boxWidth: 24,
                                    boxHeight: 2,
                                    color: '#52514e',
                                    font: { size: 12, weight: '600' },
                                    padding: 16,
                                },
                            },
                            tooltip: {
                                backgroundColor: '#0b0b0b',
                                padding: 10,
                                titleFont: { size: 12, weight: '600' },
                                bodyFont: { size: 12 },
                                callbacks: {
                                    label: (ctx) => ' ' + ctx.dataset.label + ':  ' + money(ctx.parsed.y, 2),
                                },
                            },
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: { color: '#e1e0d9', drawTicks: false },
                                border: { display: false },
                                ticks: { color: '#898781', font: { size: 11 }, callback: (v) => money(v) },
                            },
                            x: {
                                grid: { display: false },
                                border: { color: '#c3c2b7' },
                                ticks: { color: '#898781', font: { size: 11 } },
                            },
                        },
                    },
                    plugins: [endLabelsPlugin],
                });
            })();
        </script>
    @endpush
@endsection
