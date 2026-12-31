import 'dart:convert';

import 'package:admin_app/models/admin_user.dart';
import 'package:admin_app/models/vehicle_maintenance_record.dart';
import 'package:admin_app/services/api_client.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mime/mime.dart';

/// A tiny in-memory stand-in for the Laravel admin API, so the real screens
/// and the real [ApiClient] run end to end in widget tests. Anything a test
/// wants to check about what the app asked for is in [requests].
class FakeServer {
  FakeServer({
    List<Map<String, dynamic>>? vehicles,
    Map<int, List<Map<String, dynamic>>>? hires,
    List<Map<String, dynamic>>? allHires,
    Map<int, List<Map<String, dynamic>>>? maintenanceRecords,
    this.dashboard,
    this.canViewVehicles = true,
    this.canCreateVehicles = true,
    this.canUpdateVehicles = true,
    this.canDeleteVehicles = true,
    this.canViewDrivers = true,
    this.canCreateDrivers = true,
    this.canUpdateDrivers = true,
    this.canDeleteDrivers = true,
    this.canViewCustomers = true,
    this.canCreateCustomers = true,
    this.canUpdateCustomers = true,
    this.canDeleteCustomers = true,
    this.canCreateHires = true,
    this.canUpdateHires = true,
    this.canDeleteHires = true,
    this.canViewMyExpenses = true,
    this.canCreateMyExpenses = true,
    this.canUpdateMyExpenses = true,
    this.canDeleteMyExpenses = true,
    this.pageSize = 20,
    List<Map<String, dynamic>>? expenses,
    List<Map<String, dynamic>>? expenseCategories,
    List<Map<String, dynamic>>? incomes,
    List<Map<String, dynamic>>? revenues,
    List<Map<String, dynamic>>? drivers,
    Map<int, List<Map<String, dynamic>>>? driverExpenses,
    List<Map<String, dynamic>>? customers,
    List<Map<String, dynamic>>? referenceDrivers,
    List<Map<String, dynamic>>? referenceCustomers,
    this.profitBeforeExpenses = 6400,
    this.otherIncomeTotal = 0,
    this.otherIncomeCount = 0,
    this.otherCompanyRevenueTotal = 0,
    this.otherCompanyRevenueCount = 0,
    Map<int, Map<String, dynamic>>? periods,
    Map<String, Map<String, dynamic>>? statsByPeriod,
  })  : vehicles = vehicles ?? [],
        hires = hires ?? {},
        allHires = allHires ?? [],
        maintenanceRecords = maintenanceRecords ?? {},
        expenses = expenses ?? [],
        expenseCategories = expenseCategories ?? defaultExpenseCategories(),
        incomes = incomes ?? [],
        revenues = revenues ?? [],
        drivers = drivers ?? [],
        driverExpenses = driverExpenses ?? {},
        customers = customers ?? [],
        referenceDrivers = referenceDrivers ?? [
          {'id': 1, 'name': 'ZZZ Test Driver'},
        ],
        referenceCustomers = referenceCustomers ?? [
          {'id': 1, 'name': 'ZZZ Test Customer', 'phone': '0770000000'},
        ],
        periods = periods ?? {},
        statsByPeriod = statsByPeriod ?? {};

  final List<Map<String, dynamic>> vehicles;

  /// Hires per vehicle id, each already in the API's JSON shape and already
  /// tagged with a "_tab" the fake serves them under.
  final Map<int, List<Map<String, dynamic>>> hires;

  /// The flat list GET /admin/hires answers with — HiresScreen's general,
  /// not-scoped-to-one-vehicle list (independent of [hires] above).
  final List<Map<String, dynamic>> allHires;

  /// Maintenance records per vehicle id, each already in the API's JSON
  /// shape (see [vehicleMaintenanceRecordJson]) — mirrors [hires] above.
  final Map<int, List<Map<String, dynamic>>> maintenanceRecords;

  /// The raw JSON GET /admin/dashboard answers with; [defaultDashboardJson]
  /// when not set.
  Map<String, dynamic>? dashboard;

  /// The raw JSON GET /admin/drivers/{id}/summary answers with, for every
  /// driver and every month asked — [defaultDriverSummaryJson] when not set.
  Map<String, dynamic>? driverSummary;

  /// The raw JSON GET /admin/drivers/{id}/deposit answers with, for every
  /// driver and every month asked — [defaultDriverDepositJson] when not set.
  Map<String, dynamic>? driverDeposit;

  bool canViewVehicles;
  bool canCreateVehicles;
  bool canUpdateVehicles;
  bool canDeleteVehicles;
  bool canViewDrivers;
  bool canCreateDrivers;
  bool canUpdateDrivers;
  bool canDeleteDrivers;
  bool canViewCustomers;
  bool canCreateCustomers;
  bool canUpdateCustomers;
  bool canDeleteCustomers;
  bool canCreateHires;
  bool canUpdateHires;
  bool canDeleteHires;
  bool canViewMyExpenses;
  bool canCreateMyExpenses;
  bool canUpdateMyExpenses;
  bool canDeleteMyExpenses;
  int pageSize;

  /// The driver roster and customer list, each in the API's JSON shape.
  final List<Map<String, dynamic>> drivers;
  final List<Map<String, dynamic>> customers;

  /// Each driver's logged hire_expenses rows, keyed by driver id — mirrors
  /// [hires] above, which is keyed by vehicle id the same way.
  final Map<int, List<Map<String, dynamic>>> driverExpenses;

  /// Id/name options for the hire form's and hire filter's driver/customer
  /// dropdowns (GET /admin/hires/reference-data) — independent of [drivers]
  /// and [customers] above, which back the full Drivers/Customers list pages.
  final List<Map<String, dynamic>> referenceDrivers;
  final List<Map<String, dynamic>> referenceCustomers;

  /// The signed-in user the fake's flags describe — for a test that mounts a
  /// tab screen (VehiclesDashboardScreen, DriversTab, ...) directly instead
  /// of through HomeScreen, which is what normally fetches /admin/me.
  AdminUser get adminUser => AdminUser(
        id: 1,
        name: 'ZZZ Test Admin',
        email: 'zzz@example.test',
        canCreateHires: canCreateHires,
        canUpdateHires: canUpdateHires,
        canDeleteHires: canDeleteHires,
        canViewVehicles: canViewVehicles,
        canCreateVehicles: canCreateVehicles,
        canUpdateVehicles: canUpdateVehicles,
        canDeleteVehicles: canDeleteVehicles,
        canViewDrivers: canViewDrivers,
        canCreateDrivers: canCreateDrivers,
        canUpdateDrivers: canUpdateDrivers,
        canDeleteDrivers: canDeleteDrivers,
        canViewCustomers: canViewCustomers,
        canCreateCustomers: canCreateCustomers,
        canUpdateCustomers: canUpdateCustomers,
        canDeleteCustomers: canDeleteCustomers,
        canViewMyExpenses: canViewMyExpenses,
        canCreateMyExpenses: canCreateMyExpenses,
        canUpdateMyExpenses: canUpdateMyExpenses,
        canDeleteMyExpenses: canDeleteMyExpenses,
      );

  /// The owner's expenses, in the API's shape, and the categories they are filed under.
  final List<Map<String, dynamic>> expenses;
  final List<Map<String, dynamic>> expenseCategories;

  /// The owner's other income, in the API's shape.
  final List<Map<String, dynamic>> incomes;

  /// Revenue from bookings made through other rental companies, in the API's shape.
  final List<Map<String, dynamic>> revenues;

  /// The month's profit from hires — whatever month is asked for.
  num profitBeforeExpenses;

  /// Other income (not a hire) for whatever month is asked for; it is added to My Profit.
  num otherIncomeTotal;
  int otherIncomeCount;

  /// Credited revenue from other companies for whatever month is asked for; it is added to My Profit.
  num otherCompanyRevenueTotal;
  int otherCompanyRevenueCount;


  /// Per vehicle id: the {years, months_by_year} the periods endpoint answers with.
  final Map<int, Map<String, dynamic>> periods;

  /// "year-month" (or just "year") -> the stats a vehicle shows when viewed for that period.
  final Map<String, Map<String, dynamic>> statsByPeriod;

  /// Fail only requests of this HTTP method, e.g. {'DELETE': 403}.
  final Map<String, int> failMethods = {};

  final List<http.Request> requests = [];
  final List<Map<String, dynamic>> createdVehicles = [];
  final List<({int id, Map<String, dynamic> body})> updatedVehicles = [];
  final List<int> deletedVehicles = [];
  final List<({Map<String, String> fields, String? billFilename})> createdMaintenanceRecords = [];
  final List<int> deletedMaintenanceRecords = [];
  final List<Map<String, dynamic>> createdDrivers = [];
  final List<({int id, Map<String, dynamic> body})> updatedDrivers = [];
  final List<int> deletedDrivers = [];
  final List<({int id, Map<String, dynamic> body})> savedDriverExpenses = [];
  final List<int> deletedDriverExpenses = [];
  final List<({int driverId, Map<String, dynamic> body})> createdDriverExpenses = [];
  final List<Map<String, dynamic>> createdCustomers = [];
  final List<({int id, Map<String, dynamic> body})> updatedCustomers = [];
  final List<int> deletedCustomers = [];
  final List<Map<String, dynamic>> createdHires = [];
  final List<({int id, Map<String, dynamic> body})> updatedHires = [];
  final List<int> deletedHires = [];
  final List<({int hireId, Map<String, dynamic> body})> claimedPayments = [];
  final List<({int hireId, int paymentId})> deletedPayments = [];
  final List<({int? id, Map<String, dynamic> body})> savedExpenses = [];
  final List<int> deletedExpenses = [];
  final List<({int? id, Map<String, dynamic> body})> savedIncomes = [];
  final List<int> deletedIncomes = [];
  final List<({int? id, Map<String, String> fields, String? slipFilename})> savedRevenues = [];
  final List<int> deletedRevenues = [];
  final List<String> createdCategories = [];
  final List<({int id, String name})> renamedCategories = [];
  final List<int> deletedCategories = [];

