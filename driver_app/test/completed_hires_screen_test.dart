import 'dart:async';

import 'package:driver_app/models/available_periods.dart';
import 'package:driver_app/models/hire.dart';
import 'package:driver_app/models/hire_expense.dart';
import 'package:driver_app/models/hire_page.dart';
import 'package:driver_app/screens/completed_hires_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

final _now = DateTime(2026, 9, 25, 10);

var _id = 0;

Hire _hire(String label) => Hire(
      id: ++_id,
      tourType: 'drop_pickup',
      tourTypeLabel: label,
      hireFullValue: 100,
      paymentType: 'cash',
      paymentTypeLabel: 'Cash',
      status: 'completed',
    );

List<Hire> _hires(String prefix, int n) => [for (var i = 1; i <= n; i++) _hire('$prefix $i')];

class _Call {
  final int? year;
  final int? month;
  final String? status;
  final int page;
  _Call(this.year, this.month, this.status, this.page);
}

class _Api {
  final calls = <_Call>[];
  Future<HirePage> Function(_Call call) answer;
  _Api(this.answer);

  Future<HirePage> fetch({int? year, int? month, String? status, int page = 1, int? perPage}) {
    final call = _Call(year, month, status, page);
    calls.add(call);
    return answer(call);
  }
}

final _periods = AvailablePeriods(years: const [2026, 2025], monthsByYear: const {2026: [9, 8], 2025: [12, 6]});

Future<void> _show(
  WidgetTester tester,
  _Api api, {
  AvailablePeriods? periods,
  bool periodsFail = false,
  Future<List<HireExpense>> Function(int hireId)? fetchExpenses,
}) async {
  await tester.pumpWidget(MaterialApp(
    home: CompletedHiresScreen(
      now: _now,
      fetchHires: api.fetch,
      fetchPeriods: ({String? status}) async {
        if (periodsFail) throw Exception('offline');
        return periods ?? _periods;
      },
      fetchExpenses: fetchExpenses,
    ),
  ));
  await tester.pumpAndSettle();
}

String _summary(WidgetTester tester) => tester.widget<Text>(find.byKey(const Key('completed-hires-summary'))).data!;

