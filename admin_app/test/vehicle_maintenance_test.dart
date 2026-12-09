import 'package:admin_app/models/admin_user.dart';
import 'package:admin_app/models/vehicle.dart';
import 'package:admin_app/screens/vehicle_detail_screen.dart';
import 'package:admin_app/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';

import 'support/fake_image_picker.dart';
import 'support/fake_server.dart';

AdminUser _user({bool canCreateVehicles = false, bool canDeleteVehicles = false}) => AdminUser(
      id: 1,
      name: 'ZZZ Test Admin',
      email: 'zzz@example.test',
      canCreateHires: true,
      canUpdateHires: true,
      canDeleteHires: true,
      canViewVehicles: true,
      canCreateVehicles: canCreateVehicles,
      canDeleteVehicles: canDeleteVehicles,
    );

Future<void> _show(
  WidgetTester tester,
  FakeServer server, {
  bool canCreateVehicles = false,
  bool canDeleteVehicles = false,
}) async {
  tester.view.physicalSize = const Size(412, 2200);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);

  await server.install();
  await tester.pumpWidget(MaterialApp(
    theme: buildAdminAppTheme(),
    home: VehicleDetailScreen(
      vehicle: Vehicle.fromJson(server.vehicles.first),
      user: _user(canCreateVehicles: canCreateVehicles, canDeleteVehicles: canDeleteVehicles),
    ),
  ));
  await tester.pumpAndSettle();
}

