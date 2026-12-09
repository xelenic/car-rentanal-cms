import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../models/hire.dart';
import '../models/hire_expense.dart';
import '../services/api_client.dart';
import '../theme/app_theme.dart';

/// A completed hire, collapsed to its summary by default. Tapping it expands
/// the card in place to show that hire's own expenses (fetched lazily, once,
/// the first time it's opened) — rather than navigating away, since the
/// Completed Hires list is meant to be skimmed through one after another.
/// Each expense can be edited or deleted in place too.
class CompletedHireCard extends StatefulWidget {
  final Hire hire;

  /// Only tests replace these (the defaults ask the server).
  final Future<List<HireExpense>> Function(int hireId)? fetchExpenses;
  final Future<HireExpense> Function(
    int expenseId, {
    required String category,
    required double amount,
    String? reason,
    DateTime? date,
  })? updateExpense;
  final Future<void> Function(int expenseId)? deleteExpense;

  const CompletedHireCard({
    super.key,
    required this.hire,
    this.fetchExpenses,
    this.updateExpense,
    this.deleteExpense,
  });

  @override
  State<CompletedHireCard> createState() => _CompletedHireCardState();
}

class _CompletedHireCardState extends State<CompletedHireCard> {
  bool _expanded = false;
  bool _loading = false;
  bool _loaded = false;
  Object? _error;
  List<HireExpense> _expenses = [];

  /// Expenses mid edit/delete — disables that row's actions, not the whole
  /// panel, so fixing one mistake doesn't block looking at the others.
  final Set<int> _busyExpenseIds = {};
  Object? _actionError;

  Future<List<HireExpense>> Function(int hireId) get _fetchExpenses =>
      widget.fetchExpenses ?? ApiClient.instance.fetchExpenses;

  Future<HireExpense> Function(
    int expenseId, {
    required String category,
    required double amount,
    String? reason,
    DateTime? date,
  }) get _updateExpense => widget.updateExpense ?? ApiClient.instance.updateExpense;

  Future<void> Function(int expenseId) get _deleteExpense => widget.deleteExpense ?? ApiClient.instance.deleteExpense;

