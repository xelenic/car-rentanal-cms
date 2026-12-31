import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../models/admin_user.dart';
import '../models/dashboard_summary.dart';
import '../models/hire.dart';
import '../models/hire_tab.dart';
import '../models/reference_data.dart';
import '../services/api_client.dart';
import '../theme/app_theme.dart';
import '../util/format.dart';
import '../widgets/hire_card.dart';
import '../widgets/menu_card.dart';
import '../widgets/state_views.dart';
import '../widgets/vehicle_style.dart';
import 'hire_detail_screen.dart';
import 'hire_form_screen.dart';

/// One combination of the filter sheet's selections — driver, vehicle,
/// customer, payment type, payment status and a scheduled-date range, all
/// optional and independent.
class _HireFilters {
  const _HireFilters({
    this.driverId,
    this.vehicleId,
    this.customerId,
    this.paymentType,
    this.paymentStatus,
    this.dateFrom,
    this.dateTo,
  });

  final int? driverId;
  final int? vehicleId;
  final int? customerId;

  /// 'cash' or 'credit' — see Hire::PAYMENT_TYPES.
  final String? paymentType;

  /// 'unpaid', 'partial' or 'paid' — see Hire::getPaymentStatusAttribute().
  final String? paymentStatus;
  final DateTime? dateFrom;
  final DateTime? dateTo;

  bool get isEmpty =>
      driverId == null &&
      vehicleId == null &&
      customerId == null &&
      paymentType == null &&
      paymentStatus == null &&
      dateFrom == null &&
      dateTo == null;

  int get activeCount =>
      [driverId, vehicleId, customerId, paymentType, paymentStatus, dateFrom, dateTo].where((v) => v != null).length;
}

/// Every hire across the whole fleet, one tap away from the home screen —
/// unlike before, where a hire was only reachable by drilling into the
/// specific vehicle it belonged to. Same search + "Upcoming only" filter bar
/// as before, but Overview/All/Today/Scheduled/Completed/Cancelled are now a
/// grid of cards — each its own standalone page one tap away, the same
/// shortcut-grid pattern DriverDetailScreen uses for its own sections.
/// Booking a hire here opens HireFormScreen with no vehicle pre-selected
/// (its vehicle picker handles that already).
class HiresScreen extends StatefulWidget {
  const HiresScreen({super.key, this.user});

  final AdminUser? user;

  @override
  State<HiresScreen> createState() => _HiresScreenState();
}

class _HiresScreenState extends State<HiresScreen> {
  final _searchController = TextEditingController();
  Timer? _debounce;

  bool _upcomingOnly = false;
  _HireFilters _filters = const _HireFilters();
  ReferenceData? _reference;
  Map<String, int> _tabCounts = const {};

  /// Bumped whenever the search, "Upcoming" toggle or filter sheet changes,
  /// so a reopened status page loads from the top with the new combination.
  int _epoch = 0;

  bool get _searching => _searchController.text.trim().isNotEmpty;
  bool get _filtering => _searching || _upcomingOnly || !_filters.isEmpty;
  bool get _canCreate => widget.user?.canCreateHires ?? false;

  @override
  void initState() {
    super.initState();
    _loadReference();
    _loadTabCounts();
  }

  /// Populates the filter sheet's driver/vehicle/customer dropdowns. Best
  /// effort — if this fails, the sheet still opens, just without options.
  Future<void> _loadReference() async {
    try {
      final reference = await ApiClient.instance.fetchReferenceData();
      if (mounted) setState(() => _reference = reference);
    } catch (_) {
      // Ignored — filters degrade gracefully.
    }
  }