  /// When set, every request fails with this HTTP status and message.
  int? failWith;

  Future<void> install() async {
    ApiClient.instance.useHttpClient(MockClient(_handle));

    // Secure storage has no platform side in a widget test; answer "nothing
    // stored" instead of leaving the call hanging.
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('plugins.it_nomads.com/flutter_secure_storage'),
      (call) async => null,
    );
  }

  List<String> get paths => requests.map((r) => r.url.path).toList();

  Iterable<http.Request> requestsTo(String path) => requests.where((r) => r.url.path == path);

  http.Response _json(Object body, [int status = 200]) => http.Response(
        jsonEncode(body),
        status,
        headers: {'content-type': 'application/json'},
      );

  static String _tidy(String name) => name.trim().replaceAll(RegExp(r'\s+'), ' ');

  String? _categoryNameProblem(String name, int? ownId) {
    if (name.isEmpty) return 'The name field is required.';
    final taken = expenseCategories.any((c) => c['id'] != ownId && (c['name'] as String).toLowerCase() == name.toLowerCase());
    return taken ? 'A category with this name already exists.' : null;
  }

  Map<String, dynamic> _addCategory(String name) {
    final base = name.toLowerCase().replaceAll(RegExp(r'[^a-z0-9]+'), '-').replaceAll(RegExp(r'^-|-$'), '');
    var key = base.isEmpty ? 'category' : base;
    for (var n = 2; expenseCategories.any((c) => c['key'] == key); n++) {
      key = '${base.isEmpty ? 'category' : base}-$n';
    }
    final category = {
      'id': (expenseCategories.map((c) => c['id'] as int).fold<int>(0, (a, b) => a > b ? a : b)) + 1,
      'key': key,
      'name': name,
    };
    expenseCategories.add(category);
    expenseCategories.sort((a, b) => (a['name'] as String).compareTo(b['name'] as String));
    return category;
  }

  Map<String, dynamic> _categoryJson(Map<String, dynamic> category) => {
        ...category,
        'expenses_count': expenses.where((e) => e['category'] == category['key']).length,
      };

  String _categoryName(String key) =>
      expenseCategories.where((c) => c['key'] == key).map((c) => c['name'] as String).firstOrNull ?? key;

  ({int year, int month, int page, String search}) _period(http.Request request) {
    final q = request.url.queryParameters;
    final now = DateTime.now();
    return (
      year: int.parse(q['year'] ?? '${now.year}'),
      month: int.parse(q['month'] ?? '${now.month}'),
      page: int.parse(q['page'] ?? '1'),
      search: (q['search'] ?? '').toLowerCase(),
    );
  }

  static bool _inMonth(Map<String, dynamic> row, String dateKey, int year, int month) =>
      (row[dateKey] as String).startsWith('$year-${month.toString().padLeft(2, '0')}');

  /// The cards' figures for one month, worked out from what is in the fake's lists
  /// (plus whatever fixed [otherIncomeTotal] / [otherIncomeCount] a test set).
  Map<String, dynamic> _summary(int year, int month) {
    final inMonth = expenses.where((e) => _inMonth(e, 'expense_date', year, month)).toList();
    final total = inMonth.fold<double>(0, (sum, e) => sum + (e['amount'] as num));
    final incomeInMonth = incomes.where((i) => _inMonth(i, 'income_date', year, month)).toList();
    final income = otherIncomeTotal + incomeInMonth.fold<double>(0, (sum, i) => sum + (i['amount'] as num));
    final revenueInMonth = revenues.where((r) => _inMonth(r, 'revenue_date', year, month)).toList();
    final revenue =
        otherCompanyRevenueTotal + revenueInMonth.fold<double>(0, (sum, r) => sum + (r['balance'] as num));
    final revenueFullAmount = revenueInMonth.fold<double>(0, (sum, r) => sum + (r['full_amount'] as num));
    final revenueVehicleAmount = revenueInMonth.fold<double>(0, (sum, r) => sum + (r['vehicle_amount'] as num));

    final byCategory = <String, double>{};
    for (final e in inMonth) {
      byCategory[e['category'] as String] = (byCategory[e['category']] ?? 0) + (e['amount'] as num);
    }
    final sorted = byCategory.entries.toList()..sort((a, b) => b.value.compareTo(a.value));

    return {
      'year': year,
      'month': month,
      'label': '${_monthNames[month - 1]} $year',
      'total': total,
      'record_count': inMonth.length,
      'profit_before_expenses': profitBeforeExpenses,
      'other_income_total': income,
      'other_income_count': otherIncomeCount + incomeInMonth.length,
      'other_company_revenue_total': revenue,
      'other_company_revenue_count': otherCompanyRevenueCount + revenueInMonth.length,
      'other_company_revenue_full_amount_total': revenueFullAmount,
      'other_company_revenue_vehicle_amount_total': revenueVehicleAmount,
      'my_profit': profitBeforeExpenses + income + revenue - total,
      'by_category': [for (final e in sorted) {'key': e.key, 'name': _categoryName(e.key), 'total': e.value}],
      'breakdown': {
        'our_hire_value_total': 8000,
        'expenses_total': 0,
        'net_before_salary': 8000,
        'salary_percentage': 20,
        'salary_total': 1600,
        'leasing_installment_total': 0,
        'repair_cost_total': 0,
        'profit_total': profitBeforeExpenses,
      },
    };
  }

  List<int> _years(int year) {
    int yearOf(Map<String, dynamic> row, String key) => int.parse((row[key] as String).substring(0, 4));
    return {
      DateTime.now().year,
      year,
      ...expenses.map((e) => yearOf(e, 'expense_date')),
      ...incomes.map((i) => yearOf(i, 'income_date')),
      ...revenues.map((r) => yearOf(r, 'revenue_date')),
    }.toList()
      ..sort((a, b) => b.compareTo(a));
  }

  http.Response _expensesList(http.Request request) {
    final q = request.url.queryParameters;
    final p = _period(request);

    final matching = expenses
        .where((e) => _inMonth(e, 'expense_date', p.year, p.month))
        .where((e) => q['category'] == null || e['category'] == q['category'])
        .where((e) => p.search.isEmpty || '${e['title']} ${e['notes'] ?? ''}'.toLowerCase().contains(p.search))
        .toList()
      ..sort((a, b) => (b['expense_date'] as String).compareTo(a['expense_date'] as String));

    final start = (p.page - 1) * pageSize;
    return _json({
      'data': matching.skip(start).take(pageSize).toList(),
      'meta': {'current_page': p.page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
      'summary': _summary(p.year, p.month),
      'filtered_total': matching.fold<double>(0, (sum, e) => sum + (e['amount'] as num)),
      'years': _years(p.year),
    });
  }

  http.Response _incomesList(http.Request request) {
    final p = _period(request);

    final matching = incomes
        .where((i) => _inMonth(i, 'income_date', p.year, p.month))
        .where((i) => p.search.isEmpty || '${i['title']} ${i['notes'] ?? ''}'.toLowerCase().contains(p.search))
        .toList()
      ..sort((a, b) => (b['income_date'] as String).compareTo(a['income_date'] as String));

    final start = (p.page - 1) * pageSize;
    return _json({
      'data': matching.skip(start).take(pageSize).toList(),
      'meta': {'current_page': p.page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
      'summary': _summary(p.year, p.month),
      'filtered_total': matching.fold<double>(0, (sum, i) => sum + (i['amount'] as num)),
      'years': _years(p.year),
    });
  }

  http.Response _incomeSave(http.Request request, int? id) {
    final body = jsonDecode(request.body) as Map<String, dynamic>;
    savedIncomes.add((id: id, body: body));

    http.Response invalid(String field, String message) =>
        _json({'message': message, 'errors': {field: [message]}}, 422);

    if (((body['title'] ?? '') as String).trim().isEmpty) return invalid('title', 'The title field is required.');
    final amount = num.tryParse('${body['amount']}');
    if (amount == null || amount <= 0) return invalid('amount', 'The amount field must be at least 0.01.');

    final saved = {
      'id': id ?? (incomes.map((i) => i['id'] as int).fold<int>(0, (a, b) => a > b ? a : b)) + 1,
      'title': (body['title'] as String).trim(),
      'amount': amount,
      'income_date': body['income_date'],
      'notes': body['notes'],
    };

    if (id == null) {
      incomes.add(saved);
    } else {
      final index = incomes.indexWhere((i) => i['id'] == id);
      if (index < 0) return _json({'message': 'Not found.'}, 404);
      incomes[index] = saved;
    }

    return _json({'data': saved}, id == null ? 201 : 200);
  }

  http.Response _revenuesList(http.Request request) {
    final p = _period(request);

    final matching = revenues
        .where((r) => _inMonth(r, 'revenue_date', p.year, p.month))
        .where((r) =>
            p.search.isEmpty ||
            '${r['hire']} ${r['booking_number']} ${r['vehicle']}'.toLowerCase().contains(p.search))
        .toList()
      ..sort((a, b) => (b['revenue_date'] as String).compareTo(a['revenue_date'] as String));

    final start = (p.page - 1) * pageSize;
    return _json({
      'data': matching.skip(start).take(pageSize).toList(),
      'meta': {'current_page': p.page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
      'summary': _summary(p.year, p.month),
      'filtered_total': matching.fold<double>(0, (sum, r) => sum + (r['balance'] as num)),
      'years': _years(p.year),
    });
  }

  /// [saveOtherCompanyRevenue] always sends multipart (even with no photo),
  /// so this parses fields/file out of the raw body itself rather than
  /// `jsonDecode`-ing it the way [_incomeSave] does.
  Future<http.Response> _revenueSave(http.Request request, int? id) async {
    final multipart = await _parseMultipart(request);
    final fields = multipart.fields;
    savedRevenues.add((id: id, fields: fields, slipFilename: multipart.slipFilename));

    http.Response invalid(String field, String message) =>
        _json({'message': message, 'errors': {field: [message]}}, 422);

    for (final field in ['hire', 'booking_number', 'vehicle']) {
      if ((fields[field] ?? '').trim().isEmpty) return invalid(field, 'The $field field is required.');
    }
    final fullAmount = num.tryParse(fields['full_amount'] ?? '');
    if (fullAmount == null || fullAmount < 0) return invalid('full_amount', 'The full amount field must be at least 0.');
    final creditedAmount = num.tryParse(fields['credited_amount'] ?? '');
    if (creditedAmount == null || creditedAmount < 0) {
      return invalid('credited_amount', 'The credited amount field must be at least 0.');
    }
    final balance = num.tryParse(fields['balance'] ?? '');
    if (balance == null) return invalid('balance', 'The balance field must be a number.');
    final vehicleAmount = num.tryParse(fields['vehicle_amount'] ?? '');
    if (vehicleAmount == null || vehicleAmount < 0) {
      return invalid('vehicle_amount', 'The vehicle amount field must be at least 0.');
    }

    final existing = id == null ? null : revenues.where((r) => r['id'] == id).firstOrNull;
    if (id != null && existing == null) return _json({'message': 'Not found.'}, 404);

    final saved = {
      'id': id ?? (revenues.map((r) => r['id'] as int).fold<int>(0, (a, b) => a > b ? a : b)) + 1,
      'hire': fields['hire']!.trim(),
      'booking_number': fields['booking_number']!.trim(),
      'vehicle': fields['vehicle']!.trim(),
      'full_amount': fullAmount,
      'credited_amount': creditedAmount,
      'balance': balance,
      'vehicle_amount': vehicleAmount,
      'revenue_date': fields['revenue_date'],
      // A newly uploaded photo replaces whatever slip the entry already had;
      // no new photo on an edit leaves the existing one untouched.
      'slip_url': multipart.slipFilename != null
          ? 'http://localhost/fake-slip/${multipart.slipFilename}'
          : existing?['slip_url'],
    };

    if (id == null) {
      revenues.add(saved);
    } else {
      final index = revenues.indexWhere((r) => r['id'] == id);
      revenues[index] = saved;
    }

    return _json({'data': saved}, id == null ? 201 : 200);
  }

  /// Pulls the text fields and an optional "slip" file's filename out of a
  /// multipart/form-data request body — [ApiClient.saveOtherCompanyRevenue]
  /// always sends one (it's the only multipart upload admin_app does), and
  /// [MockClient] hands this handler the raw encoded bytes, not pre-parsed
  /// fields, so this is the one place in the test harness that needs to
  /// speak multipart itself.
  Future<({Map<String, String> fields, String? slipFilename})> _parseMultipart(http.Request request) async {
    final contentType = request.headers['content-type'] ?? '';
    final boundaryMatch = RegExp(r'boundary=(.+)$').firstMatch(contentType);
    final fields = <String, String>{};
    String? slipFilename;
    if (boundaryMatch == null) return (fields: fields, slipFilename: slipFilename);

    final boundary = boundaryMatch.group(1)!.replaceAll('"', '');
    final parts = await MimeMultipartTransformer(boundary).bind(Stream.value(request.bodyBytes)).toList();

    for (final part in parts) {
      final disposition = part.headers['content-disposition'] ?? '';
      final name = RegExp(r'name="([^"]*)"').firstMatch(disposition)?.group(1) ?? '';
      final filename = RegExp(r'filename="([^"]*)"').firstMatch(disposition)?.group(1);
      final bytes = await part.fold<List<int>>(<int>[], (acc, chunk) => acc..addAll(chunk));

      if (filename != null && filename.isNotEmpty) {
        slipFilename = filename;
      } else {
        fields[name] = utf8.decode(bytes);
      }
    }

    return (fields: fields, slipFilename: slipFilename);
  }

  static const _monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  http.Response _expenseSave(http.Request request, int? id) {
    final body = jsonDecode(request.body) as Map<String, dynamic>;
    savedExpenses.add((id: id, body: body));

    Map<String, dynamic> errors(String field, String message) => {
          'message': message,
          'errors': {field: [message]},
        };

    if (((body['title'] ?? '') as String).trim().isEmpty) return _json(errors('title', 'The title field is required.'), 422);
    final amount = num.tryParse('${body['amount']}');
    if (amount == null || amount <= 0) return _json(errors('amount', 'The amount field must be at least 0.01.'), 422);

    var category = body['category'] as String;
    if (category == '__new__') {
      final name = _tidy((body['new_category'] ?? '') as String);
      if (name.isEmpty) return _json(errors('new_category', 'Type a name for the new category.'), 422);
      final existing = expenseCategories.where((c) => (c['name'] as String).toLowerCase() == name.toLowerCase()).firstOrNull;
      category = (existing ?? _addCategory(name))['key'] as String;
    } else if (!expenseCategories.any((c) => c['key'] == category)) {
      return _json(errors('category', 'The selected category is invalid.'), 422);
    }

    final saved = {
      'id': id ?? (expenses.map((e) => e['id'] as int).fold<int>(0, (a, b) => a > b ? a : b)) + 1,
      'title': (body['title'] as String).trim(),
      'category': category,
      'category_name': _categoryName(category),
      'amount': amount,
      'expense_date': body['expense_date'],
      'notes': body['notes'],
    };

    if (id == null) {
      expenses.add(saved);
    } else {
      final index = expenses.indexWhere((e) => e['id'] == id);
      if (index < 0) return _json({'message': 'Not found.'}, 404);
      expenses[index] = saved;
    }

    return _json({'data': saved}, id == null ? 201 : 200);
  }

  Future<http.Response> _handle(http.Request request) async {
    requests.add(request);
    final path = request.url.path.replaceFirst(RegExp(r'^/api'), '');

    if (failWith != null) return _json({'message': 'The server said no.'}, failWith!);
    if (failMethods[request.method] != null) {
      return _json({'message': 'The server said no.'}, failMethods[request.method]!);
    }

    if (path == '/admin/me') {
      return _json({
        'id': 1,
        'name': 'ZZZ Test Admin',
        'email': 'zzz@example.test',
        'can_create_hires': canCreateHires,
        'can_update_hires': canUpdateHires,
        'can_delete_hires': canDeleteHires,
        'can_view_my_expenses': canViewMyExpenses,
        'can_create_my_expenses': canCreateMyExpenses,
        'can_update_my_expenses': canUpdateMyExpenses,
        'can_delete_my_expenses': canDeleteMyExpenses,
        'can_view_vehicles': canViewVehicles,
        'can_create_vehicles': canCreateVehicles,
        'can_update_vehicles': canUpdateVehicles,
        'can_delete_vehicles': canDeleteVehicles,
        'can_view_drivers': canViewDrivers,
        'can_create_drivers': canCreateDrivers,
        'can_update_drivers': canUpdateDrivers,
        'can_delete_drivers': canDeleteDrivers,
        'can_view_customers': canViewCustomers,
        'can_create_customers': canCreateCustomers,
        'can_update_customers': canUpdateCustomers,
        'can_delete_customers': canDeleteCustomers,
      });
    }

    if (path == '/admin/my-expenses' && request.method == 'GET') return _expensesList(request);
    if (path == '/admin/my-expenses' && request.method == 'POST') return _expenseSave(request, null);
    final expenseOne = RegExp(r'^/admin/my-expenses/(\d+)$').firstMatch(path);
    if (expenseOne != null && request.method == 'PUT') return _expenseSave(request, int.parse(expenseOne.group(1)!));
    if (expenseOne != null && request.method == 'DELETE') {
      final id = int.parse(expenseOne.group(1)!);
      final found = expenses.where((e) => e['id'] == id).firstOrNull;
      if (found == null) return _json({'message': 'Not found.'}, 404);
      expenses.remove(found);
      deletedExpenses.add(id);
      return _json({'message': 'Expense "${found['title']}" was deleted.'});
    }

    if (path == '/admin/other-incomes' && request.method == 'GET') return _incomesList(request);
    if (path == '/admin/other-incomes' && request.method == 'POST') return _incomeSave(request, null);
    final incomeOne = RegExp(r'^/admin/other-incomes/(\d+)$').firstMatch(path);
    if (incomeOne != null && request.method == 'PUT') return _incomeSave(request, int.parse(incomeOne.group(1)!));
    if (incomeOne != null && request.method == 'DELETE') {
      final id = int.parse(incomeOne.group(1)!);
      final found = incomes.where((i) => i['id'] == id).firstOrNull;
      if (found == null) return _json({'message': 'Not found.'}, 404);
      incomes.remove(found);
      deletedIncomes.add(id);
      return _json({'message': 'Income "${found['title']}" was deleted.'});
    }

    // Always POST — create goes straight here, and an edit is spoofed as PUT
    // via a "_method" field (a true multipart PUT can't carry a file through
    // PHP's upload handling), so the id in the path is what tells them apart.
    if (path == '/admin/other-company-revenues' && request.method == 'GET') return _revenuesList(request);
    if (path == '/admin/other-company-revenues' && request.method == 'POST') return _revenueSave(request, null);
    final revenueOne = RegExp(r'^/admin/other-company-revenues/(\d+)$').firstMatch(path);
    if (revenueOne != null && request.method == 'POST') {
      return _revenueSave(request, int.parse(revenueOne.group(1)!));
    }
    if (revenueOne != null && request.method == 'DELETE') {
      final id = int.parse(revenueOne.group(1)!);
      final found = revenues.where((r) => r['id'] == id).firstOrNull;
      if (found == null) return _json({'message': 'Not found.'}, 404);
      revenues.remove(found);
      deletedRevenues.add(id);
      return _json({'message': 'Revenue "${found['hire']}" was deleted.'});
    }

    if (path == '/admin/my-expense-categories' && request.method == 'GET') {
      return _json({'data': expenseCategories.map(_categoryJson).toList()});
    }
    if (path == '/admin/my-expense-categories' && request.method == 'POST') {
      final name = _tidy(((jsonDecode(request.body) as Map<String, dynamic>)['name'] ?? '') as String);
      final problem = _categoryNameProblem(name, null);
      if (problem != null) return _json({'message': problem, 'errors': {'name': [problem]}}, 422);
      final created = _addCategory(name);
      createdCategories.add(name);
      return _json({'data': _categoryJson(created)}, 201);
    }
    final categoryOne = RegExp(r'^/admin/my-expense-categories/(\d+)$').firstMatch(path);
    if (categoryOne != null) {
      final id = int.parse(categoryOne.group(1)!);
      final category = expenseCategories.where((c) => c['id'] == id).firstOrNull;
      if (category == null) return _json({'message': 'Not found.'}, 404);

      if (request.method == 'PUT') {
        final name = _tidy(((jsonDecode(request.body) as Map<String, dynamic>)['name'] ?? '') as String);
        final problem = _categoryNameProblem(name, id);
        if (problem != null) return _json({'message': problem, 'errors': {'name': [problem]}}, 422);
        category['name'] = name;
        renamedCategories.add((id: id, name: name));
        return _json({'data': _categoryJson(category)});
      }

      if (request.method == 'DELETE') {
        final inUse = expenses.where((e) => e['category'] == category['key']).length;
        if (inUse > 0) {
          return _json({'message': '"${category['name']}" is used by $inUse ${inUse == 1 ? 'expense' : 'expenses'} — move or delete them first.'}, 422);
        }
        expenseCategories.remove(category);
        deletedCategories.add(id);
        return _json({'message': 'Category "${category['name']}" was deleted.'});
      }
    }

    if (path == '/admin/vehicles' && request.method == 'GET') {
      final search = (request.url.queryParameters['search'] ?? '').toLowerCase();
      final condition = request.url.queryParameters['condition'];
      final page = int.parse(request.url.queryParameters['page'] ?? '1');
      final matching = vehicles
          .where((v) => search.isEmpty || '${v['model']} ${v['condition']}'.toLowerCase().contains(search))
          .where((v) => condition == null || v['condition'] == condition)
          .toList();
      final start = (page - 1) * pageSize;
      final slice = matching.skip(start).take(pageSize).toList();
      return _json({
        'data': slice,
        'meta': {'current_page': page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
      });
    }

    if (path == '/admin/vehicles' && request.method == 'POST') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      if ((body['model'] as String? ?? '').isEmpty) {
        return _json({'message': 'The model field is required.', 'errors': {'model': ['The model field is required.']}}, 422);
      }
      createdVehicles.add(body);
      final vehicle = {
        'id': 100 + createdVehicles.length,
        ...body,
        'stats': zeroStats(),
      };
      vehicles.add(vehicle);
      return _json({'data': vehicle}, 201);
    }

    final vehicleHires = RegExp(r'^/admin/vehicles/(\d+)/hires$').firstMatch(path);
    if (vehicleHires != null) {
      final id = int.parse(vehicleHires.group(1)!);
      final tab = request.url.queryParameters['tab'] ?? 'all';
      final page = int.parse(request.url.queryParameters['page'] ?? '1');
      final year = request.url.queryParameters['year'];
      final month = request.url.queryParameters['month'];
      bool inPeriod(Map<String, dynamic> h) {
        if (year == null) return true;
        final tag = h['_month'] as String?; // "2026-09", from the hire's start time
        if (tag == null) return false;
        return month == null ? tag.startsWith('$year-') : tag == '$year-${month.padLeft(2, '0')}';
      }

      final all = (hires[id] ?? []).where((h) => tab == 'all' || h['_tab'] == tab).where(inPeriod).toList();
      final start = (page - 1) * pageSize;
      return _json({
        'data': all.skip(start).take(pageSize).map((h) => {...h}..remove('_tab')..remove('_month')).toList(),
        'meta': {'current_page': page, 'last_page': (all.length / pageSize).ceil().clamp(1, 999)},
      });
    }

    final vehiclePeriods = RegExp(r'^/admin/vehicles/(\d+)/periods$').firstMatch(path);
    if (vehiclePeriods != null) {
      final id = int.parse(vehiclePeriods.group(1)!);
      return _json(periods[id] ?? {'years': [], 'months_by_year': {}});
    }

    final vehicleMaintenance = RegExp(r'^/admin/vehicles/(\d+)/maintenance$').firstMatch(path);
    if (vehicleMaintenance != null) {
      final id = int.parse(vehicleMaintenance.group(1)!);
      final type = request.url.queryParameters['type'];
      final all = (maintenanceRecords[id] ?? []).where((r) => type == null || r['type'] == type).toList();
      return _json({'data': all});
    }

    if (path == '/admin/vehicle-maintenance' && request.method == 'POST') {
      final multipart = await _parseMultipart(request);
      final fields = multipart.fields;
      final billFilename = multipart.slipFilename;
      createdMaintenanceRecords.add((fields: fields, billFilename: billFilename));

      Map<String, dynamic> invalid(String field, String message) => {
            'message': message,
            'errors': {field: [message]},
          };

      final vehicleId = int.tryParse(fields['vehicle_id'] ?? '');
      final vehicle = vehicles.where((v) => v['id'] == vehicleId).firstOrNull;
      if (vehicleId == null || vehicle == null) return _json(invalid('vehicle_id', 'The selected vehicle is invalid.'), 422);

      final driverId = int.tryParse(fields['driver_id'] ?? '');
      final driver = drivers.where((d) => d['id'] == driverId).firstOrNull;
      final driverName = driver?['name'] as String? ?? referenceDrivers.where((d) => d['id'] == driverId).firstOrNull?['name'];
      if (driverId == null) return _json(invalid('driver_id', 'The selected driver is invalid.'), 422);

      final type = fields['type'];
      if (type == null || !vehicleMaintenanceTypes.containsKey(type)) {
        return _json(invalid('type', 'The selected type is invalid.'), 422);
      }

      final needsMileage = type == 'service' || type == 'repair';
      final mileage = int.tryParse(fields['mileage'] ?? '');
      if (needsMileage && mileage == null) return _json(invalid('mileage', 'The mileage field is required.'), 422);

      final cost = num.tryParse(fields['cost'] ?? '');
      if (cost == null || cost < 0.01) return _json(invalid('cost', 'The cost field must be at least 0.01.'), 422);

      if (billFilename == null) return _json(invalid('bill', 'The bill field is required.'), 422);

      final record = {
        'id': (maintenanceRecords.values.expand((r) => r).map((r) => r['id'] as int).fold<int>(0, (a, b) => a > b ? a : b)) + 1,
        'vehicle_id': vehicleId,
        'vehicle_model': vehicle['model'],
        'driver_id': driverId,
        'driver_name': driverName,
        'type': type,
        'type_label': vehicleMaintenanceTypes[type],
        'mileage': needsMileage ? mileage : null,
        'cost': cost,
        'description': (fields['description'] ?? '').isEmpty ? null : fields['description'],
        'bill_url': 'http://localhost/fake-bill/$billFilename',
        'created_at': DateTime.now().toIso8601String(),
      };
      maintenanceRecords.putIfAbsent(vehicleId, () => []).insert(0, record);

      return _json({'data': record}, 201);
    }

    final maintenanceOne = RegExp(r'^/admin/vehicle-maintenance/(\d+)$').firstMatch(path);
    if (maintenanceOne != null && request.method == 'DELETE') {
      final id = int.parse(maintenanceOne.group(1)!);
      for (final list in maintenanceRecords.values) {
        final record = list.where((r) => r['id'] == id).firstOrNull;
        if (record != null) {
          list.remove(record);
          deletedMaintenanceRecords.add(id);
          return _json({'message': 'Record was deleted.'});
        }
      }
      return _json({'message': 'Not found.'}, 404);
    }

    final vehicleOne = RegExp(r'^/admin/vehicles/(\d+)$').firstMatch(path);
    if (vehicleOne != null) {
      final id = int.parse(vehicleOne.group(1)!);
      final vehicle = vehicles.where((v) => v['id'] == id).firstOrNull;
      if (vehicle == null) return _json({'message': 'Not found.'}, 404);

      if (request.method == 'PUT') {
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        updatedVehicles.add((id: id, body: body));
        if ((body['model'] as String? ?? '').isEmpty) {
          return _json({'message': 'The model field is required.', 'errors': {'model': ['The model field is required.']}}, 422);
        }
        vehicle
          ..['model'] = body['model']
          ..['condition'] = body['condition']
          ..['seats'] = body['seats']
          ..['pax'] = body['pax']
          ..['description'] = body['description'];
        return _json({'data': vehicle});
      }

      if (request.method == 'DELETE') {
        vehicles.remove(vehicle);
        deletedVehicles.add(id);
        return _json({'message': 'Vehicle "${vehicle['model']}" was deleted.'});
      }

      final year = request.url.queryParameters['year'];
      final month = request.url.queryParameters['month'];
      final key = year == null ? null : (month == null ? year : '$year-$month');
      if (key != null && statsByPeriod[key] != null) {
        return _json({'data': {...vehicle, 'stats': statsByPeriod[key]}});
      }
      return _json({'data': vehicle});
    }

    if (path == '/admin/drivers' && request.method == 'GET') {
      final search = (request.url.queryParameters['search'] ?? '').toLowerCase();
      final page = int.parse(request.url.queryParameters['page'] ?? '1');
      final matching = drivers
          .where((d) => search.isEmpty || '${d['name']} ${d['email']} ${d['contact_number']}'.toLowerCase().contains(search))
          .toList()
        ..sort((a, b) => (a['name'] as String).compareTo(b['name'] as String));
      final start = (page - 1) * pageSize;
      return _json({
        'data': matching.skip(start).take(pageSize).toList(),
        'meta': {'current_page': page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
      });
    }

    if (path == '/admin/drivers' && request.method == 'POST') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      if ((body['name'] as String? ?? '').isEmpty) {
        return _json({'message': 'The name field is required.', 'errors': {'name': ['The name field is required.']}}, 422);
      }
      if (((body['password'] ?? '') as String).length < 8) {
        return _json({'message': 'The password field must be at least 8 characters.', 'errors': {'password': ['The password field must be at least 8 characters.']}}, 422);
      }
      createdDrivers.add(body);
      final driver = driverJson(
        id: 200 + createdDrivers.length,
        name: body['name'] as String,
        license: body['license'] as String? ?? '',
        contactNumber: body['contact_number'] as String? ?? '',
        additionalPhoneNumber: body['additional_phone_number'] as String?,
        email: body['email'] as String? ?? '',
      );
      drivers.add(driver);
      return _json({'data': driver}, 201);
    }

    final driverSummaryMatch = RegExp(r'^/admin/drivers/(\d+)/summary$').firstMatch(path);
    if (driverSummaryMatch != null && request.method == 'GET') {
      return _json(driverSummary ?? defaultDriverSummaryJson());
    }

    final driverExpensesMatch = RegExp(r'^/admin/drivers/(\d+)/expenses$').firstMatch(path);
    if (driverExpensesMatch != null && request.method == 'GET') {
      final driverId = int.parse(driverExpensesMatch.group(1)!);
      final p = _period(request);
      final matching = (driverExpenses[driverId] ?? [])
          .where((e) => _inMonth(e, 'created_at', p.year, p.month))
          .toList()
        ..sort((a, b) => (b['created_at'] as String).compareTo(a['created_at'] as String));
      final start = (p.page - 1) * pageSize;
      final total = matching.fold<double>(0, (sum, e) => sum + (e['amount'] as num));
      return _json({
        'data': matching.skip(start).take(pageSize).toList(),
        'meta': {'current_page': p.page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
        'summary': {'count': matching.length, 'total': total},
      });
    }

    if (driverExpensesMatch != null && request.method == 'POST') {
      final driverId = int.parse(driverExpensesMatch.group(1)!);
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      final category = body['category'] as String?;
      final amount = num.tryParse('${body['amount']}');

      if (category == null || !_driverExpenseCategoryLabels.containsKey(category)) {
        return _json({'message': 'The category field is invalid.', 'errors': {'category': ['The category field is invalid.']}}, 422);
      }
      if (amount == null || amount <= 0) {
        return _json({'message': 'The amount must be greater than 0.', 'errors': {'amount': ['The amount must be greater than 0.']}}, 422);
      }

      createdDriverExpenses.add((driverId: driverId, body: body));
      final expense = driverExpenseJson(
        id: 9000 + createdDriverExpenses.length,
        category: category,
        amount: amount,
        createdAt: DateTime.now().toIso8601String(),
      );
      driverExpenses.putIfAbsent(driverId, () => []).insert(0, expense);
      return _json({'data': expense}, 201);
    }

    final driverDepositMatch = RegExp(r'^/admin/drivers/(\d+)/deposit$').firstMatch(path);
    if (driverDepositMatch != null && request.method == 'GET') {
      return _json(driverDeposit ?? defaultDriverDepositJson());
    }

    final driverExpenseOne = RegExp(r'^/admin/expenses/(\d+)$').firstMatch(path);
    if (driverExpenseOne != null && (request.method == 'PUT' || request.method == 'DELETE')) {
      final id = int.parse(driverExpenseOne.group(1)!);
      Map<String, dynamic>? found;
      List<Map<String, dynamic>>? ownerList;
      for (final list in driverExpenses.values) {
        final match = list.where((e) => e['id'] == id).firstOrNull;
        if (match != null) {
          found = match;
          ownerList = list;
          break;
        }
      }
      if (found == null || ownerList == null) return _json({'message': 'Not found.'}, 404);

      if (request.method == 'DELETE') {
        ownerList.remove(found);
        deletedDriverExpenses.add(id);
        return _json({'message': 'Expense deleted.'});
      }

      final body = jsonDecode(request.body) as Map<String, dynamic>;
      savedDriverExpenses.add((id: id, body: body));
      final category = body['category'] as String? ?? found['category'];
      found
        ..['category'] = category
        ..['category_label'] = _driverExpenseCategoryLabels[category] ?? category
        ..['amount'] = num.tryParse('${body['amount']}') ?? found['amount'];
      return _json({'data': found});
    }

    final driverOne = RegExp(r'^/admin/drivers/(\d+)$').firstMatch(path);
    if (driverOne != null) {
      final id = int.parse(driverOne.group(1)!);
      final driver = drivers.where((d) => d['id'] == id).firstOrNull;
      if (driver == null) return _json({'message': 'Not found.'}, 404);

      if (request.method == 'PUT') {
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        updatedDrivers.add((id: id, body: body));
        driver
          ..['name'] = body['name']
          ..['license'] = body['license']
          ..['contact_number'] = body['contact_number']
          ..['additional_phone_number'] = body['additional_phone_number']
          ..['email'] = body['email'];
        return _json({'data': driver});
      }

      if (request.method == 'DELETE') {
        drivers.remove(driver);
        deletedDrivers.add(id);
        return _json({'message': 'Driver "${driver['name']}" was deleted.'});
      }

      return _json({'data': driver});
    }

    if (path == '/admin/customers' && request.method == 'GET') {
      final search = (request.url.queryParameters['search'] ?? '').toLowerCase();
      final page = int.parse(request.url.queryParameters['page'] ?? '1');
      final matching = customers
          .where((c) => search.isEmpty || '${c['name']} ${c['phone']} ${c['email'] ?? ''}'.toLowerCase().contains(search))
          .toList()
        ..sort((a, b) => (a['name'] as String).compareTo(b['name'] as String));
      final start = (page - 1) * pageSize;
      return _json({
        'data': matching.skip(start).take(pageSize).toList(),
        'meta': {'current_page': page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
      });
    }

    if (path == '/admin/customers' && request.method == 'POST') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      if ((body['name'] as String? ?? '').isEmpty) {
        return _json({'message': 'The name field is required.', 'errors': {'name': ['The name field is required.']}}, 422);
      }
      if ((body['phone'] as String? ?? '').isEmpty) {
        return _json({'message': 'The phone field is required.', 'errors': {'phone': ['The phone field is required.']}}, 422);
      }
      createdCustomers.add(body);
      final customer = customerJson(
        id: 300 + createdCustomers.length,
        name: body['name'] as String,
        phone: body['phone'] as String,
        email: body['email'] as String?,
        nicPassport: body['nic_passport'] as String?,
        address: body['address'] as String?,
        notes: body['notes'] as String?,
      );
      customers.add(customer);
      return _json({'data': customer}, 201);
    }

    final customerOne = RegExp(r'^/admin/customers/(\d+)$').firstMatch(path);
    if (customerOne != null) {
      final id = int.parse(customerOne.group(1)!);
      final customer = customers.where((c) => c['id'] == id).firstOrNull;
      if (customer == null) return _json({'message': 'Not found.'}, 404);

      if (request.method == 'PUT') {
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        updatedCustomers.add((id: id, body: body));
        customer
          ..['name'] = body['name']
          ..['phone'] = body['phone']
          ..['email'] = body['email']
          ..['nic_passport'] = body['nic_passport']
          ..['address'] = body['address']
          ..['notes'] = body['notes'];
        return _json({'data': customer});
      }

      if (request.method == 'DELETE') {
        customers.remove(customer);
        deletedCustomers.add(id);
        return _json({'message': 'Customer "${customer['name']}" was deleted.'});
      }

      return _json({'data': customer});
    }

    if (path == '/admin/hires/reference-data') {
      return _json({
        'drivers': referenceDrivers,
        'vehicles': [
          for (final v in vehicles) {'id': v['id'], 'model': v['model']},
        ],
        'customers': referenceCustomers,
        'packages': [
          {'id': 1, 'name': 'ZZZ Test Package'},
        ],
      });
    }

    if (path == '/admin/hires' && request.method == 'GET') {
      final search = (request.url.queryParameters['search'] ?? '').toLowerCase();
      final upcoming = request.url.queryParameters['upcoming'] == '1';
      final driverId = request.url.queryParameters['driver_id'];
      final vehicleId = request.url.queryParameters['vehicle_id'];
      final customerId = request.url.queryParameters['customer_id'];
      final paymentType = request.url.queryParameters['payment_type'];
      final paymentStatus = request.url.queryParameters['payment_status'];
      final dateFrom = request.url.queryParameters['date_from'];
      final dateTo = request.url.queryParameters['date_to'];
      final tab = request.url.queryParameters['tab'] ?? 'all';
      final page = int.parse(request.url.queryParameters['page'] ?? '1');

      // Every filter except the tab itself, mirroring Api\Admin\HireController::index()'s
      // own $preTab — so every tab's count reflects the same search/driver/
      // vehicle/customer/payment/date filters, just split by status.
      final preTab = allHires
          .where((h) => search.isEmpty || '${h['customer']?['name']} ${h['description']}'.toLowerCase().contains(search))
          .where((h) => !upcoming || h['is_upcoming'] == true)
          .where((h) => driverId == null || '${(h['driver'] as Map<String, dynamic>?)?['id']}' == driverId)
          .where((h) => vehicleId == null || '${(h['vehicle'] as Map<String, dynamic>?)?['id']}' == vehicleId)
          .where((h) => customerId == null || '${(h['customer'] as Map<String, dynamic>?)?['id']}' == customerId)
          .where((h) => paymentType == null || h['payment_type'] == paymentType)
          .where((h) => paymentStatus == null || h['payment_status'] == paymentStatus)
          .where((h) => dateFrom == null || ((h['start_time'] as String?)?.compareTo(dateFrom) ?? -1) >= 0)
          .where((h) => dateTo == null || ((h['start_time'] as String?)?.compareTo('$dateTo 23:59:59') ?? 1) <= 0)
          .toList();

      final now = DateTime.now();
      final startOfTomorrow = DateTime(now.year, now.month, now.day + 1);

      bool isOpenStatus(Map<String, dynamic> h) {
        final status = h['status'] as String? ?? 'pending';
        return status != 'completed' && status != 'cancelled';
      }

      bool matchesTab(Map<String, dynamic> h, String tabValue) {
        final status = h['status'] as String? ?? 'pending';
        final startTimeStr = h['start_time'] as String?;
        final startTime = startTimeStr == null ? null : DateTime.tryParse(startTimeStr);
        return switch (tabValue) {
          'today' => isOpenStatus(h) && (startTime == null || startTime.isBefore(startOfTomorrow)),
          'scheduled' => isOpenStatus(h) && startTime != null && !startTime.isBefore(startOfTomorrow),
          'completed' => status == 'completed',
          'cancelled' => status == 'cancelled',
          _ => true,
        };
      }

      const tabs = ['all', 'today', 'scheduled', 'completed', 'cancelled'];
      final tabCounts = {for (final t in tabs) t: preTab.where((h) => matchesTab(h, t)).length};

      final matching = preTab.where((h) => matchesTab(h, tab)).toList();

      final start = (page - 1) * pageSize;
      final fullValueTotal = matching.fold<num>(0, (sum, h) => sum + (h['hire_full_value'] as num));
      final ourValueTotal = matching.fold<num>(0, (sum, h) => sum + (h['our_hire_value'] as num));
      return _json({
        'data': matching.skip(start).take(pageSize).toList(),
        'meta': {'current_page': page, 'last_page': (matching.length / pageSize).ceil().clamp(1, 999)},
        'summary': {
          'count': matching.length,
          'hire_full_value_total': fullValueTotal,
          'our_hire_value_total': ourValueTotal,
          'commission_total': fullValueTotal - ourValueTotal,
          'tab_counts': tabCounts,
        },
      });
    }

    if (path == '/admin/dashboard' && request.method == 'GET') {
      return _json(dashboard ?? defaultDashboardJson());
    }

    if (path == '/admin/hires' && request.method == 'POST') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      createdHires.add(body);
      final vehicleId = body['vehicle_id'] as int?;
      final startTime = body['start_time'] as String?;
      final hire = hireJson(
        id: 900 + createdHires.length,
        vehicleId: vehicleId,
        startTime: startTime,
        customer: 'ZZZ Test Customer',
        from: body['from_location_name'] as String?,
        to: body['to_location_name'] as String?,
        // A dated-later hire is scheduled; anything else is due today.
        tab: startTime == null ? 'today' : 'scheduled',
      );
      if (vehicleId != null) {
        hires.putIfAbsent(vehicleId, () => []).add(hire);
        final vehicle = vehicles.where((v) => v['id'] == vehicleId).firstOrNull;
        if (vehicle != null) {
          final counts = (vehicle['stats'] as Map<String, dynamic>)['counts'] as Map<String, dynamic>;
          counts['all'] = (counts['all'] as int) + 1;
          counts[hire['_tab']] = (counts[hire['_tab']] as int) + 1;
        }
      }
      return _json({'data': {...hire}..remove('_tab')..remove('_month')}, 201);
    }

    final hireWrite = RegExp(r'^/admin/hires/(\d+)$').firstMatch(path);
    if (hireWrite != null && request.method == 'PUT') {
      final id = int.parse(hireWrite.group(1)!);
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      updatedHires.add((id: id, body: body));
      for (final list in hires.values) {
        final found = list.where((h) => h['id'] == id).firstOrNull;
        if (found == null) continue;
        found
          ..['description'] = body['description']
          ..['hire_full_value'] = num.parse('${body['hire_full_value']}')
          ..['our_hire_value'] = num.parse('${body['our_hire_value']}')
          ..['from_location'] = body['from_location_name'] ?? found['from_location']
          ..['to_location'] = body['to_location_name'] ?? found['to_location']
          ..['start_time'] = body['start_time'];
        return _json({'data': {...found}..remove('_tab')..remove('_month')});
      }
      return _json({'message': 'Not found.'}, 404);
    }

    if (hireWrite != null && request.method == 'DELETE') {
      final id = int.parse(hireWrite.group(1)!);
      deletedHires.add(id);
      for (final entry in hires.entries) {
        final found = entry.value.where((h) => h['id'] == id).firstOrNull;
        if (found == null) continue;
        entry.value.remove(found);
        final vehicle = vehicles.where((v) => v['id'] == entry.key).firstOrNull;
        if (vehicle != null) {
          final counts = (vehicle['stats'] as Map<String, dynamic>)['counts'] as Map<String, dynamic>;
          counts['all'] = (counts['all'] as int) - 1;
          counts[found['_tab']] = (counts[found['_tab']] as int) - 1;
        }
        return _json({'message': 'Hire #$id was deleted.'});
      }
      return _json({'message': 'Not found.'}, 404);
    }

    Map<String, dynamic>? findHire(int id) =>
        hires.values.expand((list) => list).where((h) => h['id'] == id).firstOrNull;

    void recomputePaymentTotals(Map<String, dynamic> hire) {
      final payments = (hire['payments'] as List).cast<Map<String, dynamic>>();
      final full = hire['hire_full_value'] as num;
      final paid = payments.fold<num>(0, (sum, p) => sum + (p['amount'] as num));
      hire
        ..['paid_amount'] = paid
        ..['balance_remaining'] = full - paid
        ..['payment_status'] = paid <= 0 ? 'unpaid' : (paid >= full ? 'paid' : 'partial');
    }

    final hirePaymentsMatch = RegExp(r'^/admin/hires/(\d+)/payments$').firstMatch(path);
    if (hirePaymentsMatch != null && request.method == 'POST') {
      final hireId = int.parse(hirePaymentsMatch.group(1)!);
      final hire = findHire(hireId);
      if (hire == null) return _json({'message': 'Not found.'}, 404);

      final body = jsonDecode(request.body) as Map<String, dynamic>;
      claimedPayments.add((hireId: hireId, body: body));
      final amount = num.tryParse('${body['amount']}') ?? 0;
      if (amount <= 0 || amount > (hire['hire_full_value'] as num) - (hire['paid_amount'] as num) + 0.004) {
        return _json({
          'message': 'The amount field must be between 0.01 and the balance remaining.',
          'errors': {'amount': ['The amount field must be between 0.01 and the balance remaining.']},
        }, 422);
      }

      final payments = (hire['payments'] as List).cast<Map<String, dynamic>>();
      final newId = (payments.map((p) => p['id'] as int).fold<int>(0, (a, b) => a > b ? a : b)) + 1;
      payments.insert(0, hirePaymentJson(id: newId, amount: amount, notes: body['notes'] as String?));
      recomputePaymentTotals(hire);
      return _json({'data': {...hire}..remove('_tab')..remove('_month')});
    }

    final hirePaymentOne = RegExp(r'^/admin/hires/(\d+)/payments/(\d+)$').firstMatch(path);
    if (hirePaymentOne != null && request.method == 'DELETE') {
      final hireId = int.parse(hirePaymentOne.group(1)!);
      final paymentId = int.parse(hirePaymentOne.group(2)!);
      final hire = findHire(hireId);
      if (hire == null) return _json({'message': 'Not found.'}, 404);

      final payments = (hire['payments'] as List).cast<Map<String, dynamic>>();
      final found = payments.where((p) => p['id'] == paymentId).firstOrNull;
      if (found == null) return _json({'message': 'Not found.'}, 404);

      deletedPayments.add((hireId: hireId, paymentId: paymentId));
      payments.remove(found);
      recomputePaymentTotals(hire);
      return _json({'data': {...hire}..remove('_tab')..remove('_month')});
    }

    final hireOne = RegExp(r'^/admin/hires/(\d+)$').firstMatch(path);
    if (hireOne != null) {
      final id = int.parse(hireOne.group(1)!);
      for (final list in hires.values) {
        final found = list.where((h) => h['id'] == id).firstOrNull;
        if (found != null) return _json({'data': {...found}..remove('_tab')..remove('_month')});
      }
      // Not under any vehicle's own list — HiresScreen's (and the customer
      // page's) general list lives in allHires instead.
      final foundInAll = allHires.where((h) => h['id'] == id).firstOrNull;
      if (foundInAll != null) return _json({'data': {...foundInAll}..remove('_tab')..remove('_month')});
      return _json({'message': 'Not found.'}, 404);
    }

    return _json({'message': 'Unexpected request: ${request.method} $path'}, 500);
  }
}

Map<String, dynamic> zeroStats() => vehicleStatsJson();

Map<String, dynamic> vehicleStatsJson({
  int hireCount = 0,
  num full = 0,
  num our = 0,
  int monthCount = 0,
  num monthFull = 0,
  int all = 0,
  int today = 0,
  int scheduled = 0,
  int completed = 0,
  int cancelled = 0,
  int running = 0,
  num credit = 0,
  num? creditPaid,
  num? creditPending,
}) =>
    {
      'hire_count': hireCount,
      'hire_full_value_total': full,
      'our_hire_value_total': our,
      'commission_total': full - our,
      'credit_hire_value_total': credit,
      if (creditPaid != null) 'credit_hire_paid_total': creditPaid,
      if (creditPending != null) 'credit_hire_pending_total': creditPending,
      'month': {'hire_count': monthCount, 'hire_full_value_total': monthFull, 'commission_total': 0},
      'counts': {
        'all': all,
        'today': today,
        'scheduled': scheduled,
        'completed': completed,
        'cancelled': cancelled,
        'running': running,
      },
    };

Map<String, dynamic> vehicleJson({
  required int id,
  String model = 'ZZZ Test Van',
  String condition = 'Good',
  int seats = 4,
  int pax = 4,
  String? description,
  Map<String, dynamic>? stats,
}) =>
    {
      'id': id,
      'model': model,
      'condition': condition,
      'seats': seats,
      'pax': pax,
      'description': description,
      'stats': stats ?? zeroStats(),
    };

/// A vehicle maintenance record in the API's shape — mirrors
/// Api\Admin\VehicleMaintenanceRecordResource.
Map<String, dynamic> vehicleMaintenanceRecordJson({
  required int id,
  required int vehicleId,
  String vehicleModel = 'ZZZ Test Van',
  int driverId = 1,
  String? driverName = 'ZZZ Test Driver',
  String type = 'service',
  int? mileage = 1000,
  num cost = 500,
  String? description,
  String? billUrl = 'https://example.test/vehicle-maintenance/bill.jpg',
  String createdAt = '2026-09-10T09:00:00+00:00',
}) =>
    {
      'id': id,
      'vehicle_id': vehicleId,
      'vehicle_model': vehicleModel,
      'driver_id': driverId,
      'driver_name': driverName,
      'type': type,
      'type_label': vehicleMaintenanceTypes[type] ?? type,
      'mileage': mileage,
      'cost': cost,
      'description': description,
      'bill_url': billUrl,
      'created_at': createdAt,
    };

/// A driver in the API's shape — mirrors Api\Admin\DriverResource.
Map<String, dynamic> driverJson({
  required int id,
  String name = 'ZZZ Test Driver',
  String license = 'ZZZ-LIC-001',
  String contactNumber = '0770000001',
  String? additionalPhoneNumber,
  String email = 'zzz.driver@example.test',
}) =>
    {
      'id': id,
      'name': name,
      'license': license,
      'contact_number': contactNumber,
      'additional_phone_number': additionalPhoneNumber,
      'email': email,
    };

/// A customer in the API's shape — mirrors Api\Admin\CustomerResource.
Map<String, dynamic> customerJson({
  required int id,
  String name = 'ZZZ Test Customer',
  String phone = '0770000001',
  String? email,
  String? nicPassport,
  String? address,
  String? notes,
}) =>
    {
      'id': id,
      'name': name,
      'phone': phone,
      'email': email,
      'nic_passport': nicPassport,
      'address': address,
      'notes': notes,
    };

/// A hire in the API's shape. [tab] is the fake's own routing tag, and so is
/// the month tag it derives from [startTime].
Map<String, dynamic> hireJson({
  required int id,
  int? vehicleId,
  String tab = 'today',
  String customer = 'ZZZ Test Customer',
  int customerId = 1,
  String status = 'pending',
  String tourType = 'drop_pickup',
  String? startTime,
  String? endTime,
  String? from = 'ZZZ From',
  String? to = 'ZZZ To',
  List<String> stayLocations = const [],
  List<List<String>> dayLocations = const [],
  int? packageId,
  int? driverId,
  String? driver,
  String? description,
  String? cancelReason,
  num full = 1000,
  num? our,
  String paymentType = 'cash',
  num paidAmount = 0,
  List<Map<String, dynamic>>? payments,
}) =>
    {
      '_tab': tab,
      '_month': startTime?.substring(0, 7),
      'id': id,
      'tour_type': tourType,
      'tour_type_label': switch (tourType) {
        'day_tour' => 'Day Tour',
        'multi_day' => 'Multi Day Tour',
        'package' => 'Package',
        _ => 'Drop and Pickup',
      },
      'status': status,
      'status_label': switch (status) {
        'started' => 'Driver Hire Started',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        _ => 'Pending',
      },
      'is_upcoming': false,
      'start_time': startTime,
      'end_time': endTime,
      'from_location': from,
      'to_location': to,
      'stay_locations': stayLocations,
      'day_locations': dayLocations,
      'package_id': packageId,
      'package': packageId == null ? null : 'ZZZ Test Package',
      'hire_full_value': full,
      'our_hire_value': our ?? full * 0.8,
      'commission': full - (our ?? full * 0.8),
      'payment_type': paymentType,
      'payment_type_label': paymentType == 'credit' ? 'Credit' : 'Cash',
      'paid_amount': paidAmount,
      'balance_remaining': full - paidAmount,
      'payment_status': paidAmount <= 0 ? 'unpaid' : (paidAmount >= full ? 'paid' : 'partial'),
      'payments': payments ?? [],
      'customer': {'id': customerId, 'name': customer, 'phone': '0770000000'},
      'driver': driver == null ? null : {'id': driverId ?? 1, 'name': driver},
      'vehicle': vehicleId == null ? null : {'id': vehicleId, 'model': 'ZZZ Test Van'},
      'description': description,
      'is_tracking': false,
      'total_distance_km': 0,
      'cancelled_at': null,
      'cancel_reason': cancelReason,
      'created_at': null,
    };

/// A payment recorded against a credit hire, in the API's shape — mirrors
/// Http\Resources\HirePaymentResource.
Map<String, dynamic> hirePaymentJson({
  required int id,
  num amount = 500,
  String paidAt = '2026-09-10',
  String? notes,
}) =>
    {'id': id, 'amount': amount, 'paid_at': paidAt, 'notes': notes, 'created_at': '${paidAt}T00:00:00.000000Z'};


/// The nine categories My Expenses starts with, A to Z.
List<Map<String, dynamic>> defaultExpenseCategories() {
  const names = {
    'fuel': 'Fuel',
    'insurance': 'Insurance',
    'marketing': 'Marketing',
    'office': 'Office & Supplies',
    'others': 'Others',
    'personal': 'Personal',
    'rent': 'Rent',
    'taxes': 'Taxes & Licences',
    'utilities': 'Utilities',
  };
  var id = 0;
  return [for (final e in names.entries) {'id': ++id, 'key': e.key, 'name': e.value}];
}

/// GET /admin/dashboard's shape with every figure at zero — OverviewScreen
/// renders fine against this with no further setup; a test that cares about
/// specific numbers passes FakeServer(dashboard: dashboardJson(...)) instead.
Map<String, dynamic> defaultDashboardJson({
  int year = 2026,
  int month = 9,
  num creditHireValueTotal = 0,
  num creditHirePaidTotal = 0,
  num creditHirePendingTotal = 0,
  List<Map<String, dynamic>>? vehicleCards,
}) {
  const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  return {
    'year': year,
    'month': month,
    'period_label': '${monthNames[month - 1]} $year',
    'summary': {
      'hire_full_value_total': 0,
      'our_hire_value_total': 0,
      'commission_total': 0,
      'expenses_total': 0,
      'salary_total': 0,
      'profit_total': 0,
      'credit_hire_value_total': creditHireValueTotal,
      'credit_hire_paid_total': creditHirePaidTotal,
      'credit_hire_pending_total': creditHirePendingTotal,
    },
    'deltas': {
      'hire_full_value_total': null,
      'our_hire_value_total': null,
      'commission_total': null,
      'expenses_total': null,
      'salary_total': null,
      'profit_total': null,
      'credit_hire_value_total': null,
    },
    'vehicle_cards': vehicleCards ?? [],
  };
}

/// GET /admin/drivers/{id}/summary's shape with every figure at zero —
/// the driver Overview tab's "no hires this month" baseline. A test that
/// wants specific numbers passes FakeServer(driverSummary:
/// defaultDriverSummaryJson(...)) with the relevant named arguments instead.
Map<String, dynamic> defaultDriverSummaryJson({
  int year = 2026,
  int month = 9,
  int hireCount = 0,
  num hireFullValueTotal = 0,
  num ourHireValueTotal = 0,
  num commissionTotal = 0,
  num expensesTotal = 0,
  num salaryPayable = 0,
  num creditHireValueTotal = 0,
  num creditHirePaidTotal = 0,
  num creditHirePendingTotal = 0,
  String? payrollStatus,
}) {
  const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  return {
    'year': year,
    'month': month,
    'period_label': '${monthNames[month - 1]} $year',
    'summary': {
      'hire_count': hireCount,
      'hire_full_value_total': hireFullValueTotal,
      'our_hire_value_total': ourHireValueTotal,
      'commission_total': commissionTotal,
      'expenses_total': expensesTotal,
      'salary_payable': salaryPayable,
      'credit_hire_value_total': creditHireValueTotal,
      'credit_hire_paid_total': creditHirePaidTotal,
      'credit_hire_pending_total': creditHirePendingTotal,
    },
    'payroll_status': payrollStatus,
  };
}

/// GET /admin/drivers/{id}/deposit's shape with no deposit activity at all —
/// the Deposit tab's empty-state baseline. A test that wants specific
/// numbers passes FakeServer(driverDeposit: defaultDriverDepositJson(...))
/// with the relevant named arguments instead.
Map<String, dynamic> defaultDriverDepositJson({
  int year = 2026,
  int month = 9,
  num hireFullValueTotal = 0,
  num cashTotal = 0,
  num creditTotal = 0,
  num depositAmount = 0,
  num transferredTotal = 0,
  num balance = 0,
  num netSalaryPayable = 0,
  num finalNetPayable = 0,
  num unresolvedDeficit = 0,
  List<Map<String, dynamic>>? depositTransfers,
  List<Map<String, dynamic>>? arrearsLoans,
}) {
  const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  return {
    'year': year,
    'month': month,
    'period_label': '${monthNames[month - 1]} $year',
    'deposit': {
      'hire_full_value_total': hireFullValueTotal,
      'cash_total': cashTotal,
      'credit_total': creditTotal,
      'deposit_amount': depositAmount,
      'transferred_total': transferredTotal,
      'balance': balance,
      'net_salary_payable': netSalaryPayable,
      'final_net_payable': finalNetPayable,
      'unresolved_deficit': unresolvedDeficit,
    },
    'deposit_transfers': depositTransfers ?? [],
    'arrears_loans': arrearsLoans ?? [],
  };
}

/// One deposit transfer in GET /admin/drivers/{id}/deposit's shape.
Map<String, dynamic> driverDepositTransferJson({
  required int id,
  num amount = 500,
  String createdAt = '2026-09-10T09:00:00+00:00',
  String? slipUrl = 'https://example.test/deposit-slips/zzz.jpg',
}) =>
    {
      'id': id,
      'amount': amount,
      'created_at': createdAt,
      'slip_url': slipUrl,
    };

/// One arrears loan in GET /admin/drivers/{id}/deposit's shape.
Map<String, dynamic> driverArrearsLoanJson({
  required int id,
  num amount = 500,
  String deductionType = 'full',
  String deductionTypeLabel = 'Full amount next month',
  List<Map<String, dynamic>>? deductions,
}) =>
    {
      'id': id,
      'amount': amount,
      'deduction_type': deductionType,
      'deduction_type_label': deductionTypeLabel,
      'deductions': deductions ?? [],
    };

/// One Vehicle Cards entry in the API's shape.
Map<String, dynamic> dashboardVehicleCardJson({
  required int id,
  String model = 'ZZZ Test Van',
  String condition = 'Good',
  num full = 0,
  num our = 0,
  num expenses = 0,
  num salary = 0,
  num leasingInstallmentTotal = 0,
  num maintenanceCostTotal = 0,
  num? profit,
  num creditHireValueTotal = 0,
  num creditHirePaidTotal = 0,
  num creditHirePendingTotal = 0,
}) =>
    {
      'id': id,
      'model': model,
      'condition': condition,
      'hire_full_value_total': full,
      'our_hire_value_total': our,
      'commission_total': full - our,
      'expenses_total': expenses,
      'salary_total': salary,
      'leasing_installment_total': leasingInstallmentTotal,
      'maintenance_cost_total': maintenanceCostTotal,
      'profit_total': profit ?? (our - expenses - salary - leasingInstallmentTotal - maintenanceCostTotal),
      'credit_hire_value_total': creditHireValueTotal,
      'credit_hire_paid_total': creditHirePaidTotal,
      'credit_hire_pending_total': creditHirePendingTotal,
    };

/// An expense in the API's shape.
/// Mirrors HireExpense::CATEGORIES — enough of it for tests to pick from.
const _driverExpenseCategoryLabels = <String, String>{
  'fuel': 'Fuel',
  'repair': 'Vehicle Repair',
  'parking': 'Parking Tickets',
};

/// A driver-logged expense in the API's shape — mirrors DriverExpenseResource.
Map<String, dynamic> driverExpenseJson({
  required int id,
  int? hireId,
  String? hireTourTypeLabel,
  String category = 'fuel',
  num amount = 500,
  String? receiptUrl,
  required String createdAt,
}) =>
    {
      'id': id,
      'hire_id': hireId,
      'hire_tour_type_label': hireTourTypeLabel,
      'category': category,
      'category_label': _driverExpenseCategoryLabels[category] ?? category,
      'amount': amount,
      'receipt_url': receiptUrl,
      'created_at': createdAt,
    };

Map<String, dynamic> expenseJson({
  required int id,
  String title = 'ZZZ Test Rent',
  String category = 'rent',
  String categoryName = 'Rent',
  num amount = 1000,
  required String date,
  String? notes,
}) =>
    {
      'id': id,
      'title': title,
      'category': category,
      'category_name': categoryName,
      'amount': amount,
      'expense_date': date,
      'notes': notes,
    };

/// A day of the given month, as the API writes dates: "2026-09-05".
String dayOf(DateTime month, int day) =>
    '${month.year.toString().padLeft(4, '0')}-${month.month.toString().padLeft(2, '0')}-${day.toString().padLeft(2, '0')}';

/// A piece of other income in the API's shape.
Map<String, dynamic> incomeJson({
  required int id,
  String title = 'ZZZ Shop rent',
  num amount = 1000,
  required String date,
  String? notes,
}) =>
    {'id': id, 'title': title, 'amount': amount, 'income_date': date, 'notes': notes};

/// A revenue-from-another-company row in the API's shape — mirrors
/// Api\Admin\OtherCompanyRevenueResource.
Map<String, dynamic> revenueJson({
  required int id,
  String hire = 'ZZZ Colombo to Kandy',
  String bookingNumber = 'ZZZ-BK-001',
  String vehicle = 'ZZZ Toyota Aqua',
  num fullAmount = 10000,
  num creditedAmount = 7000,
  num balance = 3000,
  num vehicleAmount = 6000,
  required String date,
  String? slipUrl,
}) =>
    {
      'id': id,
      'hire': hire,
      'booking_number': bookingNumber,
      'vehicle': vehicle,
      'full_amount': fullAmount,
      'credited_amount': creditedAmount,
      'balance': balance,
      'vehicle_amount': vehicleAmount,
      'revenue_date': date,
      'slip_url': slipUrl,
    };