  void _toggle() {
    setState(() => _expanded = !_expanded);
    if (_expanded && !_loaded && !_loading) _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final expenses = await _fetchExpenses(widget.hire.id);
      if (!mounted) return;
      setState(() {
        _expenses = expenses;
        _loaded = true;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _editExpense(HireExpense expense) async {
    final result = await showDialog<_ExpenseEdit>(
      context: context,
      builder: (context) => _EditExpenseDialog(expense: expense),
    );
    if (result == null || !mounted) return;

    setState(() {
      _busyExpenseIds.add(expense.id);
      _actionError = null;
    });

    try {
      final updated = await _updateExpense(
        expense.id,
        category: result.category,
        amount: result.amount,
        reason: result.reason,
        date: result.date,
      );
      if (!mounted) return;
      setState(() {
        final index = _expenses.indexWhere((e) => e.id == expense.id);
        if (index != -1) _expenses[index] = updated;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _actionError = e);
    } finally {
      if (mounted) setState(() => _busyExpenseIds.remove(expense.id));
    }
  }

  Future<void> _removeExpense(HireExpense expense) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: AppColors.surface,
        title: Text('Delete Expense?', style: TextStyle(color: AppColors.textPrimary)),
        content: Text(
          'This ${expense.categoryLabel} expense of Rs. ${expense.amount.toStringAsFixed(2)} will be removed. This cannot be undone.',
          style: TextStyle(color: AppColors.textSecondary),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text('Cancel', style: TextStyle(color: AppColors.textSecondary)),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: AppColors.danger),
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    setState(() {
      _busyExpenseIds.add(expense.id);
      _actionError = null;
    });

    try {
      await _deleteExpense(expense.id);
      if (!mounted) return;
      setState(() => _expenses.removeWhere((e) => e.id == expense.id));
    } catch (e) {
      if (!mounted) return;
      setState(() => _actionError = e);
    } finally {
      if (mounted) setState(() => _busyExpenseIds.remove(expense.id));
    }
  }

  /// When it finished — tracking_stopped_at is a real instant (.toLocal() is
  /// right); the start_time fallback is a clock time the admin typed, so it
  /// isn't (see the same note on HireRouteCard).
  String? get _completedWhen {
    final format = DateFormat('MMM d, y · h:mm a');
    final stoppedAt = widget.hire.trackingStoppedAt;
    if (stoppedAt != null) return format.format(stoppedAt.toLocal());
    final start = widget.hire.startTime;
    return start != null ? format.format(start) : null;
  }

  @override
  Widget build(BuildContext context) {
    final hire = widget.hire;

    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(16),
      child: Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppColors.border),
        ),
        child: Column(
          children: [
            InkWell(
              key: ValueKey('completed-hire-header-${hire.id}'),
              borderRadius: BorderRadius.circular(16),
              onTap: _toggle,
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Row(
                  children: [
                    Container(
                      width: 42,
                      height: 42,
                      decoration: BoxDecoration(
                        color: AppColors.info.withValues(alpha: 0.12),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      alignment: Alignment.center,
                      child: Icon(Icons.check_circle_rounded, color: AppColors.info),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            hire.tourTypeLabel,
                            style: TextStyle(
                              color: AppColors.textPrimary,
                              fontWeight: FontWeight.w700,
                              fontSize: 13,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          const SizedBox(height: 2),
                          Text(
                            hire.routeSummary,
                            style: TextStyle(color: AppColors.textSecondary, fontSize: 12),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          const SizedBox(height: 2),
                          Text(
                            'Rs. ${hire.hireFullValue.toStringAsFixed(2)}'
                            '${_completedWhen != null ? '  ·  $_completedWhen' : ''}',
                            style: TextStyle(color: AppColors.textMuted, fontSize: 11),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ],
                      ),
                    ),
                    AnimatedRotation(
                      turns: _expanded ? 0.5 : 0,
                      duration: const Duration(milliseconds: 180),
                      child: Icon(Icons.expand_more, color: AppColors.textMuted),
                    ),
                  ],
                ),
              ),
            ),
            AnimatedCrossFade(
              duration: const Duration(milliseconds: 180),
              crossFadeState: _expanded ? CrossFadeState.showSecond : CrossFadeState.showFirst,
              firstChild: const SizedBox(width: double.infinity),
              secondChild: _ExpensesPanel(
                loading: _loading,
                error: _error,
                expenses: _expenses,
                busyExpenseIds: _busyExpenseIds,
                actionError: _actionError,
                onRetry: _load,
                onEdit: _editExpense,
                onDelete: _removeExpense,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ExpensesPanel extends StatelessWidget {
  final bool loading;
  final Object? error;
  final List<HireExpense> expenses;
  final Set<int> busyExpenseIds;
  final Object? actionError;
  final VoidCallback onRetry;
  final void Function(HireExpense expense) onEdit;
  final void Function(HireExpense expense) onDelete;

  const _ExpensesPanel({
    required this.loading,
    required this.error,
    required this.expenses,
    required this.busyExpenseIds,
    required this.actionError,
    required this.onRetry,
    required this.onEdit,
    required this.onDelete,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const Key('completed-hire-expenses-panel'),
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 14),
      decoration: BoxDecoration(border: Border(top: BorderSide(color: AppColors.border))),
      child: Padding(
        padding: const EdgeInsets.only(top: 12),
        child: _content(),
      ),
    );
  }

  Widget _content() {
    if (loading) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: SizedBox(
            width: 18,
            height: 18,
            child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.neon),
          ),
        ),
      );
    }

    if (error != null) {
      return Column(
        children: [
          Text(error.toString(), textAlign: TextAlign.center, style: TextStyle(color: AppColors.danger, fontSize: 12)),
          const SizedBox(height: 4),
          TextButton(onPressed: onRetry, child: const Text('Try again')),
        ],
      );
    }

    if (expenses.isEmpty) {
      return Text(
        'No expenses logged for this hire.',
        style: TextStyle(color: AppColors.textSecondary, fontSize: 12),
      );
    }

    final total = expenses.fold<double>(0, (sum, e) => sum + e.amount);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              'Expenses',
              style: TextStyle(color: AppColors.textPrimary, fontWeight: FontWeight.w700, fontSize: 12),
            ),
            Text(
              'Rs. ${total.toStringAsFixed(2)}',
              style: TextStyle(color: AppColors.textPrimary, fontWeight: FontWeight.w700, fontSize: 12),
            ),
          ],
        ),
        const SizedBox(height: 8),
        for (final expense in expenses)
          _ExpenseRow(
            expense: expense,
            busy: busyExpenseIds.contains(expense.id),
            onEdit: () => onEdit(expense),
            onDelete: () => onDelete(expense),
          ),
        if (actionError != null)
          Padding(
            padding: const EdgeInsets.only(top: 4, bottom: 4),
            child: Text(
              actionError.toString(),
              style: TextStyle(color: AppColors.danger, fontSize: 11.5),
            ),
          ),
      ],
    );
  }
}

