import 'package:flutter/material.dart';

import '../models/admin_user.dart';
import '../models/hire.dart';
import '../models/hire_period.dart';
import '../models/hire_tab.dart';
import '../models/reference_data.dart';
import '../models/vehicle.dart';
import '../models/vehicle_maintenance_record.dart';
import '../services/api_client.dart';
import '../theme/app_theme.dart';
import '../util/format.dart';
import '../widgets/hire_card.dart';
import '../widgets/menu_card.dart';
import '../widgets/state_views.dart';
import '../widgets/vehicle_maintenance_tab.dart';
import '../widgets/vehicle_style.dart';
import 'add_vehicle_screen.dart';
import 'hire_form_screen.dart';
import 'hire_detail_screen.dart';

/// One vehicle in full: its details and numbers up top, then a grid of cards
/// — its hires by status (All, Today, Scheduled, Completed, Cancelled) and
/// its maintenance log (Vehicle Repair, Vehicle Parts, Vehicle Service,
/// Revenue License, Insurance, Leasing) — each its own standalone page one
/// tap away, the same shortcut-grid pattern DriverDetailScreen and
/// HiresScreen use for their own sections — plus a filter to one month or
/// year (for the hire cards only), and a button to book a new hire for it.
class VehicleDetailScreen extends StatefulWidget {
  const VehicleDetailScreen({super.key, required this.vehicle, this.user});

  /// What the home screen already knew — shown straight away while a fresh copy loads.
  final Vehicle vehicle;

  /// Who is looking — decides whether New Hire is offered, and whether a
  /// hire's page offers Edit and Delete.
  final AdminUser? user;

  @override
  State<VehicleDetailScreen> createState() => _VehicleDetailScreenState();
}

class _VehicleDetailScreenState extends State<VehicleDetailScreen> {
  late Vehicle _vehicle = widget.vehicle;

  /// Bumped to make a reopened tab load again from the top (after a hire is
  /// created or the filter changes).
  int _epoch = 0;

  /// The month or year the page is narrowed to; null shows all time.
  HirePeriod? _period;

  /// Every maintenance type's record count, for the menu's badges — comes
  /// from one unfiltered fetch (independent of the hire period filter,
  /// which only narrows the hire-status cards).
  Map<String, int> _maintenanceCounts = const {};

  bool get _canCreateHires => widget.user?.canCreateHires ?? false;
  bool get _canEdit => widget.user?.canUpdateVehicles ?? false;
  bool get _canDelete => widget.user?.canDeleteVehicles ?? false;

  @override
  void initState() {
    super.initState();
    _reloadVehicle();
    _loadMaintenanceCounts();
  }

  /// Best effort — a failure just leaves the maintenance cards' badges at
  /// whatever they last had.
  Future<void> _loadMaintenanceCounts() async {
    try {
      final records = await ApiClient.instance.fetchVehicleMaintenanceRecords(_vehicle.id);
      if (!mounted) return;
      final counts = <String, int>{};
      for (final record in records) {
        counts[record.type] = (counts[record.type] ?? 0) + 1;
      }
      setState(() => _maintenanceCounts = counts);
    } catch (_) {
      // Keep the counts we have.
    }
  }

  /// Refreshes the numbers and tab counts. A failure keeps what's shown.
  Future<void> _reloadVehicle() async {
    try {
      final period = _period;
      final fresh = await ApiClient.instance.fetchVehicle(_vehicle.id, period: period);
      // A filter picked while this was loading has its own request in flight.
      if (mounted && period == _period) setState(() => _vehicle = fresh);
    } catch (_) {
      // Keep the numbers we have.
    }
  }

