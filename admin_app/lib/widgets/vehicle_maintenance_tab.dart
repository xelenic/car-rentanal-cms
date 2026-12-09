import 'package:flutter/material.dart';

import '../models/admin_user.dart';
import '../models/vehicle_maintenance_record.dart';
import '../screens/vehicle_maintenance_form_screen.dart';
import '../services/api_client.dart';
import '../theme/app_theme.dart';
import 'state_views.dart';
import 'vehicle_maintenance_record_card.dart';

/// One vehicle's records of a single maintenance type (Repair, Parts,
/// Service, Revenue License, Insurance or Leasing), as its own page —
/// mirrors DriverExpensesTab's own list-plus-FAB pattern, just without the
/// month stepper since these are logged far less often.
class VehicleMaintenanceTab extends StatefulWidget {
  const VehicleMaintenanceTab({
    super.key,
    required this.vehicleId,
    required this.type,
    required this.color,
    this.user,
    this.onChanged,
  });

  final int vehicleId;
  final String type;
  final Color color;
  final AdminUser? user;

  /// Called after a record is added or deleted, so the vehicle page's own
  /// count badge follows.
  final VoidCallback? onChanged;

  @override
  State<VehicleMaintenanceTab> createState() => _VehicleMaintenanceTabState();
}

class _VehicleMaintenanceTabState extends State<VehicleMaintenanceTab> {
  List<VehicleMaintenanceRecord> _records = [];
  bool _loading = true;
  String? _error;

  String get _typeLabel => vehicleMaintenanceTypes[widget.type] ?? widget.type;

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
      final records = await ApiClient.instance.fetchVehicleMaintenanceRecords(widget.vehicleId, type: widget.type);
      if (mounted) setState(() => _records = records);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not reach the server. Pull down to retry.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _add() async {
    final created = await Navigator.of(context).push<VehicleMaintenanceRecord>(
      MaterialPageRoute(
        builder: (_) => VehicleMaintenanceFormScreen(vehicleId: widget.vehicleId, type: widget.type),
      ),
    );
    if (created == null || !mounted) return;

    setState(() => _records = [created, ..._records]);
    widget.onChanged?.call();
  }

  Future<void> _delete(VehicleMaintenanceRecord record) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('Delete this $_typeLabel record?'),
        content: const Text('This can\'t be undone.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Keep it')),
          TextButton(
            style: TextButton.styleFrom(foregroundColor: AppColors.danger),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    try {
      await ApiClient.instance.deleteVehicleMaintenanceRecord(record.id);
      if (!mounted) return;
      setState(() => _records = _records.where((r) => r.id != record.id).toList());
      widget.onChanged?.call();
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
      appBar: AppBar(title: Text(_typeLabel)),
      floatingActionButton: (widget.user?.canCreateVehicles ?? false)
          ? FloatingActionButton.extended(
              key: const Key('add-maintenance-record'),
              onPressed: _add,
              icon: const Icon(Icons.add_rounded),
              label: Text('Add $_typeLabel'),
            )
          : null,
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_loading) return const Center(child: CircularProgressIndicator());

    if (_error != null) {
      return RefreshIndicator(
        onRefresh: _load,
        child: ErrorState(message: _error!, onRetry: _load),
      );
    }

    if (_records.isEmpty) {
      return RefreshIndicator(
        onRefresh: _load,
        child: EmptyState(
          icon: Icons.receipt_long_outlined,
          title: 'No $_typeLabel records yet',
          message: 'Records you add will show up here.',
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 88),
        itemCount: _records.length,
        separatorBuilder: (_, _) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final record = _records[index];
          return VehicleMaintenanceRecordCard(
            record: record,
            color: widget.color,
            onDelete: (widget.user?.canDeleteVehicles ?? false) ? () => _delete(record) : null,
          );
        },
      ),
    );
  }
}