/// Gray, rather than the theme's own (often tinted) surface color — so an
/// expense reads as its own distinct line item within the panel, regardless
/// of which palette the driver has picked.
Color _expenseRowBackground() => AppColors.brightness == Brightness.dark ? const Color(0xFF3A3A3D) : const Color(0xFFECECEE);

class _ExpenseRow extends StatelessWidget {
  final HireExpense expense;
  final bool busy;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  const _ExpenseRow({required this.expense, required this.busy, required this.onEdit, required this.onDelete});

  @override
  Widget build(BuildContext context) {
    final dateFormat = DateFormat('MMM d, y  h:mm a');

    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: _expenseRowBackground(),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: expense.receiptUrl != null
                ? Image.network(
                    expense.receiptUrl!,
                    width: 36,
                    height: 36,
                    fit: BoxFit.cover,
                    errorBuilder: (_, __, ___) => _receiptFallback(),
                  )
                : _receiptFallback(),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  expense.categoryLabel,
                  style: TextStyle(color: AppColors.textPrimary, fontWeight: FontWeight.w600, fontSize: 12),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                if (expense.reason != null && expense.reason!.isNotEmpty)
                  Text(
                    expense.reason!,
                    style: TextStyle(color: AppColors.textSecondary, fontSize: 11),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                if (expense.createdAt != null)
                  Text(
                    dateFormat.format(expense.createdAt!.toLocal()),
                    style: TextStyle(color: AppColors.textMuted, fontSize: 10.5),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 6),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(
                'Rs. ${expense.amount.toStringAsFixed(2)}',
                style: TextStyle(color: AppColors.textPrimary, fontWeight: FontWeight.w700, fontSize: 12),
              ),
              const SizedBox(height: 2),
              busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        _RowIconButton(
                          key: ValueKey('completed-hire-expense-edit-${expense.id}'),
                          icon: Icons.edit_outlined,
                          tooltip: 'Edit expense',
                          onPressed: onEdit,
                        ),
                        _RowIconButton(
                          key: ValueKey('completed-hire-expense-delete-${expense.id}'),
                          icon: Icons.delete_outline,
                          tooltip: 'Delete expense',
                          color: AppColors.danger,
                          onPressed: onDelete,
                        ),
                      ],
                    ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _receiptFallback() {
    return Container(
      width: 36,
      height: 36,
      color: AppColors.border,
      alignment: Alignment.center,
      child: Icon(Icons.receipt_long, color: AppColors.textMuted, size: 16),
    );
  }
}

class _RowIconButton extends StatelessWidget {
  final IconData icon;
  final String tooltip;
  final Color? color;
  final VoidCallback onPressed;