  /// Opens one status's hires as its own page — mirrors
  /// DriverDetailScreen's own "tap a section, open its page" pattern.
  Future<void> _openTab(HireTab tab) async {
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: Text('${tab.label} · ${_vehicle.model}')),
        body: _VehicleHiresTab(
          key: ValueKey('${tab.apiValue}-$_epoch'),
          vehicleId: _vehicle.id,
          tab: tab,
          period: _period,
          user: widget.user,
          onChanged: _reloadVehicle,
        ),
      ),
    ));
    if (mounted) _reloadVehicle();
  }

  /// Opens one maintenance type's records as its own page — same pattern as
  /// _openTab, just for Repair/Parts/Service/Revenue License/Insurance/Leasing
  /// instead of a hire status.
  Future<void> _openMaintenanceTab(String type) async {
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => VehicleMaintenanceTab(
        vehicleId: _vehicle.id,
        type: type,
        color: _maintenanceColor(type),
        user: widget.user,
        onChanged: _loadMaintenanceCounts,
      ),
    ));
  }

  Future<void> _newHire() async {
    final created = await Navigator.of(context).push<Hire>(
      MaterialPageRoute(
        builder: (_) => HireFormScreen(vehicle: NamedOption(id: _vehicle.id, name: _vehicle.model)),
      ),
    );
    if (created == null || !mounted) return;

    // Show the new hire even if it falls outside the month being viewed.
    setState(() {
      _period = null;
      _epoch++;
    });
    await _reloadVehicle();
    if (!mounted) return;
    await _openTab(tabOfNewHire(created));
  }

  Future<void> _pickPeriod() async {
    final choice = await showModalBottomSheet<_PeriodChoice>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.surface,
      showDragHandle: true,
      builder: (_) => _PeriodSheet(vehicleId: _vehicle.id, current: _period),
    );
    if (choice == null || !mounted) return;
    _setPeriod(choice.period);
  }

  void _setPeriod(HirePeriod? period) {
    if (period == _period) return;
    setState(() {
      _period = period;
      _epoch++;
    });
    _reloadVehicle();
  }

  Future<void> _editVehicle() async {
    final updated = await Navigator.of(context).push<Vehicle>(
      MaterialPageRoute(builder: (_) => AddVehicleScreen(vehicle: _vehicle)),
    );
    if (updated == null || !mounted) return;

    setState(() => _vehicle = updated);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('${updated.model} updated.')));
  }

  Future<void> _deleteVehicle() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('Delete "${_vehicle.model}"?'),
        content: const Text('This can\'t be undone. Its past hires keep their records, but no longer point at this vehicle.'),
        actions: [
          TextButton(
            key: const Key('keep-vehicle'),
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Keep it'),
          ),
          TextButton(
            key: const Key('confirm-delete-vehicle'),
            style: TextButton.styleFrom(foregroundColor: AppColors.danger),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    try {
      await ApiClient.instance.deleteVehicle(_vehicle.id);
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(const SnackBar(content: Text('Could not reach the server. Nothing was deleted.')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_vehicle.model),
        actions: [
          IconButton(
            key: const Key('period-filter'),
            tooltip: 'Filter by month',
            icon: Badge(
              isLabelVisible: _period != null,
              smallSize: 8,
              child: const Icon(Icons.filter_list_rounded),
            ),
            onPressed: _pickPeriod,
          ),
          if (_canEdit || _canDelete)
            PopupMenuButton<String>(
              key: const Key('vehicle-menu'),
              tooltip: 'More',
              onSelected: (value) => value == 'edit' ? _editVehicle() : _deleteVehicle(),
              itemBuilder: (_) => [
                if (_canEdit) const PopupMenuItem(value: 'edit', child: Text('Edit')),
                if (_canDelete)
                  PopupMenuItem(value: 'delete', child: Text('Delete', style: TextStyle(color: AppColors.danger))),
              ],
            ),
        ],
      ),
      floatingActionButton: _canCreateHires
          ? FloatingActionButton.extended(
              key: const Key('new-hire'),
              onPressed: _newHire,
              icon: const Icon(Icons.add_rounded),
              label: const Text('New Hire'),
            )
          : null,
      body: Column(
        children: [
          _VehicleHeader(vehicle: _vehicle, showThisMonth: _period == null),
          if (_period != null) _PeriodBar(period: _period!, onClear: () => _setPeriod(null)),
          Expanded(
            child: GridView.builder(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
              itemCount: _menuItems.length,
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                mainAxisSpacing: 14,
                crossAxisSpacing: 14,
                childAspectRatio: 1.05,
              ),
              itemBuilder: (context, index) {
                final item = _menuItems[index];
                return MenuCard(key: Key('tab-${item.key}'), item: item);
              },
            ),
          ),
        ],
      ),
    );
  }

  /// Built fresh on every build (not cached) so its colors always reflect
  /// whichever theme is active right now — see AppColors in theme/app_theme.dart.
  List<MenuCardItem> get _menuItems => [
        for (final tab in HireTab.values)
          MenuCardItem(
            key: tab.apiValue,
            label: tab.label,
            icon: _hireTabIcon(tab),
            color: hireTabColor(tab),
            count: _vehicle.stats.counts.of(tab),
            onTap: () => _openTab(tab),
          ),
        for (final type in vehicleMaintenanceTypes.keys)
          MenuCardItem(
            key: type,
            label: vehicleMaintenanceTypes[type]!,
            icon: _maintenanceIcon(type),
            color: _maintenanceColor(type),
            count: _maintenanceCounts[type] ?? 0,
            onTap: () => _openMaintenanceTab(type),
          ),
      ];
}