Future<void> _pick(WidgetTester tester, {required int dropdown, required String option}) async {
  await tester.tap(find.byType(DropdownButton<int?>).at(dropdown));
  await tester.pumpAndSettle();
  await tester.tap(find.text(option).last);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('opens on this month, asking the server for exactly completed hires', (tester) async {
    final api = _Api((call) async => HirePage(items: _hires('Done', 3), total: 3));

    await _show(tester, api);

    expect(api.calls.single.year, 2026);
    expect(api.calls.single.month, 9);
    expect(api.calls.single.status, 'completed');
    expect(api.calls.single.page, 1);
    expect(find.text('Completed Hires'), findsOneWidget); // app bar title
    expect(_summary(tester), '3 hires · September 2026');
    for (final label in ['Done 1', 'Done 2', 'Done 3']) {
      expect(find.text(label), findsOneWidget);
    }
  });

  testWidgets('shows a spinner until the first page arrives', (tester) async {
    final answer = Completer<HirePage>();
    final api = _Api((call) => answer.future);

    await tester.pumpWidget(MaterialApp(
      home: CompletedHiresScreen(now: _now, fetchHires: api.fetch, fetchPeriods: ({String? status}) async => _periods),
    ));
    await tester.pump();

    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(_summary(tester), 'Loading…');

    answer.complete(HirePage(items: _hires('Done', 1), total: 1));
    await tester.pumpAndSettle();

    expect(find.byType(CircularProgressIndicator), findsNothing);
    expect(find.text('Done 1'), findsOneWidget);
  });

  testWidgets('no completed hires in the period says so', (tester) async {
    final api = _Api((call) async => HirePage(items: const [], total: 0));

    await _show(tester, api);

    expect(find.text('No completed hires in September 2026.'), findsOneWidget);
    expect(_summary(tester), '0 hires · September 2026');
  });

  group('the filter', () {
    testWidgets('choosing another year loads that whole year', (tester) async {
      final api = _Api((call) async => HirePage(items: const [], total: 0));
      await _show(tester, api);

      await _pick(tester, dropdown: 0, option: '2025');

      expect(api.calls.last.year, 2025);
      expect(api.calls.last.month, isNull);
      expect(_summary(tester), '0 hires · 2025');
      expect(find.text('No completed hires in 2025.'), findsOneWidget);
    });

    testWidgets('then a month of that year', (tester) async {
      final api = _Api((call) async => HirePage(items: _hires('Old', 2), total: 2));
      await _show(tester, api);

      await _pick(tester, dropdown: 0, option: '2025');
      await _pick(tester, dropdown: 1, option: 'December');

      expect(api.calls.last.year, 2025);
      expect(api.calls.last.month, 12);
      expect(_summary(tester), '2 hires · December 2025');
    });

    testWidgets('"All years" shows everything', (tester) async {
      final api = _Api((call) async => HirePage(items: _hires('Any', 4), total: 4));
      await _show(tester, api);

      await _pick(tester, dropdown: 0, option: 'All years');

      expect(api.calls.last.year, isNull);
      expect(api.calls.last.month, isNull);
      expect(_summary(tester), '4 hires · all time');
    });

    testWidgets('"This month" appears once the filter has moved, and takes it back', (tester) async {
      final api = _Api((call) async => HirePage(items: const [], total: 0));
      await _show(tester, api);
      expect(find.byKey(const Key('completed-hires-this-month')), findsNothing);

      await _pick(tester, dropdown: 0, option: '2025');
      expect(find.byKey(const Key('completed-hires-this-month')), findsOneWidget);

      await tester.tap(find.byKey(const Key('completed-hires-this-month')));
      await tester.pumpAndSettle();

      expect(api.calls.last.year, 2026);
      expect(api.calls.last.month, 9);
      expect(find.byKey(const Key('completed-hires-this-month')), findsNothing);
    });

    testWidgets('still works when the list of periods could not be loaded', (tester) async {
      final api = _Api((call) async => HirePage(items: _hires('Done', 1), total: 1));

      await _show(tester, api, periodsFail: true);

      expect(find.text('Done 1'), findsOneWidget);
      await _pick(tester, dropdown: 0, option: 'All years');
      expect(api.calls.last.year, isNull);
    });
  });

  testWidgets('a long list loads a page at a time with a Load more button', (tester) async {
    final api = _Api((call) async {
      if (call.page == 1) return HirePage(items: _hires('A', 3), total: 5, currentPage: 1, lastPage: 2);
      return HirePage(items: _hires('B', 2), total: 5, currentPage: 2, lastPage: 2);
    });

    await _show(tester, api);
    expect(find.byKey(const Key('completed-hires-load-more')), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('completed-hires-load-more')));
    await tester.tap(find.byKey(const Key('completed-hires-load-more')));
    await tester.pumpAndSettle();

    expect(api.calls.map((c) => c.page), [1, 2]);
    expect(find.text('A 1'), findsOneWidget);
    expect(find.text('B 1'), findsOneWidget);
    expect(find.byKey(const Key('completed-hires-load-more')), findsNothing);
  });

  testWidgets('a failed first load shows the error and Try again', (tester) async {
    var fail = true;
    final api = _Api((call) async {
      if (fail) throw Exception('No connection');
      return HirePage(items: _hires('Done', 1), total: 1);
    });

    await _show(tester, api);
    expect(find.textContaining('No connection'), findsOneWidget);

    fail = false;
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();

    expect(find.text('Done 1'), findsOneWidget);
    expect(find.textContaining('No connection'), findsNothing);
  });

  testWidgets('expanding a card in the list loads and shows its expenses', (tester) async {
    final hire = _hire('Day Tour');
    final api = _Api((call) async => HirePage(items: [hire], total: 1));

    await _show(tester, api, fetchExpenses: (id) async {
      expect(id, hire.id);
      return [HireExpense(id: 1, category: 'fuel', categoryLabel: 'Fuel', amount: 250)];
    });

    await tester.tap(find.byKey(ValueKey('completed-hire-header-${hire.id}')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('completed-hire-expenses-panel')), findsOneWidget);
    expect(find.text('Fuel'), findsOneWidget);
  });
}