  const _RowIconButton({super.key, required this.icon, required this.tooltip, this.color, required this.onPressed});

  @override
  Widget build(BuildContext context) {
    return IconButton(
      onPressed: onPressed,
      icon: Icon(icon, size: 16, color: color ?? AppColors.textSecondary),
      tooltip: tooltip,
      visualDensity: VisualDensity.compact,
      padding: EdgeInsets.zero,
      constraints: const BoxConstraints(minWidth: 26, minHeight: 26),
    );
  }
}

class _ExpenseEdit {
  final String category;
  final double amount;
  final String? reason;
  final DateTime? date;

  const _ExpenseEdit({required this.category, required this.amount, this.reason, this.date});
}

class _EditExpenseDialog extends StatefulWidget {
  final HireExpense expense;

  const _EditExpenseDialog({required this.expense});

  @override
  State<_EditExpenseDialog> createState() => _EditExpenseDialogState();
}

class _EditExpenseDialogState extends State<_EditExpenseDialog> {
  late final _amountController = TextEditingController(text: widget.expense.amount.toStringAsFixed(2));
  late final _reasonController = TextEditingController(text: widget.expense.reason ?? '');
  late String _category = widget.expense.category;
  late DateTime _date = widget.expense.createdAt?.toLocal() ?? DateTime.now();
  String? _error;

  @override
  void dispose() {
    _amountController.dispose();
    _reasonController.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime(2020),
      lastDate: DateTime.now(),
    );
    if (picked != null) setState(() => _date = picked);
  }

  void _save() {
    final amount = double.tryParse(_amountController.text.trim());
    if (amount == null || amount <= 0) {
      setState(() => _error = 'Enter a valid amount.');
      return;
    }

    final reason = _reasonController.text.trim();
    Navigator.of(context).pop(
      _ExpenseEdit(category: _category, amount: amount, reason: reason.isEmpty ? null : reason, date: _date),
    );
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: AppColors.surface,
      title: Text('Edit Expense', style: TextStyle(color: AppColors.textPrimary)),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            DropdownButtonFormField<String>(
              initialValue: _category,
              isExpanded: true,
              dropdownColor: AppColors.surfaceElevated,
              style: TextStyle(color: AppColors.textPrimary, fontSize: 14),
              decoration: const InputDecoration(labelText: 'Category'),
              items: HireExpense.categoryLabels.entries
                  .map((entry) => DropdownMenuItem(value: entry.key, child: Text(entry.value)))
                  .toList(),
              onChanged: (value) => setState(() => _category = value ?? _category),
            ),
            const SizedBox(height: 14),
            TextField(
              controller: _amountController,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              style: TextStyle(color: AppColors.textPrimary),
              decoration: const InputDecoration(labelText: 'Amount', prefixText: 'Rs. '),
            ),
            const SizedBox(height: 14),
            InkWell(
              onTap: _pickDate,
              child: InputDecorator(
                decoration: const InputDecoration(labelText: 'Date'),
                child: Text(DateFormat('MMM d, y').format(_date), style: TextStyle(color: AppColors.textPrimary)),
              ),
            ),
            const SizedBox(height: 14),
            TextField(
              controller: _reasonController,
              maxLines: 2,
              style: TextStyle(color: AppColors.textPrimary),
              decoration: const InputDecoration(labelText: 'Reason (optional)'),
            ),
            if (_error != null) ...[
              const SizedBox(height: 10),
              Text(_error!, style: TextStyle(color: AppColors.danger, fontSize: 12)),
            ],
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text('Cancel', style: TextStyle(color: AppColors.textSecondary)),
        ),
        ElevatedButton(onPressed: _save, child: const Text('Save')),
      ],
    );
  }
}