  /// Every status's hire count, for the grid's badges — any status's own
  /// hires fetch comes back with every status's count together, so one
  /// lightweight "All" fetch seeds them all without opening a page.
  Future<void> _loadTabCounts() async {
    try {
      final page = await ApiClient.instance.fetchHires(
        search: _searchController.text.trim(),
        upcoming: _upcomingOnly,
        driverId: _filters.driverId,
        vehicleId: _filters.vehicleId,
        customerId: _filters.customerId,
        paymentType: _filters.paymentType,
        paymentStatus: _filters.paymentStatus,
        dateFrom: _filters.dateFrom,
        dateTo: _filters.dateTo,
        tab: HireTab.all,
      );
      if (mounted) setState(() => _tabCounts = page.summary.tabCounts);
    } catch (_) {
      // Best effort — the grid's badges just keep whatever they last had.
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  void _reloadTabs() {
    setState(() => _epoch++);
    _loadTabCounts();
  }

  void _onSearchChanged(String _) {
    _debounce?.cancel();
    setState(() {}); // the clear button follows the text
    _debounce = Timer(const Duration(milliseconds: 400), _reloadTabs);
  }

  void _toggleUpcoming() {
    setState(() => _upcomingOnly = !_upcomingOnly);
    _reloadTabs();
  }

  Future<void> _openFilters() async {
    final result = await showModalBottomSheet<_HireFilters>(
      context: context,
      backgroundColor: AppColors.surface,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (_) => _HireFiltersSheet(reference: _reference, initial: _filters),
    );
    if (result != null && mounted) {
      setState(() {
        _filters = result;
        _epoch++;
      });
      _loadTabCounts();
    }
  }

  /// Opens one status's hires as its own page — mirrors
  /// DriverDetailScreen's and VehicleDetailScreen's own "tap a section, open
  /// its page" pattern.
  Future<void> _openTab(HireTab tab) async {
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: Text(tab.label)),
        body: _HiresListTab(
          key: ValueKey('${tab.apiValue}-$_epoch'),
          tab: tab,
          search: _searchController.text.trim(),
          upcoming: _upcomingOnly,
          filtering: _filtering,
          driverId: _filters.driverId,
          vehicleId: _filters.vehicleId,
          customerId: _filters.customerId,
          paymentType: _filters.paymentType,
          paymentStatus: _filters.paymentStatus,
          dateFrom: _filters.dateFrom,
          dateTo: _filters.dateTo,
          user: widget.user,
          onTabCounts: _onTabCounts,
        ),
      ),
    ));
  }

  Future<void> _openOverview() async {
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: const Text('Overview')),
        body: const _HiresOverviewTab(),
      ),
    ));
  }

  Future<void> _bookHire() async {
    final created = await Navigator.of(context).push<Hire>(
      MaterialPageRoute(builder: (_) => const HireFormScreen()),
    );
    if (created == null || !mounted) return;

    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Hire #${created.id} booked.')));
    setState(() => _epoch++);
    await _loadTabCounts();
    if (!mounted) return;
    await _openTab(tabOfNewHire(created));
  }

  /// Every status's hire count comes back on every status's own fetch (the
  /// server computes them together regardless of which one asked), so
  /// whichever status page loads or reloads keeps the grid's badges current.
  void _onTabCounts(Map<String, int> counts) {
    if (mounted) setState(() => _tabCounts = counts);
  }

  /// Built fresh on every build (not cached) so its colors always reflect
  /// whichever theme is active right now — see AppColors in theme/app_theme.dart.
  List<MenuCardItem> get _menuItems => [
        MenuCardItem(
          key: 'overview',
          label: 'Overview',
          icon: Icons.dashboard_rounded,
          color: AppColors.info,
          onTap: _openOverview,
        ),
        for (final tab in HireTab.values)
          MenuCardItem(
            key: tab.apiValue,
            label: tab.label,
            icon: _hireTabIcon(tab),
            color: hireTabColor(tab),
            count: _tabCounts[tab.apiValue] ?? 0,
            onTap: () => _openTab(tab),
          ),
      ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Hires'),
        actions: [
          IconButton(
            key: const Key('hire-filters'),
            tooltip: 'Filter',
            icon: Badge(
              isLabelVisible: _filters.activeCount > 0,
              label: Text('${_filters.activeCount}'),
              smallSize: 8,
              child: const Icon(Icons.filter_list_rounded),
            ),
            onPressed: _openFilters,
          ),
        ],
      ),
      floatingActionButton: _canCreate
          ? FloatingActionButton.extended(
              key: const Key('new-hire'),
              onPressed: _bookHire,
              icon: const Icon(Icons.add_rounded),
              label: const Text('New Hire'),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    key: const Key('hire-search'),
                    controller: _searchController,
                    onChanged: _onSearchChanged,
                    decoration: InputDecoration(
                      hintText: 'Search by customer or description…',
                      prefixIcon: const Icon(Icons.search_rounded, size: 20),
                      suffixIcon: _searching
                          ? IconButton(
                              tooltip: 'Clear',
                              icon: const Icon(Icons.clear_rounded, size: 18),
                              onPressed: () {
                                _searchController.clear();
                                _debounce?.cancel();
                                _reloadTabs();
                              },
                            )
                          : null,
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                FilterChip(
                  key: const Key('upcoming-only'),
                  label: const Text('Upcoming'),
                  selected: _upcomingOnly,
                  onSelected: (_) => _toggleUpcoming(),
                  showCheckmark: false,
                  selectedColor: AppColors.surfaceElevated,
                  backgroundColor: AppColors.surface,
                  side: BorderSide(color: _upcomingOnly ? AppColors.primary : AppColors.border),
                  labelStyle: TextStyle(
                    color: _upcomingOnly ? AppColors.primary : AppColors.textSecondary,
                    fontWeight: FontWeight.w600,
                    fontSize: 12.5,
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: GridView.builder(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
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
}

IconData _hireTabIcon(HireTab tab) => switch (tab) {
      HireTab.all => Icons.event_note_rounded,
      HireTab.today => Icons.today_rounded,
      HireTab.scheduled => Icons.event_available_rounded,
      HireTab.completed => Icons.check_circle_outline_rounded,
      HireTab.cancelled => Icons.cancel_outlined,
    };

/// One status's list of hires, as its own page: loads its first page when
/// opened, and pages as you scroll. Same search/upcoming/driver/vehicle/
/// customer/date filters as every status — mirrors VehicleDetailScreen's
/// own per-status page.
class _HiresListTab extends StatefulWidget {
  const _HiresListTab({
    super.key,
    required this.tab,
    required this.search,
    required this.upcoming,
    required this.filtering,
    required this.onTabCounts,
    this.driverId,
    this.vehicleId,
    this.customerId,
    this.paymentType,
    this.paymentStatus,
    this.dateFrom,
    this.dateTo,
    this.user,
  });

  final HireTab tab;
  final String search;
  final bool upcoming;

  /// Whether any search/upcoming/driver/vehicle/customer/payment/date filter
  /// is active — the "All" tab's empty state tells "nothing matches" apart
  /// from "nothing booked yet" with this; the other tabs' own fixed
  /// messages (Today/Scheduled/Completed/Cancelled) don't need the
  /// distinction.
  final bool filtering;

  final int? driverId;
  final int? vehicleId;
  final int? customerId;
  final String? paymentType;
  final String? paymentStatus;
  final DateTime? dateFrom;
  final DateTime? dateTo;
  final AdminUser? user;

  /// Every tab's count, straight off this tab's own response — see
  /// _HiresScreenState._onTabCounts().
  final ValueChanged<Map<String, int>> onTabCounts;

  @override
  State<_HiresListTab> createState() => _HiresListTabState();
}

class _HiresListTabState extends State<_HiresListTab> {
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
      final page = await ApiClient.instance.fetchHires(
        search: widget.search,
        upcoming: widget.upcoming,
        driverId: widget.driverId,
        vehicleId: widget.vehicleId,
        customerId: widget.customerId,
        paymentType: widget.paymentType,
        paymentStatus: widget.paymentStatus,
        dateFrom: widget.dateFrom,
        dateTo: widget.dateTo,
        tab: widget.tab,
      );
      if (!mounted) return;
      setState(() {
        _hires = page.hires;
        _hasMore = page.hasMore;
        _page = page.currentPage;
      });
      widget.onTabCounts(page.summary.tabCounts);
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
      final page = await ApiClient.instance.fetchHires(
        search: widget.search,
        upcoming: widget.upcoming,
        driverId: widget.driverId,
        vehicleId: widget.vehicleId,
        customerId: widget.customerId,
        paymentType: widget.paymentType,
        paymentStatus: widget.paymentStatus,
        dateFrom: widget.dateFrom,
        dateTo: widget.dateTo,
        tab: widget.tab,
        page: _page + 1,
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

  Future<void> _refresh() => _load(silent: true);

  Future<void> _open(Hire hire) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HireDetailScreen(hireId: hire.id, user: widget.user)),
    );
    if (mounted) _refresh();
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
      // HireTab's own emptyTitle/emptyText were written for one vehicle's
      // page ("Hires assigned to this vehicle…") — fine as-is for the four
      // status tabs here too, but "All" needs fleet-wide wording instead,
      // and (since "All" alone carries every other filter) its own
      // search/filter-aware message.
      final isAll = widget.tab == HireTab.all;
      return RefreshIndicator(
        onRefresh: _refresh,
        child: EmptyState(
          icon: Icons.event_note_outlined,
          title: isAll ? (widget.filtering ? 'No hires match' : 'No hires yet') : widget.tab.emptyTitle,
          message: isAll
              ? (widget.filtering ? 'Try a different search or filter.' : 'Hires you book will show up here.')
              : widget.tab.emptyText,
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

/// The Hires page's own "Overview" card's page — this month's profit
/// summary, fetched fresh each time it's opened, same as every other
/// status's own page.
class _HiresOverviewTab extends StatefulWidget {
  const _HiresOverviewTab();

  @override
  State<_HiresOverviewTab> createState() => _HiresOverviewTabState();
}

class _HiresOverviewTabState extends State<_HiresOverviewTab> {
  DashboardSummary? _summary;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final summary = await ApiClient.instance.fetchDashboard();
      if (mounted) setState(() => _summary = summary);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not reach the server. Check your connection and try again.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null) {
      return ErrorState(message: _error!, onRetry: _load);
    }

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [_HiresSummaryCard(summary: _summary!)],
    );
  }
}

/// This month's company-wide totals — the same figures as the Overview page
/// — so a quick profit check doesn't require leaving the Hires list. Always
/// the current month, independent of whatever the list below is filtered to.
class _HiresSummaryCard extends StatelessWidget {
  const _HiresSummaryCard({required this.summary});

  final DashboardSummary summary;

  @override
  Widget build(BuildContext context) {
    final loss = summary.profitTotal < 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Card(
          key: const Key('hires-summary-profit'),
          color: AppColors.primary,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            child: Row(
              children: [
                const Icon(Icons.savings_outlined, size: 15, color: Colors.white),
                const SizedBox(width: 6),
                Text(
                  'My Profit · ${summary.periodLabel}',
                  style: TextStyle(fontSize: 11.5, color: Colors.white.withValues(alpha: 0.85)),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerRight,
                    child: Text(
                      formatRsExact(summary.profitTotal),
                      key: const Key('hires-summary-profit-value'),
                      style: TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                        color: loss ? const Color(0xFFFFC9C9) : Colors.white,
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 6),
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: _HiresStatTile(
                  label: 'Total Our Hire Value',
                  value: formatRsShort(summary.ourHireValueTotal),
                  icon: Icons.account_balance_outlined,
                  color: const Color(0xFF2A78D6),
                ),
              ),
              const SizedBox(width: 6),
              Expanded(
                child: _HiresStatTile(
                  label: 'Total Full Value',
                  value: formatRsShort(summary.hireFullValueTotal),
                  icon: Icons.receipt_long_outlined,
                  color: const Color(0xFFB3810A),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 6),
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: _HiresStatTile(
                  label: 'Total Expenses',
                  value: formatRsShort(summary.expensesTotal),
                  icon: Icons.account_balance_wallet_outlined,
                  color: AppColors.danger,
                ),
              ),
              const SizedBox(width: 6),
              Expanded(
                child: _HiresStatTile(
                  label: 'Total Driver Salary',
                  value: formatRsShort(summary.salaryTotal),
                  icon: Icons.payments_outlined,
                  color: const Color(0xFFC95A26),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 6),
        Row(
          children: [
            Expanded(
              child: _HiresStatTile(
                label: 'Credit Hires',
                value: formatRsShort(summary.creditHireValueTotal),
                icon: Icons.credit_card_outlined,
                color: const Color(0xFF6E5ADB),
                paid: summary.creditHirePaidTotal,
                pending: summary.creditHirePendingTotal,
              ),
            ),
            const SizedBox(width: 6),
            const Expanded(child: SizedBox()),
          ],
        ),
      ],
    );
  }
}

class _HiresStatTile extends StatelessWidget {
  const _HiresStatTile({
    required this.label,
    required this.value,
    required this.icon,
    required this.color,
    this.paid,
    this.pending,
  });

  final String label;
  final String value;
  final IconData icon;
  final Color color;

  /// That same value split by whether it's since been settled via a
  /// HirePayment — only set for the Credit Hires tile.
  final double? paid;
  final double? pending;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
        child: Row(
          children: [
            Icon(icon, size: 13, color: color),
            const SizedBox(width: 6),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerLeft,
                    child: Text(value, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 12.5)),
                  ),
                  Text(
                    label,
                    style: TextStyle(fontSize: 9.5, color: AppColors.textMuted),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  if (paid != null && pending != null) ...[
                    const SizedBox(height: 2),
                    Text(
                      'Paid ${formatRsShort(paid!)}',
                      style: TextStyle(fontSize: 9, color: AppColors.success, fontWeight: FontWeight.w700),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    Text(
                      'Pending ${formatRsShort(pending!)}',
                      style: TextStyle(fontSize: 9, color: AppColors.danger, fontWeight: FontWeight.w700),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Driver / vehicle / customer / payment type / payment status /
/// scheduled-date-range filters, all optional and independent — returns the
/// chosen combination on "Apply", or null if dismissed without applying.
class _HireFiltersSheet extends StatefulWidget {
  const _HireFiltersSheet({required this.reference, required this.initial});

  final ReferenceData? reference;
  final _HireFilters initial;

  @override
  State<_HireFiltersSheet> createState() => _HireFiltersSheetState();
}

class _HireFiltersSheetState extends State<_HireFiltersSheet> {
  late int? _driverId = widget.initial.driverId;
  late int? _vehicleId = widget.initial.vehicleId;
  late int? _customerId = widget.initial.customerId;
  late String? _paymentType = widget.initial.paymentType;
  late String? _paymentStatus = widget.initial.paymentStatus;
  late DateTime? _dateFrom = widget.initial.dateFrom;
  late DateTime? _dateTo = widget.initial.dateTo;

  Future<void> _pickDate({required bool isFrom}) async {
    final initial = (isFrom ? _dateFrom : _dateTo) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
    );
    if (picked == null) return;
    setState(() => isFrom ? _dateFrom = picked : _dateTo = picked);
  }

  void _clearAll() {
    setState(() {
      _driverId = null;
      _vehicleId = null;
      _customerId = null;
      _paymentType = null;
      _paymentStatus = null;
      _dateFrom = null;
      _dateTo = null;
    });
  }

  void _apply() {
    Navigator.of(context).pop(_HireFilters(
      driverId: _driverId,
      vehicleId: _vehicleId,
      customerId: _customerId,
      paymentType: _paymentType,
      paymentStatus: _paymentStatus,
      dateFrom: _dateFrom,
      dateTo: _dateTo,
    ));
  }

  @override
  Widget build(BuildContext context) {
    final reference = widget.reference;

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(16, 0, 16, 16 + MediaQuery.of(context).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Filter hires', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
              const SizedBox(height: 14),
              if (reference == null)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 24),
                  child: Center(child: CircularProgressIndicator()),
                )
              else ...[
                DropdownButtonFormField<int>(
                  key: const Key('filter-driver'),
                  initialValue: _driverId,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Driver'),
                  items: [
                    const DropdownMenuItem<int>(value: null, child: Text('All drivers')),
                    ...reference.drivers.map((d) => DropdownMenuItem(value: d.id, child: Text(d.name))),
                  ],
                  onChanged: (value) => setState(() => _driverId = value),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int>(
                  key: const Key('filter-vehicle'),
                  initialValue: _vehicleId,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Vehicle'),
                  items: [
                    const DropdownMenuItem<int>(value: null, child: Text('All vehicles')),
                    ...reference.vehicles.map((v) => DropdownMenuItem(value: v.id, child: Text(v.name))),
                  ],
                  onChanged: (value) => setState(() => _vehicleId = value),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int>(
                  key: const Key('filter-customer'),
                  initialValue: _customerId,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Customer'),
                  items: [
                    const DropdownMenuItem<int>(value: null, child: Text('All customers')),
                    ...reference.customers.map((c) => DropdownMenuItem(value: c.id, child: Text(c.name))),
                  ],
                  onChanged: (value) => setState(() => _customerId = value),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  key: const Key('filter-payment-type'),
                  initialValue: _paymentType,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Payment Type'),
                  items: const [
                    DropdownMenuItem<String>(value: null, child: Text('Cash & Credit')),
                    DropdownMenuItem(value: 'cash', child: Text('Cash')),
                    DropdownMenuItem(value: 'credit', child: Text('Credit')),
                  ],
                  onChanged: (value) => setState(() => _paymentType = value),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  key: const Key('filter-payment-status'),
                  initialValue: _paymentStatus,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Payment Status'),
                  items: const [
                    DropdownMenuItem<String>(value: null, child: Text('Any status')),
                    DropdownMenuItem(value: 'unpaid', child: Text('Unpaid')),
                    DropdownMenuItem(value: 'partial', child: Text('Partially Paid')),
                    DropdownMenuItem(value: 'paid', child: Text('Fully Paid')),
                  ],
                  onChanged: (value) => setState(() => _paymentStatus = value),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: _DateField(
                        fieldKey: const Key('filter-date-from'),
                        label: 'From',
                        value: _dateFrom,
                        onTap: () => _pickDate(isFrom: true),
                        onClear: () => setState(() => _dateFrom = null),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: _DateField(
                        fieldKey: const Key('filter-date-to'),
                        label: 'To',
                        value: _dateTo,
                        onTap: () => _pickDate(isFrom: false),
                        onClear: () => setState(() => _dateTo = null),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        key: const Key('filter-clear'),
                        onPressed: _clearAll,
                        child: const Text('Clear all'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: ElevatedButton(
                        key: const Key('filter-apply'),
                        onPressed: _apply,
                        child: const Text('Apply filters'),
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _DateField extends StatelessWidget {
  const _DateField({required this.fieldKey, required this.label, required this.value, required this.onTap, required this.onClear});

  final Key fieldKey;
  final String label;
  final DateTime? value;
  final VoidCallback onTap;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      key: fieldKey,
      onTap: onTap,
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          suffixIcon: value != null
              ? IconButton(
                  tooltip: 'Clear',
                  icon: const Icon(Icons.clear_rounded, size: 18),
                  onPressed: onClear,
                )
              : const Icon(Icons.calendar_today_rounded, size: 18),
        ),
        child: Text(
          value != null ? DateFormat('d MMM y').format(value!) : 'Any date',
          style: TextStyle(color: value != null ? AppColors.textPrimary : AppColors.textMuted, fontSize: 14),
        ),
      ),
    );
  }
}
