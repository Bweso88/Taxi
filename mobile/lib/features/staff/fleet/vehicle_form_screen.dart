import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';
import 'vehicle_detail_screen.dart';

/// Création / modification d'un véhicule (propriétaire).
class VehicleFormScreen extends ConsumerStatefulWidget {
  const VehicleFormScreen({super.key, this.vehicleId});

  final int? vehicleId;

  @override
  ConsumerState<VehicleFormScreen> createState() => _VehicleFormScreenState();
}

class _VehicleFormScreenState extends ConsumerState<VehicleFormScreen> with ApiFormState {
  final _plate = TextEditingController();
  final _brand = TextEditingController();
  final _model = TextEditingController();
  final _color = TextEditingController();
  final _year = TextEditingController();
  final _vin = TextEditingController();
  final _price = TextEditingController();
  final _mileage = TextEditingController();
  final _notes = TextEditingController();
  String _fuel = 'essence';
  DateTime? _acquiredOn;
  String? _photoPath;
  bool _loaded = false;

  bool get _editing => widget.vehicleId != null;

  @override
  void initState() {
    super.initState();
    if (_editing) _load();
  }

  Future<void> _load() async {
    final v = await ref.read(staffRepositoryProvider).vehicle(widget.vehicleId!);
    if (!mounted) return;
    setState(() {
      _plate.text = v.plateNumber;
      _brand.text = v.brand;
      _model.text = v.model;
      _color.text = v.color ?? '';
      _year.text = v.year?.toString() ?? '';
      _vin.text = v.vin ?? '';
      _price.text = v.purchasePrice?.toString() ?? '';
      _mileage.text = v.mileage.toString();
      _notes.text = v.notes ?? '';
      _fuel = v.fuelType;
      _acquiredOn = parseDate(v.acquiredOn);
      _loaded = true;
    });
  }

  Future<void> _save() async {
    final ok = await submit(() async {
      await ref
          .read(staffRepositoryProvider)
          .saveVehicle(
            {
              'plate_number': _plate.text.trim(),
              'brand': _brand.text.trim(),
              'model': _model.text.trim(),
              'color': _color.text.trim().isEmpty ? null : _color.text.trim(),
              'year': parseIntOrNull(_year.text),
              'vin': _vin.text.trim().isEmpty ? null : _vin.text.trim(),
              'purchase_price': parseIntOrNull(_price.text),
              'mileage': parseIntOrNull(_mileage.text),
              'fuel_type': _fuel,
              'acquired_on': _acquiredOn == null ? null : isoDate(_acquiredOn!),
              'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
            },
            id: widget.vehicleId,
            photoPath: _photoPath,
          );
    });
    if (ok && mounted) {
      ref.invalidate(vehiclesProvider);
      if (_editing) ref.invalidate(vehicleSheetProvider(widget.vehicleId!));
      showSuccess(context, _editing ? 'Véhicule mis à jour' : 'Véhicule ajouté');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_editing && !_loaded) return const Scaffold(body: Center(child: CircularProgressIndicator()));
    String? req(String? v) => (v == null || v.trim().isEmpty) ? 'Champ obligatoire' : null;

    return FormPage(
      title: _editing ? 'Modifier le véhicule' : 'Nouveau véhicule',
      formKey: formKey,
      children: [
        ?errorBanner(),
        TextFormField(
          controller: _plate,
          textCapitalization: TextCapitalization.characters,
          decoration: InputDecoration(labelText: 'Immatriculation *', errorText: fieldError('plate_number')),
          validator: req,
        ),
        Row(
          children: [
            Expanded(
              child: TextFormField(
                controller: _brand,
                decoration: InputDecoration(labelText: 'Marque *', errorText: fieldError('brand')),
                validator: req,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: TextFormField(
                controller: _model,
                decoration: InputDecoration(labelText: 'Modèle *', errorText: fieldError('model')),
                validator: req,
              ),
            ),
          ],
        ),
        DropdownButtonFormField<String>(
          isExpanded: true,
          initialValue: _fuel,
          decoration: const InputDecoration(labelText: 'Carburant *'),
          items: const [
            DropdownMenuItem(value: 'essence', child: Text('Essence')),
            DropdownMenuItem(value: 'gasoil', child: Text('Gasoil')),
            DropdownMenuItem(value: 'hybride', child: Text('Hybride')),
            DropdownMenuItem(value: 'electrique', child: Text('Électrique')),
          ],
          onChanged: (v) => setState(() => _fuel = v ?? 'essence'),
        ),
        Row(
          children: [
            Expanded(
              child: TextFormField(
                controller: _color,
                decoration: const InputDecoration(labelText: 'Couleur'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: NumberField(controller: _year, label: 'Année', errorText: fieldError('year')),
            ),
          ],
        ),
        TextFormField(
          controller: _vin,
          decoration: InputDecoration(labelText: 'Numéro de châssis', errorText: fieldError('vin')),
        ),
        NumberField(controller: _mileage, label: 'Kilométrage', suffix: 'km', errorText: fieldError('mileage')),
        DateField(label: "Date d'acquisition", value: _acquiredOn, onChanged: (d) => setState(() => _acquiredOn = d)),
        AmountField(
          controller: _price,
          label: "Prix d'achat",
          required: false,
          errorText: fieldError('purchase_price'),
        ),
        Row(
          children: [
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () async {
                  final file = await ImagePicker().pickImage(
                    source: ImageSource.gallery,
                    maxWidth: 1600,
                    imageQuality: 80,
                  );
                  if (file != null) setState(() => _photoPath = file.path);
                },
                icon: const Icon(Icons.photo_camera_outlined),
                label: Text(_photoPath == null ? 'Ajouter une photo' : 'Photo sélectionnée ✓'),
              ),
            ),
            if (_photoPath != null)
              IconButton(
                tooltip: 'Retirer la photo',
                onPressed: () => setState(() => _photoPath = null),
                icon: const Icon(Icons.close),
              ),
          ],
        ),
        if (fieldError('photo') != null) ErrorBanner(fieldError('photo')!),
        TextFormField(
          controller: _notes,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'Observations'),
        ),
        PrimaryButton(label: 'Enregistrer', loading: loading, onPressed: _save),
      ],
    );
  }
}
