import 'package:flutter/material.dart';

import '../theme/app_theme.dart';

/// One entry on a grid-of-cards menu — its label, icon and (optionally) a
/// count badge, opening its own page on tap. Shared by every page that uses
/// this shortcut-grid pattern (HiresScreen, VehicleDetailScreen).
class MenuCardItem {
  const MenuCardItem({
    required this.key,
    required this.label,
    required this.icon,
    required this.color,
    required this.onTap,
    this.count,
  });

  final String key;
  final String label;
  final IconData icon;
  final Color color;

  /// Null hides the badge entirely — some entries (e.g. an overview) have no
  /// count of their own.
  final int? count;
  final VoidCallback onTap;
}

/// One grid tile — same look as DriverDetailScreen's own section grid (the
/// pattern this one generalizes), plus an optional count badge in the corner.
class MenuCard extends StatelessWidget {
  const MenuCard({super.key, required this.item});

  final MenuCardItem item;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: item.onTap,
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: AppColors.border),
          ),
          child: Stack(
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.center,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Container(
                    width: 52,
                    height: 52,
                    decoration: BoxDecoration(
                      color: item.color.withValues(alpha: 0.14),
                      borderRadius: BorderRadius.circular(14),
                    ),
                    alignment: Alignment.center,
                    child: Icon(item.icon, color: item.color, size: 26),
                  ),
                  const SizedBox(height: 14),
                  Text(
                    item.label,
                    textAlign: TextAlign.center,
                    style: TextStyle(color: AppColors.textPrimary, fontWeight: FontWeight.w700, fontSize: 15.5),
                  ),
                ],
              ),
              if (item.count != null)
                Positioned(top: 0, right: 0, child: MenuCardBadge(count: item.count!, color: item.color)),
            ],
          ),
        ),
      ),
    );
  }
}

class MenuCardBadge extends StatelessWidget {
  const MenuCardBadge({super.key, required this.count, required this.color});

  final int count;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final active = count > 0;
    final shade = active ? color : AppColors.textMuted;

    return Container(
      constraints: const BoxConstraints(minWidth: 20),
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
      decoration: BoxDecoration(
        color: shade.withValues(alpha: active ? 0.12 : 0.08),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        '$count',
        textAlign: TextAlign.center,
        style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, color: shade),
      ),
    );
  }
}
