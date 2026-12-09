import 'dart:async';

import 'package:driver_app/models/hire.dart';
import 'package:driver_app/models/hire_expense.dart';
import 'package:driver_app/widgets/completed_hire_card.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Hire _hire({int id = 1, String label = 'Drop & Pickup', DateTime? startTime}) => Hire(
      id: id,
      tourType: 'drop_pickup',
      tourTypeLabel: label,
      hireFullValue: 1500,
      paymentType: 'cash',
      paymentTypeLabel: 'Cash',
      status: 'completed',
      startTime: startTime,
    );

HireExpense _expense({int id = 1, String category = 'fuel', double amount = 500}) => HireExpense(
      id: id,
      category: category,
      categoryLabel: HireExpense.labelFor(category),
      amount: amount,
    );

CrossFadeState _panelState(WidgetTester tester) =>
    tester.widget<AnimatedCrossFade>(find.byType(AnimatedCrossFade)).crossFadeState;

Future<void> _show(
  WidgetTester tester,
  Hire hire, {
  Future<List<HireExpense>> Function(int hireId)? fetchExpenses,
  Future<HireExpense> Function(
    int expenseId, {
    required String category,
    required double amount,
    String? reason,
    DateTime? date,
  })? updateExpense,
  Future<void> Function(int expenseId)? deleteExpense,
}) async {
  await tester.pumpWidget(MaterialApp(
    home: Scaffold(
      body: CompletedHireCard(
        hire: hire,
        fetchExpenses: fetchExpenses,
        updateExpense: updateExpense,
        deleteExpense: deleteExpense,
      ),
    ),
  ));
  await tester.pumpAndSettle();
}

