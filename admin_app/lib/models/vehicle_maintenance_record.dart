/// Every type a vehicle maintenance record can be — mirrors
/// App\Models\VehicleMaintenanceRecord::TYPES. Order matters: it's the order
/// their cards show in on the vehicle page.
const vehicleMaintenanceTypes = {
  'repair': 'Vehicle Repair',
  'parts': 'Vehicle Parts',
  'service': 'Vehicle Service',
  'revenue_license': 'Revenue License',
  'insurance': 'Insurance',
  'leasing': 'Leasing',
};

/// Mileage only matters for these two — the server rejects it as required
/// for them and drops it silently for any other type (see
/// Api\Admin\VehicleMaintenanceController::store()).
const vehicleMaintenanceTypesWithMileage = {'service', 'repair'};

double _number(dynamic value) {
  if (value == null) return 0;
  if (value is num) return value.toDouble();
  return double.tryParse(value.toString()) ?? 0;
}

/// One repair / parts / service / revenue-license / insurance / leasing
/// record logged against a vehicle — mirrors
/// App\Http\Resources\Admin\VehicleMaintenanceRecordResource.
class VehicleMaintenanceRecord {
  const VehicleMaintenanceRecord({
    required this.id,
    required this.vehicleId,
    this.vehicleModel,
    required this.driverId,
    this.driverName,
    required this.type,
    required this.typeLabel,
    this.mileage,
    required this.cost,
    this.description,
    this.billUrl,
    this.createdAt,
  });

  final int id;
  final int vehicleId;
  final String? vehicleModel;
  final int driverId;
  final String? driverName;
  final String type;
  final String typeLabel;
  final int? mileage;
  final double cost;
  final String? description;
  final String? billUrl;
  final DateTime? createdAt;

  factory VehicleMaintenanceRecord.fromJson(Map<String, dynamic> json) {
    return VehicleMaintenanceRecord(
      id: json['id'] as int,
      vehicleId: json['vehicle_id'] as int,
      vehicleModel: json['vehicle_model'] as String?,
      driverId: json['driver_id'] as int,
      driverName: json['driver_name'] as String?,
      type: json['type'] as String,
      typeLabel: json['type_label'] as String,
      mileage: json['mileage'] as int?,
      cost: _number(json['cost']),
      description: json['description'] as String?,
      billUrl: json['bill_url'] as String?,
      createdAt: json['created_at'] == null ? null : DateTime.tryParse(json['created_at'] as String),
    );
  }
}