IconData _hireTabIcon(HireTab tab) => switch (tab) {
      HireTab.all => Icons.event_note_rounded,
      HireTab.today => Icons.today_rounded,
      HireTab.scheduled => Icons.event_available_rounded,
      HireTab.completed => Icons.check_circle_outline_rounded,
      HireTab.cancelled => Icons.cancel_outlined,
    };

IconData _maintenanceIcon(String type) => switch (type) {
      'repair' => Icons.handyman_rounded,
      'parts' => Icons.settings_input_component_rounded,
      'service' => Icons.build_circle_rounded,
      'revenue_license' => Icons.assignment_rounded,
      'insurance' => Icons.shield_rounded,
      'leasing' => Icons.handshake_rounded,
      _ => Icons.receipt_long_rounded,
    };

Color _maintenanceColor(String type) => switch (type) {
      'repair' => const Color(0xFFDC2626),
      'parts' => const Color(0xFF9333EA),
      'service' => const Color(0xFF2563EB),
      'revenue_license' => const Color(0xFFCA8A04),
      'insurance' => const Color(0xFF059669),
      'leasing' => const Color(0xFFEA580C),
      _ => AppColors.textMuted,
    };

/// The vehicle's model facts and money totals, kept short so the lists below
/// get the screen.
class _VehicleHeader extends StatelessWidget {
  const _VehicleHeader({required this.vehicle, required this.showThisMonth});

  final Vehicle vehicle;

  /// The current month's line only makes sense next to all-time totals.
  final bool showThisMonth;

  @override
  Widget build(BuildContext context) {
    final stats = vehicle.stats;

    return Container(
      key: const Key('vehicle-header'),
      width: double.infinity,
      color: AppColors.surface,
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                '${countOf(vehicle.seats, 'seat')} · ${countOf(vehicle.pax, 'passenger')}',
                style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
              ),
              Pill(label: vehicle.condition, color: conditionColor(vehicle.condition)),
              if (stats.counts.running > 0)
                Pill(
                  label: '${stats.counts.running} running now',
                  color: AppColors.info,
                  icon: Icons.play_circle_fill_rounded,
                ),
            ],
          ),
          if (vehicle.description != null) ...[
            const SizedBox(height: 6),
            Text(
              vehicle.description!,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(fontSize: 12.5, color: AppColors.textMuted),
            ),
          ],
          const SizedBox(height: 12),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _stat('Hires', '${stats.hireCount}')),
                const SizedBox(width: 8),
                Expanded(child: _stat('Hire value', formatRsShort(stats.hireFullValueTotal))),
              ],
            ),
          ),
          const SizedBox(height: 8),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _stat('Our value', formatRsShort(stats.ourHireValueTotal))),
                const SizedBox(width: 8),
                Expanded(child: _stat('Commission', formatRsShort(stats.commissionTotal))),
              ],
            ),
          ),
          const SizedBox(height: 8),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(
                  child: _stat(
                    'Credit hires',
                    formatRsShort(stats.creditHireValueTotal),
                    paid: stats.creditHirePaidTotal,
                    pending: stats.creditHirePendingTotal,
                  ),
                ),
                const SizedBox(width: 8),
                const Expanded(child: SizedBox()),
              ],
            ),
          ),
          if (showThisMonth) ...[
            const SizedBox(height: 8),
            Text(
              'This month · ${countOf(stats.monthHireCount, 'hire')} · ${formatRs(stats.monthHireFullValueTotal)}',
              style: TextStyle(fontSize: 12, color: AppColors.textMuted),
            ),
          ],
        ],
      ),
    );
  }

  /// Plain label + value — two to a row gives each one enough room for a
  /// full "Rs. 358,000" without the value having to shrink to fit. [paid]
  /// and [pending] (only given for "Credit hires") add two small lines
  /// below splitting that value by whether it's since been settled via a
  /// HirePayment — paid + pending always sums back to [value].
  Widget _stat(String label, String value, {double? paid, double? pending}) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Text(label, style: TextStyle(fontSize: 11.5, color: AppColors.textMuted)),
        const SizedBox(height: 2),
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.centerLeft,
          child: Text(value, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14.5)),
        ),
        if (paid != null && pending != null) ...[
          const SizedBox(height: 2),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              'Paid ${formatRsShort(paid)}',
              style: TextStyle(fontSize: 10, color: AppColors.success, fontWeight: FontWeight.w700),
            ),
          ),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              'Pending ${formatRsShort(pending)}',
              style: TextStyle(fontSize: 10, color: AppColors.danger, fontWeight: FontWeight.w700),
            ),
          ),
        ],
      ],
    );
  }
}

