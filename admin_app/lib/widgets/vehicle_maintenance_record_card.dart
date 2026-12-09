import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../models/vehicle_maintenance_record.dart';
import '../theme/app_theme.dart';
import '../util/format.dart';

/// One repair/parts/service/revenue-license/insurance/leasing record: cost,
/// who logged it, mileage (if this type tracks it), description and a
/// thumbnail of the bill or document photo.
class VehicleMaintenanceRecordCard extends StatelessWidget {
  const VehicleMaintenanceRecordCard({super.key, required this.record, required this.color, this.onDelete});

  final VehicleMaintenanceRecord record;
  final Color color;

  /// Shown only when non-null — gated by the signed-in user's own
  /// vehicles.delete permission.
  final VoidCallback? onDelete;

  static final _dateFormat = DateFormat('MMM d, y · h:mm a');

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(color: color.withValues(alpha: 0.14), borderRadius: BorderRadius.circular(11)),
              alignment: Alignment.center,
              child: Icon(Icons.receipt_long_outlined, size: 19, color: color),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          record.driverName ?? 'Unknown driver',
                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14.5),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      Text(formatRsExact(record.cost), style: TextStyle(fontWeight: FontWeight.w800, fontSize: 14.5, color: color)),
                    ],
                  ),
                  if (record.createdAt != null) ...[
                    const SizedBox(height: 4),
                    Text(_dateFormat.format(record.createdAt!), style: TextStyle(fontSize: 12, color: AppColors.textSecondary)),
                  ],
                  if (record.mileage != null) ...[
                    const SizedBox(height: 4),
                    Row(
                      children: [
                        Icon(Icons.speed_outlined, size: 13, color: AppColors.textMuted),
                        const SizedBox(width: 4),
                        Text('${record.mileage} km', style: TextStyle(fontSize: 12, color: AppColors.textSecondary)),
                      ],
                    ),
                  ],
                  if (record.description != null && record.description!.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(record.description!, style: TextStyle(fontSize: 12.5, color: AppColors.textSecondary)),
                  ],
                  if (record.billUrl != null) ...[
                    const SizedBox(height: 8),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(8),
                      child: Image.network(
                        record.billUrl!,
                        height: 72,
                        width: 72,
                        fit: BoxFit.cover,
                        errorBuilder: (context, error, stackTrace) => const SizedBox.shrink(),
                      ),
                    ),
                  ],
                  if (onDelete != null) ...[
                    const SizedBox(height: 6),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.end,
                      children: [
                        IconButton(
                          key: Key('delete-maintenance-${record.id}'),
                          visualDensity: VisualDensity.compact,
                          icon: Icon(Icons.delete_outline, size: 18, color: AppColors.danger),
                          tooltip: 'Delete',
                          onPressed: onDelete,
                        ),
                      ],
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
