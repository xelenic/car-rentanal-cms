import 'dart:io';

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';

import '../models/reference_data.dart';
import '../models/vehicle_maintenance_record.dart';
import '../services/api_client.dart';
import '../theme/app_theme.dart';

/// Logs a new repair/parts/service/revenue-license/insurance/leasing record
/// against a vehicle — [type] is fixed by which card on the vehicle page was
/// tapped. Mirrors RevenueFormScreen's own bank-slip picker, since the bill
/// photo here is required rather than optional. Pops with the saved
/// [VehicleMaintenanceRecord].
class VehicleMaintenanceFormScreen extends StatefulWidget {
  const VehicleMaintenanceFormScreen({super.key, required this.vehicleId, required this.type});

  final int vehicleId;
  final String type;

  @override
  State<VehicleMaintenanceFormScreen> createState() => _VehicleMaintenanceFormScreenState();
}

class _VehicleMaintenanceFormScreenState extends State<VehicleMaintenanceFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _mileageController = TextEditingController();
  final _costController = TextEditingController();
  final _descriptionController = TextEditingController();

  final _picker = ImagePicker();
  XFile? _bill;

  List<NamedOption> _drivers = [];
  int? _driverId;
  bool _loadingDrivers = true;

  bool _submitting = false;
  String? _error;

  bool get _needsMileage => vehicleMaintenanceTypesWithMileage.contains(widget.type);

  String get _typeLabel => vehicleMaintenanceTypes[widget.type] ?? widget.type;

  @override
  void initState() {
    super.initState();
    _loadDrivers();
  }

  Future<void> _loadDrivers() async {
    try {
      final reference = await ApiClient.instance.fetchReferenceData();
      if (!mounted) return;
      setState(() {
        _drivers = reference.drivers;
        _driverId = reference.drivers.isNotEmpty ? reference.drivers.first.id : null;
      });
    } catch (_) {
      // Best effort — the dropdown just stays empty; Save still validates it.
    } finally {
      if (mounted) setState(() => _loadingDrivers = false);
    }
  }

  @override
  void dispose() {
    _mileageController.dispose();
    _costController.dispose();
    _descriptionController.dispose();
    super.dispose();
  }

  Future<void> _pickBillPhoto() async {
    final source = await _chooseImageSource();
    if (source == null) return;

    try {
      final photo = await _picker.pickImage(source: source, maxWidth: 1600, imageQuality: 85);
      if (photo == null || !mounted) return;
      setState(() => _bill = photo);
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = source == ImageSource.camera ? 'Could not open the camera: $e' : 'Could not open the gallery: $e');
    }
  }

  Future<ImageSource?> _chooseImageSource() {
    return showModalBottomSheet<ImageSource>(
      context: context,
      backgroundColor: AppColors.surface,
      showDragHandle: true,
      builder: (sheetContext) {
        return SafeArea(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              ListTile(
                leading: Icon(Icons.camera_alt_outlined, color: AppColors.primary),
                title: const Text('Take Photo'),
                onTap: () => Navigator.of(sheetContext).pop(ImageSource.camera),
              ),
              ListTile(
                leading: Icon(Icons.photo_library_outlined, color: AppColors.primary),
                title: const Text('Choose from Gallery'),
                onTap: () => Navigator.of(sheetContext).pop(ImageSource.gallery),
              ),
              const SizedBox(height: 8),
            ],
          ),
        );
      },
    );
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_bill == null) {
      setState(() => _error = 'Add a photo of the bill or document.');
      return;
    }

    setState(() {
      _submitting = true;
      _error = null;
    });

    try {
      final billBytes = await _bill!.readAsBytes();
      final saved = await ApiClient.instance.createVehicleMaintenanceRecord(
        vehicleId: widget.vehicleId,
        driverId: _driverId!,
        type: widget.type,
        mileage: _needsMileage ? int.tryParse(_mileageController.text.trim()) : null,
        cost: _costController.text.trim(),
        description: _descriptionController.text.trim(),
        billBytes: billBytes,
        billFilename: _bill!.name,
      );
      if (!mounted) return;
      Navigator.of(context).pop(saved);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not reach the server. Try again.');
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  String? _costValidator(String? value) {
    final amount = double.tryParse((value ?? '').trim());
    if (amount == null || amount <= 0) return 'Enter an amount greater than 0.';
    return null;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('Add $_typeLabel')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
          children: [
            if (_error != null) ...[
              Container(
                key: const Key('maintenance-error'),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: AppColors.danger.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: AppColors.danger.withValues(alpha: 0.25)),
                ),
                child: Row(
                  children: [
                    Icon(Icons.error_outline_rounded, color: AppColors.danger, size: 18),
                    const SizedBox(width: 8),
                    Expanded(child: Text(_error!, style: TextStyle(color: AppColors.danger, fontSize: 13))),
                  ],
                ),
              ),
              const SizedBox(height: 16),
            ],
            _loadingDrivers
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 8),
                    child: LinearProgressIndicator(),
                  )
                : DropdownButtonFormField<int>(
                    key: const Key('maintenance-driver'),
                    initialValue: _driverId,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Driver', helperText: 'Who this cost comes off the deposit of.'),
                    items: [for (final driver in _drivers) DropdownMenuItem(value: driver.id, child: Text(driver.name))],
                    onChanged: _submitting ? null : (value) => setState(() => _driverId = value),
                    validator: (value) => value == null ? 'Choose which driver this is logged against.' : null,
                  ),
            if (_needsMileage) ...[
              const SizedBox(height: 14),
              TextFormField(
                key: const Key('maintenance-mileage'),
                controller: _mileageController,
                enabled: !_submitting,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                decoration: const InputDecoration(labelText: 'Mileage'),
                validator: (value) {
                  final mileage = int.tryParse((value ?? '').trim());
                  if (mileage == null || mileage < 0) return 'Enter the mileage.';
                  return null;
                },
              ),
            ],
            const SizedBox(height: 14),
            TextFormField(
              key: const Key('maintenance-cost'),
              controller: _costController,
              enabled: !_submitting,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))],
              decoration: const InputDecoration(labelText: 'Cost (Rs.)'),
              validator: _costValidator,
            ),
            const SizedBox(height: 14),
            TextFormField(
              key: const Key('maintenance-description'),
              controller: _descriptionController,
              enabled: !_submitting,
              textCapitalization: TextCapitalization.sentences,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Description (optional)', alignLabelWithHint: true),
            ),
            const SizedBox(height: 20),
            Text('BILL OR DOCUMENT PHOTO', style: Theme.of(context).textTheme.labelSmall?.copyWith(color: AppColors.textMuted, letterSpacing: 0.4)),
            const SizedBox(height: 8),
            _BillPicker(photo: _bill, onTap: _submitting ? null : _pickBillPhoto),
            const SizedBox(height: 24),
            ElevatedButton(
              key: const Key('save-maintenance-record'),
              onPressed: _submitting ? null : _submit,
              child: _submitting
                  ? const SizedBox(
                      height: 20,
                      width: 20,
                      child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white),
                    )
                  : Text('Add $_typeLabel'),
            ),
          ],
        ),
      ),
    );
  }
}