Future<void> _openMaintenanceTab(WidgetTester tester, String type) async {
  await tester.ensureVisible(find.byKey(Key('tab-$type')));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(Key('tab-$type')));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('shows a card for each maintenance type, with its own count', (tester) async {
    await _show(
      tester,
      FakeServer(
        vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')],
        maintenanceRecords: {
          1: [
            vehicleMaintenanceRecordJson(id: 1, vehicleId: 1, type: 'repair'),
            vehicleMaintenanceRecordJson(id: 2, vehicleId: 1, type: 'repair'),
            vehicleMaintenanceRecordJson(id: 3, vehicleId: 1, type: 'insurance'),
          ],
        },
      ),
    );

    for (final entry in {
      'repair': 'Vehicle Repair',
      'parts': 'Vehicle Parts',
      'service': 'Vehicle Service',
      'revenue_license': 'Revenue License',
      'insurance': 'Insurance',
      'leasing': 'Leasing',
    }.entries) {
      expect(find.descendant(of: find.byKey(Key('tab-${entry.key}')), matching: find.text(entry.value)), findsOneWidget);
    }

    expect(find.descendant(of: find.byKey(const Key('tab-repair')), matching: find.text('2')), findsOneWidget);
    expect(find.descendant(of: find.byKey(const Key('tab-insurance')), matching: find.text('1')), findsOneWidget);
  });

  testWidgets('tapping a maintenance card opens a page listing just that type\'s records', (tester) async {
    await _show(
      tester,
      FakeServer(
        vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')],
        maintenanceRecords: {
          1: [
            vehicleMaintenanceRecordJson(id: 1, vehicleId: 1, type: 'service', driverName: 'ZZZ Nimal', cost: 5000, mileage: 42000),
            vehicleMaintenanceRecordJson(id: 2, vehicleId: 1, type: 'insurance', driverName: 'ZZZ Kamal', cost: 20000, mileage: null),
          ],
        },
      ),
    );

    await _openMaintenanceTab(tester, 'service');

    expect(find.text('Vehicle Service'), findsOneWidget); // app bar title
    expect(find.text('ZZZ Nimal'), findsOneWidget);
    expect(find.text('Rs. 5,000.00'), findsOneWidget);
    expect(find.text('42000 km'), findsOneWidget);
    expect(find.text('ZZZ Kamal'), findsNothing);
  });

  testWidgets('an empty type page says so', (tester) async {
    await _show(tester, FakeServer(vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')]));

    await _openMaintenanceTab(tester, 'leasing');

    expect(find.text('No Leasing records yet'), findsOneWidget);
  });

  testWidgets('a failed load shows the message and offers a retry', (tester) async {
    final server = FakeServer(vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')]);
    await _show(tester, server);
    server.failWith = 500;

    await _openMaintenanceTab(tester, 'repair');

    expect(find.text('Retry'), findsOneWidget);
  });

  group('adding a record', () {
    setUpAll(() {
      ImagePickerPlatform.instance = FakeImagePicker();
    });

    testWidgets('the Add button is hidden without canCreateVehicles', (tester) async {
      await _show(tester, FakeServer(vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')]));
      await _openMaintenanceTab(tester, 'insurance');

      expect(find.byKey(const Key('add-maintenance-record')), findsNothing);
    });

    testWidgets('requires a driver and a valid cost', (tester) async {
      await _show(
        tester,
        FakeServer(vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')], referenceDrivers: []),
        canCreateVehicles: true,
      );
      await _openMaintenanceTab(tester, 'insurance');

      await tester.tap(find.byKey(const Key('add-maintenance-record')));
      await tester.pumpAndSettle();

      expect(find.text('Add Insurance'), findsWidgets);

      await tester.tap(find.byKey(const Key('save-maintenance-record')));
      await tester.pumpAndSettle();

      expect(find.text('Enter an amount greater than 0.'), findsOneWidget);
      expect(find.text('Choose which driver this is logged against.'), findsOneWidget);
    });

    testWidgets('requires a bill photo even once the driver and cost are valid', (tester) async {
      await _show(tester, FakeServer(vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')]), canCreateVehicles: true);
      await _openMaintenanceTab(tester, 'insurance');

      await tester.tap(find.byKey(const Key('add-maintenance-record')));
      await tester.pumpAndSettle();

      await tester.enterText(find.byKey(const Key('maintenance-cost')), '1000');
      await tester.tap(find.byKey(const Key('save-maintenance-record')));
      await tester.pumpAndSettle();

      expect(find.text('Add a photo of the bill or document.'), findsOneWidget);
    });

    testWidgets('requires mileage for Vehicle Service and Vehicle Repair, but not for the others', (tester) async {
      await _show(tester, FakeServer(vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')]), canCreateVehicles: true);
      await _openMaintenanceTab(tester, 'service');
      await tester.tap(find.byKey(const Key('add-maintenance-record')));
      await tester.pumpAndSettle();

      expect(find.byKey(const Key('maintenance-mileage')), findsOneWidget);
      await tester.enterText(find.byKey(const Key('maintenance-cost')), '1000');
      await tester.tap(find.byKey(const Key('save-maintenance-record')));
      await tester.pumpAndSettle();

      expect(find.text('Enter the mileage.'), findsOneWidget);

      // Back out of the form, then the Service list, to the vehicle's menu.
      await tester.tap(find.byType(BackButton).first);
      await tester.pumpAndSettle();
      await tester.tap(find.byType(BackButton).first);
      await tester.pumpAndSettle();

      await _openMaintenanceTab(tester, 'insurance');
      await tester.tap(find.byKey(const Key('add-maintenance-record')));
      await tester.pumpAndSettle();

      expect(find.byKey(const Key('maintenance-mileage')), findsNothing);
    });

    testWidgets('adds a record and shows it in the list, updating the vehicle page\'s count', (tester) async {
      await _show(
        tester,
        FakeServer(
          vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')],
          referenceDrivers: [
            {'id': 5, 'name': 'ZZZ Nimal'},
          ],
        ),
        canCreateVehicles: true,
      );
      await _openMaintenanceTab(tester, 'insurance');
      await tester.tap(find.byKey(const Key('add-maintenance-record')));
      await tester.pumpAndSettle();

      await tester.tap(find.byKey(const Key('maintenance-driver')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('ZZZ Nimal').last);
      await tester.pumpAndSettle();

      await tester.enterText(find.byKey(const Key('maintenance-cost')), '15000');
      await tester.tap(find.byKey(const Key('bill-picker')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Choose from Gallery'));
      await tester.pumpAndSettle();

      await tester.ensureVisible(find.byKey(const Key('save-maintenance-record')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('save-maintenance-record')));
      await tester.pumpAndSettle();

      // The form pops itself on success, landing back on the Insurance list.
      expect(find.text('ZZZ Nimal'), findsOneWidget);
      expect(find.text('Rs. 15,000.00'), findsOneWidget);

      await tester.tap(find.byType(BackButton).first);
      await tester.pumpAndSettle();

      expect(find.descendant(of: find.byKey(const Key('tab-insurance')), matching: find.text('1')), findsOneWidget);
    });
  });

  group('deleting a record', () {
    testWidgets('the delete button is hidden without canDeleteVehicles', (tester) async {
      await _show(
        tester,
        FakeServer(
          vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')],
          maintenanceRecords: {1: [vehicleMaintenanceRecordJson(id: 1, vehicleId: 1, type: 'insurance')]},
        ),
      );
      await _openMaintenanceTab(tester, 'insurance');

      expect(find.byKey(const Key('delete-maintenance-1')), findsNothing);
    });

    testWidgets('asks first, then removes it and updates the count', (tester) async {
      await _show(
        tester,
        FakeServer(
          vehicles: [vehicleJson(id: 1, model: 'ZZZ Test Van')],
          maintenanceRecords: {1: [vehicleMaintenanceRecordJson(id: 1, vehicleId: 1, type: 'insurance')]},
        ),
        canDeleteVehicles: true,
      );
      await _openMaintenanceTab(tester, 'insurance');

      await tester.tap(find.byKey(const Key('delete-maintenance-1')));
      await tester.pumpAndSettle();

      expect(find.text('Delete this Insurance record?'), findsOneWidget);

      await tester.tap(find.text('Delete'));
      await tester.pumpAndSettle();

      expect(find.text('No Insurance records yet'), findsOneWidget);

      await tester.tap(find.byType(BackButton).first);
      await tester.pumpAndSettle();

      expect(find.descendant(of: find.byKey(const Key('tab-insurance')), matching: find.text('0')), findsOneWidget);
    });
  });
}