Future<void> _expand(WidgetTester tester, int hireId) async {
  await tester.tap(find.byKey(ValueKey('completed-hire-header-$hireId')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('starts collapsed, showing the hire summary without fetching expenses', (tester) async {
    final hire = _hire(label: 'Day Tour');
    var fetched = false;
    await _show(tester, hire, fetchExpenses: (_) async {
      fetched = true;
      return [_expense()];
    });

    expect(find.text('Day Tour'), findsOneWidget);
    expect(find.text('Rs. 1500.00'), findsOneWidget);
    expect(fetched, isFalse);
    expect(_panelState(tester), CrossFadeState.showFirst);
  });

  testWidgets('tapping it expands and loads that hire\'s expenses', (tester) async {
    final hire = _hire(id: 7);
    var requestedId = -1;
    await _show(tester, hire, fetchExpenses: (id) async {
      requestedId = id;
      return [_expense(category: 'fuel', amount: 300), _expense(id: 2, category: 'food', amount: 200)];
    });

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-7')));
    await tester.pumpAndSettle();

    expect(requestedId, 7);
    expect(_panelState(tester), CrossFadeState.showSecond);
    expect(find.text('Fuel'), findsOneWidget);
    expect(find.text('Driver Foods'), findsOneWidget);
    expect(find.text('Rs. 500.00'), findsOneWidget); // the total
  });

  testWidgets('tapping again collapses it back, and does not re-fetch', (tester) async {
    var calls = 0;
    final hire = _hire();
    await _show(tester, hire, fetchExpenses: (_) async {
      calls++;
      return [_expense()];
    });

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-1')));
    await tester.pumpAndSettle();
    expect(calls, 1);

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-1')));
    await tester.pumpAndSettle();
    expect(_panelState(tester), CrossFadeState.showFirst);

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-1')));
    await tester.pumpAndSettle();
    expect(calls, 1); // the first load is cached, not repeated
  });

  testWidgets('shows a spinner while expenses are loading', (tester) async {
    final answer = Completer<List<HireExpense>>();
    final hire = _hire();
    await _show(tester, hire, fetchExpenses: (_) => answer.future);

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-1')));
    await tester.pump();

    expect(find.byType(CircularProgressIndicator), findsOneWidget);

    answer.complete([_expense()]);
    await tester.pumpAndSettle();
    expect(find.byType(CircularProgressIndicator), findsNothing);
  });

  testWidgets('an empty expense list says so', (tester) async {
    final hire = _hire();
    await _show(tester, hire, fetchExpenses: (_) async => []);

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-1')));
    await tester.pumpAndSettle();

    expect(find.text('No expenses logged for this hire.'), findsOneWidget);
  });

  testWidgets('a failed load shows the error with Try again, which retries', (tester) async {
    var fail = true;
    final hire = _hire();
    await _show(tester, hire, fetchExpenses: (_) async {
      if (fail) throw Exception('No connection');
      return [_expense()];
    });

    await tester.tap(find.byKey(const ValueKey('completed-hire-header-1')));
    await tester.pumpAndSettle();
    expect(find.textContaining('No connection'), findsOneWidget);

    fail = false;
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();

    expect(find.textContaining('No connection'), findsNothing);
    expect(find.text('Fuel'), findsOneWidget);
  });

  group('editing an expense', () {
    testWidgets('opens pre-filled, saves, and replaces the row with the server\'s answer', (tester) async {
      final hire = _hire();
      int? editedId;
      String? editedCategory;
      double? editedAmount;
      String? editedReason;

      await _show(
        tester,
        hire,
        // A second, untouched expense keeps the panel's running total from
        // ever numerically landing on the same figure as the edited row.
        fetchExpenses: (_) async => [_expense(category: 'fuel', amount: 300), _expense(id: 2, category: 'room', amount: 100)],
        updateExpense: (id, {required category, required amount, reason, date}) async {
          editedId = id;
          editedCategory = category;
          editedAmount = amount;
          editedReason = reason;
          return HireExpense(id: id, category: category, categoryLabel: HireExpense.labelFor(category), amount: amount, reason: reason);
        },
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-edit-1')));
      await tester.pumpAndSettle();

      expect(find.text('Edit Expense'), findsOneWidget);
      expect(find.widgetWithText(TextField, '300.00'), findsOneWidget);

      await tester.enterText(find.widgetWithText(TextField, '300.00'), '450');
      await tester.enterText(find.byType(TextField).last, 'Topped up for the return trip');
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();

      expect(editedId, 1);
      expect(editedCategory, 'fuel');
      expect(editedAmount, 450);
      expect(editedReason, 'Topped up for the return trip');
      expect(find.text('Rs. 450.00'), findsOneWidget);
      expect(find.text('Topped up for the return trip'), findsOneWidget);
    });

    testWidgets('the date is pre-filled from the expense, and can be changed via the picker', (tester) async {
      final hire = _hire();
      final expense = HireExpense(
        id: 1,
        category: 'fuel',
        categoryLabel: 'Fuel',
        amount: 500,
        createdAt: DateTime.utc(2026, 11, 10, 12),
      );
      DateTime? editedDate;

      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [expense],
        updateExpense: (id, {required category, required amount, reason, date}) async {
          editedDate = date;
          return expense;
        },
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-edit-1')));
      await tester.pumpAndSettle();
      expect(find.text('Nov 10, 2026'), findsOneWidget);

      await tester.tap(find.text('Nov 10, 2026'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('15').first);
      await tester.tap(find.text('OK'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();

      expect(editedDate, isNotNull);
      expect(editedDate!.year, 2026);
      expect(editedDate!.month, 11);
      expect(editedDate!.day, 15);
    });

    testWidgets('Cancel leaves the expense unchanged', (tester) async {
      final hire = _hire();
      var called = false;
      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [_expense(amount: 300), _expense(id: 2, category: 'room', amount: 50)],
        updateExpense: (id, {required category, required amount, reason, date}) async {
          called = true;
          return _expense();
        },
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-edit-1')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();

      expect(called, isFalse);
      expect(find.text('Rs. 300.00'), findsOneWidget);
    });

    testWidgets('an invalid amount is rejected without saving', (tester) async {
      final hire = _hire();
      var called = false;
      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [_expense()],
        updateExpense: (id, {required category, required amount, reason, date}) async {
          called = true;
          return _expense();
        },
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-edit-1')));
      await tester.pumpAndSettle();
      await tester.enterText(find.widgetWithText(TextField, '500.00'), '0');
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();

      expect(called, isFalse);
      expect(find.text('Enter a valid amount.'), findsOneWidget);
    });

    testWidgets('a failed save shows the error inline', (tester) async {
      final hire = _hire();
      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [_expense(), _expense(id: 2, category: 'room', amount: 50)],
        updateExpense: (id, {required category, required amount, reason, date}) async {
          throw Exception('No connection');
        },
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-edit-1')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();

      expect(find.textContaining('No connection'), findsOneWidget);
      expect(find.text('Rs. 500.00'), findsOneWidget); // unchanged
    });
  });

  group('deleting an expense', () {
    testWidgets('asks for confirmation, then removes it from the list', (tester) async {
      final hire = _hire();
      int? deletedId;
      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [_expense(category: 'fuel', amount: 300), _expense(id: 2, category: 'food', amount: 200)],
        deleteExpense: (id) async => deletedId = id,
      );
      await _expand(tester, hire.id);
      expect(find.text('Fuel'), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-delete-1')));
      await tester.pumpAndSettle();
      expect(find.text('Delete Expense?'), findsOneWidget);

      await tester.tap(find.text('Delete'));
      await tester.pumpAndSettle();

      expect(deletedId, 1);
      expect(find.text('Fuel'), findsNothing);
      expect(find.text('Driver Foods'), findsOneWidget); // the other one stays
    });

    testWidgets('Cancel leaves it in place', (tester) async {
      final hire = _hire();
      var called = false;
      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [_expense()],
        deleteExpense: (id) async => called = true,
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-delete-1')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();

      expect(called, isFalse);
      expect(find.text('Fuel'), findsOneWidget);
    });

    testWidgets('a failed delete shows the error inline and keeps the row', (tester) async {
      final hire = _hire();
      await _show(
        tester,
        hire,
        fetchExpenses: (_) async => [_expense()],
        deleteExpense: (id) async => throw Exception('No connection'),
      );
      await _expand(tester, hire.id);

      await tester.tap(find.byKey(const ValueKey('completed-hire-expense-delete-1')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Delete'));
      await tester.pumpAndSettle();

      expect(find.textContaining('No connection'), findsOneWidget);
      expect(find.text('Fuel'), findsOneWidget);
    });
  });
}
