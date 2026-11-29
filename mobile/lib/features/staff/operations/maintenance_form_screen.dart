import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../fleet/vehicle_detail_screen.dart';
import '../shell/staff_providers.dart';

/// Intervention technique ; son coût est enregistré comme une dépense liée (comptée une seule fois).
class MaintenanceFormScreen extends ConsumerStatefulWidget {
  const MaintenanceFormScreen({super.key, this.vehicleId});

  final int? vehicleId;

  @override
  ConsumerState<MaintenanceFormScreen> createState() => _MaintenanceFormScreenState();
}

class _MaintenanceFormScreenState extends ConsumerState<MaintenanceFormScreen> with ApiFormState {
  static const _types = {
    'oil_change': 'Vidange',
    'repair': 'Réparation',
    'part_replacement': 'Changement de pièce',
    'tires': 'Pneumatiques',
    'battery': 'Batterie',
    'technical_inspection': 'Visite technique',
    'other': 'Autre intervention',
  };

  final _description = TextEditingController();
  final _mileage = TextEditingController();
  final _garage = TextEditingController();
  final _cost = TextEditingController();
  final _nextKm = TextEditingController();
  late int? _vehicleId = widget.vehicleId;
  String _type = 'oil_change';
  DateTime _date = DateTime.now();
  DateTime? _nextDue;

  Future<void> _save() async {
    final ok = await submit(() async {
      await ref.read(staffRepositoryProvider).recordMaintenance(_vehicleId!, {
        'type': _type,
        'performed_on': isoDate(_date),
        'mileage': parseIntOrNull(_mileage.text),
        'description': _description.text.trim(),
        'garage': _garage.text.trim().isEmpty ? null : _garage.text.trim(),
        'cost': parseIntOrNull(_cost.text),
        'next_due_on': _nextDue == null ? null : isoDate(_nextDue!),
        'next_due_mileage': parseIntOrNull(_nextKm.text),
      });
    });
    if (ok && mounted) {
      refreshFinancialData(ref);
      ref.invalidate(vehicleSheetProvider(_vehicleId!));
      showSuccess(context, 'Intervention enregistrée');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final vehicles = ref.watch(vehiclesProvider).value ?? const <Vehicle>[];

    return FormPage(
      title: 'Maintenance',
      formKey: formKey,
      children: [
        ?errorBanner(),
        DropdownButtonFormField<int>(
          isExpanded: true,
          initialValue: _vehicleId,
          decoration: const InputDecoration(labelText: 'Véhicule *'),
          items: [
            for (final v in vehicles) DropdownMenuItem(value: v.id, child: Text('${v.plateNumber} · ${v.label}')),
          ],
          validator: (v) => v == null ? 'Choisissez un véhicule' : null,
          onChanged: (v) => setState(() => _vehicleId = v),
        ),
        DropdownButtonFormField<String>(
          isExpanded: true,
          initialValue: _type,
          decoration: const InputDecoration(labelText: "Type d'intervention *"),
          items: [for (final e in _types.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
          onChanged: (v) => setState(() => _type = v ?? 'oil_change'),
        ),
        DateField(
          label: 'Date *',
          value: _date,
          errorText: fieldError('performed_on'),
          onChanged: (d) => setState(() => _date = d),
        ),
        TextFormField(
          controller: _description,
          decoration: InputDecoration(labelText: 'Description *', errorText: fieldError('description')),
          validator: (v) => (v == null || v.trim().isEmpty) ? 'Champ obligatoire' : null,
        ),
        NumberField(controller: _mileage, label: 'Kilométrage', suffix: 'km'),
        TextFormField(
          controller: _garage,
          decoration: const InputDecoration(labelText: 'Garage / fournisseur'),
        ),
        AmountField(
          controller: _cost,
          label: 'Coût',
          required: false,
          errorText: fieldError('cost'),
          helper: 'Enregistré automatiquement comme dépense du véhicule',
        ),
        const Text('Prochaine échéance (alertes)', style: TextStyle(fontWeight: FontWeight.w600)),
        DateField(
          label: 'Date',
          value: _nextDue,
          firstDate: DateTime.now(),
          lastDate: DateTime(DateTime.now().year + 3),
          errorText: fieldError('next_due_on'),
          onChanged: (d) => setState(() => _nextDue = d),
        ),
        NumberField(controller: _nextKm, label: 'Kilométrage', suffix: 'km'),
        PrimaryButton(label: 'Enregistrer', loading: loading, onPressed: _save),
      ],
    );
  }
}