/// One status's list of hires, as its own page: loads its first page when
/// opened, and pages as you scroll.
class _VehicleHiresTab extends StatefulWidget {
  const _VehicleHiresTab({
    super.key,
    required this.vehicleId,
    required this.tab,
    required this.onChanged,
    this.period,
    this.user,
  });

  final int vehicleId;
  final HireTab tab;
  final HirePeriod? period;
  final AdminUser? user;

  /// Called after a pull-to-refresh or a visit to a hire, so the vehicle's
  /// numbers follow.
  final VoidCallback onChanged;

  @override
  State<_VehicleHiresTab> createState() => _VehicleHiresTabState();
}

class _VehicleHiresTabState extends State<_VehicleHiresTab> {
  List<Hire> _hires = [];
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load({bool silent = false}) async {
    setState(() {
      if (!silent) _loading = true;
      _error = null;
    });

    try {
      final page = await ApiClient.instance.fetchVehicleHires(widget.vehicleId, tab: widget.tab, period: widget.period);
      if (!mounted) return;
      setState(() {
        _hires = page.hires;
        _hasMore = page.hasMore;
        _page = page.currentPage;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not reach the server. Pull down to retry.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || !_hasMore) return;
    setState(() => _loadingMore = true);

    try {
      final page = await ApiClient.instance.fetchVehicleHires(
        widget.vehicleId,
        tab: widget.tab,
        page: _page + 1,
        period: widget.period,
      );
      if (!mounted) return;
      final known = _hires.map((h) => h.id).toSet();
      setState(() {
        _hires = [..._hires, ...page.hires.where((h) => !known.contains(h.id))];
        _hasMore = page.hasMore;
        _page = page.currentPage;
      });
    } catch (_) {
      // Silent — scrolling to the end again retries.
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  Future<void> _refresh() async {
    await _load(silent: true);
    widget.onChanged();
  }

  Future<void> _open(Hire hire) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HireDetailScreen(hireId: hire.id, user: widget.user)),
    );
    if (!mounted) return;
    _refresh();
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null) {
      return RefreshIndicator(
        onRefresh: _refresh,
        child: ErrorState(message: _error!, onRetry: _load),
      );
    }

    if (_hires.isEmpty) {
      return RefreshIndicator(
        onRefresh: _refresh,
        child: EmptyState(
          title: widget.tab.emptyTitle,
          message: widget.period == null ? widget.tab.emptyText : 'None in ${widget.period!.label}.',
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _refresh,
      child: NotificationListener<ScrollNotification>(
        onNotification: (notification) {
          if (notification.metrics.pixels >= notification.metrics.maxScrollExtent - 240) {
            _loadMore();
          }
          return false;
        },
        child: ListView.separated(
          key: PageStorageKey('hires-${widget.tab.apiValue}'),
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 96),
          itemCount: _hires.length + (_hasMore ? 1 : 0),
          separatorBuilder: (_, _) => const SizedBox(height: 10),
          itemBuilder: (context, index) {
            if (index >= _hires.length) {
              return const Padding(
                padding: EdgeInsets.symmetric(vertical: 16),
                child: Center(child: CircularProgressIndicator(strokeWidth: 2.4)),
              );
            }
            final hire = _hires[index];
            return HireCard(hire: hire, onTap: () => _open(hire));
          },
        ),
      ),
    );
  }
}


/// "September 2026 ✕" — the filter that is on, and a way to drop it.
class _PeriodBar extends StatelessWidget {
  const _PeriodBar({required this.period, required this.onClear});