class _BillPicker extends StatelessWidget {
  const _BillPicker({required this.photo, required this.onTap});

  final XFile? photo;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      key: const Key('bill-picker'),
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Container(
        width: double.infinity,
        height: photo != null ? 160 : 96,
        decoration: BoxDecoration(
          color: AppColors.surfaceElevated,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: AppColors.border),
        ),
        clipBehavior: Clip.antiAlias,
        child: photo != null ? _photo() : _placeholder(),
      ),
    );
  }

  Widget _photo() {
    return Stack(
      fit: StackFit.expand,
      children: [
        kIsWeb ? Image.network(photo!.path, fit: BoxFit.cover) : Image.file(File(photo!.path), fit: BoxFit.cover),
        Positioned(
          right: 8,
          bottom: 8,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
            decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.6), borderRadius: BorderRadius.circular(20)),
            child: const Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.sync, color: Colors.white, size: 14),
                SizedBox(width: 4),
                Text('Change', style: TextStyle(color: Colors.white, fontSize: 11)),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _placeholder() {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.add_a_photo_outlined, color: AppColors.primary, size: 26),
          const SizedBox(height: 6),
          Text('Add Photo', style: TextStyle(color: AppColors.textSecondary, fontSize: 12)),
          const SizedBox(height: 2),
          Text('Camera or Gallery', style: TextStyle(color: AppColors.textMuted, fontSize: 10.5)),
        ],
      ),
    );
  }
}
