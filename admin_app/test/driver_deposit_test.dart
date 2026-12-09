import 'package:admin_app/screens/driver_detail_screen.dart';
import 'package:admin_app/models/driver.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_server.dart';

Future<void> _openDeposit(WidgetTester tester, FakeServer server) async {
  tester.view.physicalSize = const Size(412, 900);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);

  // A test that calls this twice must not find a previous call's pushed
  // Deposit page still sitting on the Navigator — pumpWidget reuses a
  // structurally-identical tree rather than rebuilding it, and a pushed
  // route survives that. Tear down fully first.
  await tester.pumpWidget(const SizedBox.shrink());
  await tester.pump();

  await server.install();
  final driver = Driver.fromJson(server.drivers.first);
  await tester.pumpWidget(MaterialApp(
    home: DriverDetailScreen(driver: driver, user: server.adminUser),
  ));
  await tester.pumpAndSettle();

  await tester.tap(find.byKey(const Key('section-deposit')));
  await tester.pumpAndSettle();
}

FakeServer _server({Map<String, dynamic>? driverDeposit}) {
  final server = FakeServer(drivers: [driverJson(id: 1, name: 'ZZZ Test Nimal')]);
  if (driverDeposit != null) server.driverDeposit = driverDeposit;
  return server;
}

void main() {
  testWidgets('says so when there is no deposit activity this month', (tester) async {
    await _openDeposit(tester, _server());

    expect(find.text('No deposit activity'), findsOneWidget);
  });

  testWidgets('shows the deposit breakdown and balance for the month', (tester) async {
    final server = _server(
      driverDeposit: defaultDriverDepositJson(
        hireFullValueTotal: 1000,
        cashTotal: 1000,
        creditTotal: 0,
        depositAmount: 1000,
        transferredTotal: 0,
        balance: 1000,
        netSalaryPayable: 160,
        finalNetPayable: -840,
      ),
    );
    await _openDeposit(tester, server);

    expect(find.byKey(const Key('driver-deposit-body')), findsOneWidget);
    expect(find.text('Deposit Amount'), findsOneWidget);
    expect(find.text('Rs. 1,000.00'), findsWidgets); // deposit amount + balance
    expect(find.text('Net Payable Salary'), findsOneWidget);
    expect(find.text('-Rs. 840.00'), findsOneWidget);
  });

  testWidgets('shows what has already been transferred, reducing the balance', (tester) async {
    final server = _server(
      driverDeposit: defaultDriverDepositJson(
        depositAmount: 1000,
        transferredTotal: 400,
        balance: 600,
      ),
    );
    await _openDeposit(tester, server);

    expect(find.text('Already Transferred'), findsOneWidget);
    expect(find.text('-Rs. 400.00'), findsOneWidget);
    expect(find.text('Rs. 600.00'), findsOneWidget);
  });

  testWidgets('lists the deposit history, most recent first', (tester) async {
    final server = _server(
      driverDeposit: defaultDriverDepositJson(
        depositAmount: 1000,
        transferredTotal: 650,
        balance: 350,
        depositTransfers: [
          driverDepositTransferJson(id: 2, amount: 250, createdAt: '2026-09-20T09:00:00+00:00'),
          driverDepositTransferJson(id: 1, amount: 400, createdAt: '2026-09-05T09:00:00+00:00', slipUrl: null),
        ],
      ),
    );
    await _openDeposit(tester, server);

    expect(find.text('Deposit History (2)'), findsOneWidget);
    expect(find.text('Rs. 250.00'), findsOneWidget);
    expect(find.text('Rs. 400.00'), findsOneWidget);
    expect(find.text('Sep 20, 2026 · 9:00 AM'), findsOneWidget);
    expect(find.text('Sep 5, 2026 · 9:00 AM'), findsOneWidget);
  });

  testWidgets('shows no history section for a month with no transfers', (tester) async {
    final server = _server(
      driverDeposit: defaultDriverDepositJson(depositAmount: 1000, balance: 1000),
    );
    await _openDeposit(tester, server);

    expect(find.text('Deposit History'), findsNothing);
  });

  testWidgets('lists arrears loans and opens the deduction schedule on tap', (tester) async {
    final server = _server(
      driverDeposit: defaultDriverDepositJson(
        depositAmount: 300,
        balance: 300,
        arrearsLoans: [
          driverArrearsLoanJson(
            id: 5,
            amount: 300,
            deductionType: 'installments',
            deductionTypeLabel: 'Split across upcoming months',
            // A year away from "now" on purpose, so these deduction months
            // never collide with the month-stepper header's current label.
            deductions: [
              {'year': DateTime.now().year + 1, 'month': 1, 'amount': 150},
              {'year': DateTime.now().year + 1, 'month': 2, 'amount': 150},
            ],
          ),
        ],
      ),
    );
    await _openDeposit(tester, server);

    expect(find.text('Arrears Loans'), findsOneWidget);
    expect(find.text('Split across upcoming months'), findsOneWidget);

    await tester.tap(find.text('Rs. 300.00').last);
    await tester.pumpAndSettle();

    expect(find.text('Arrears Loan Schedule'), findsOneWidget);
    expect(find.text('January ${DateTime.now().year + 1}'), findsOneWidget);
    expect(find.text('February ${DateTime.now().year + 1}'), findsOneWidget);
  });

  testWidgets('stepping to the previous month asks for that period', (tester) async {
    final now = DateTime.now();
    final lastMonth = DateTime(now.year, now.month - 1);
    final server = _server();
    await _openDeposit(tester, server);

    await tester.tap(find.byKey(const Key('driver-deposit-month-prev')));
    await tester.pumpAndSettle();

    final requests = server.requestsTo('/api/admin/drivers/1/deposit');
    expect(requests.last.url.queryParameters['year'], '${lastMonth.year}');
    expect(requests.last.url.queryParameters['month'], '${lastMonth.month}');
  });
}