  final HirePeriod period;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const Key('period-bar'),
      width: double.infinity,
      color: AppColors.surface,
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
      child: Align(
        alignment: Alignment.centerLeft,
        child: InputChip(
          avatar: Icon(Icons.event_rounded, size: 16, color: AppColors.primary),
          label: Text(period.label),
          onDeleted: onClear,
          deleteButtonTooltipMessage: 'Show all time',
          backgroundColor: AppColors.surfaceElevated,
          side: BorderSide(color: AppColors.primary),
          labelStyle: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w700, fontSize: 12.5),
        ),
      ),
    );
  }
}

/// What the filter sheet answers with: a period, or null for "all time" —
/// distinct from dismissing the sheet, which answers nothing at all.
class _PeriodChoice {
  const _PeriodChoice(this.period);

  final HirePeriod? period;
}

/// The month/year picker, offering only periods this vehicle has hires in.
class _PeriodSheet extends StatefulWidget {
  const _PeriodSheet({required this.vehicleId, required this.current});

  final int vehicleId;
  final HirePeriod? current;

  @override
  State<_PeriodSheet> createState() => _PeriodSheetState();
}

class _PeriodSheetState extends State<_PeriodSheet> {
  PeriodOptions? _options;
  bool _loading = true;
  String? _error;

  int? _year;
  int? _month;

  static const _monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  @override
  void initState() {
    super.initState();
    _year = widget.current?.year;
    _month = widget.current?.month;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final options = await ApiClient.instance.fetchVehiclePeriods(widget.vehicleId);
      if (!mounted) return;
      setState(() {
        _options = options;
        // A period that no longer has hires can't be selected in its dropdown.
        if (!options.years.contains(_year)) {
          _year = null;
          _month = null;
        } else if (_month != null && !options.monthsOf(_year!).contains(_month)) {
          _month = null;
        }
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not load the months. Try again.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _apply() {
    Navigator.of(context).pop(_PeriodChoice(_year == null ? null : HirePeriod(_year!, _month)));
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, 16 + MediaQuery.of(context).viewInsets.bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Filter by month', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
          const SizedBox(height: 14),
          if (_loading)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 24),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_error != null) ...[
            Text(_error!, style: TextStyle(color: AppColors.textSecondary)),
            const SizedBox(height: 12),
            OutlinedButton(onPressed: _load, child: const Text('Retry')),
          ] else if (_options!.years.isEmpty)
            Padding(
              padding: EdgeInsets.symmetric(vertical: 12),
              child: Text(
                'This vehicle has no hires yet, so there is nothing to filter.',
                style: TextStyle(color: AppColors.textSecondary),
              ),
            )
          else ...[
            DropdownButtonFormField<int?>(
              key: const Key('period-year'),
              initialValue: _year,
              decoration: const InputDecoration(labelText: 'Year'),
              items: [
                const DropdownMenuItem<int?>(value: null, child: Text('All time')),
                for (final year in _options!.years) DropdownMenuItem<int?>(value: year, child: Text('$year')),
              ],
              onChanged: (value) => setState(() {
                _year = value;
                _month = null;
              }),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<int?>(
              key: ValueKey('period-month-$_year'),
              initialValue: _month,
              decoration: const InputDecoration(labelText: 'Month'),
              items: [
                const DropdownMenuItem<int?>(value: null, child: Text('Whole year')),
                if (_year != null)
                  for (final month in _options!.monthsOf(_year!))
                    DropdownMenuItem<int?>(value: month, child: Text(_monthNames[month - 1])),
              ],
              onChanged: _year == null ? null : (value) => setState(() => _month = value),
            ),
            const SizedBox(height: 18),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    key: const Key('period-clear'),
                    onPressed: () => Navigator.of(context).pop(const _PeriodChoice(null)),
                    child: const Text('Show all time'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: ElevatedButton(
                    key: const Key('period-apply'),
                    onPressed: _apply,
                    child: const Text('Apply'),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
