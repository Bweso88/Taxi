import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';

/// Saisie de la recette d'une journée par le gestionnaire (validée d'office).
class RevenueFormScreen extends ConsumerStatefulWidget {
  const RevenueFormScreen({super.key, this.vehicleId});

  final int? vehicleId;

  @override
  ConsumerState<RevenueFormScreen> createState() => _RevenueFormScreenState();
}

class _RevenueFormScreenState extends ConsumerState<RevenueFormScreen> with ApiFormState {
  final _amount = TextEditingController();
  final _remitted = TextEditingController();
  final _startKm = TextEditingController();
  final _endKm = TextEditingController();
  final _comment = TextEditingController();
  DateTime _date = DateTime.now();
  int? _vehicleId;
  int? _driverId;
  bool _remittedTouched = false;

  @override
  void initState() {
    super.initState();
    _vehicleId = widget.vehicleId;
  }

  Future<void> _save() async {
    final ok = await submit(() async {
      await ref.read(staffRepositoryProvider).recordRevenue({
        'date': isoDate(_date),
        'vehicle_id': _vehicleId,
        'driver_id': _driverId,
        'amount': parseIntOrNull(_amount.text),
        'remitted_amount': parseIntOrNull(_remitted.text) ?? 0,
        'start_mileage': parseIntOrNull(_startKm.text),
        'end_mileage': parseIntOrNull(_endKm.text),
        'comment': _comment.text.trim().isEmpty ? null : _comment.text.trim(),
      });
    });
    if (ok && mounted) {
      refreshFinancialData(ref);
      showSuccess(context, 'Recette enregistrée');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final vehicles = ref.watch(vehiclesProvider).value ?? const <Vehicle>[];
    final drivers = ref.watch(driversProvider).value ?? const <Driver>[];
    final vehicle = vehicles.where((v) => v.id == _vehicleId).firstOrNull;
    final driverId = _driverId ?? vehicle?.currentDriver?.id;
    final driver = drivers.where((d) => d.id == driverId).firstOrNull;
    final rate = driver?.commissionRate ?? 25;
    final amountValue = parseIntOrNull(_amount.text) ?? 0;
    final remittedValue = parseIntOrNull(_remitted.text) ?? 0;
    final driverShare = (amountValue * rate / 100).round();

    return FormPage(
      title: 'Recette du jour',
      formKey: formKey,
      children: [
        ?errorBanner(),
        DateField(
          label: 'Date *',
          value: _date,
          errorText: fieldError('date'),
          onChanged: (d) => setState(() => _date = d),
        ),
        DropdownButtonFormField<int>(
          isExpanded: true,
          initialValue: _vehicleId,
          decoration: InputDecoration(labelText: 'Véhicule *', errorText: fieldError('vehicle_id')),
          items: [
            for (final v in vehicles.where((v) => v.status != 'sold'))
              DropdownMenuItem(value: v.id, child: Text('${v.plateNumber} · ${v.label}')),
          ],
          validator: (v) => v == null ? 'Choisissez un véhicule' : null,
          onChanged: (v) => setState(() {
            _vehicleId = v;
            _driverId = null;
          }),
        ),
        DropdownButtonFormField<int>(
          isExpanded: true,
          key: ValueKey('driver-$_vehicleId'),
          initialValue: driverId,
          decoration: InputDecoration(
            labelText: 'Chauffeur',
            helperText: 'Par défaut : le chauffeur affecté au véhicule à cette date',
            errorText: fieldError('driver_id'),
          ),
          items: [
            for (final d in drivers.where((d) => d.status == 'active'))
              DropdownMenuItem(value: d.id, child: Text('${d.fullName} (${d.rateLabel})')),
          ],
          onChanged: (v) => setState(() => _driverId = v),
        ),
        AmountField(
          controller: _amount,
          label: 'Recette du jour *',
          errorText: fieldError('amount'),
          onChanged: (v) => setState(() {
            if (!_remittedTouched) _remitted.text = v;
          }),
        ),
        AmountField(
          controller: _remitted,
          label: 'Montant remis au propriétaire *',
          errorText: fieldError('remitted_amount'),
          onChanged: (_) => setState(() => _remittedTouched = true),
        ),
        Row(
          children: [
            Expanded(
              child: NumberField(controller: _startKm, label: 'Km départ', errorText: fieldError('start_mileage')),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: NumberField(controller: _endKm, label: 'Km arrivée', errorText: fieldError('end_mileage')),
            ),
          ],
        ),
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(10)),
          child: Column(
            children: [
              InfoRow('Part chauffeur (${rate.toStringAsFixed(rate % 1 == 0 ? 0 : 1)} %)', fcfa(driverShare)),
              InfoRow('Part propriétaire', fcfa(amountValue - driverShare)),
              InfoRow(
                'Reste à remettre',
                fcfa((amountValue - remittedValue).clamp(0, amountValue)),
                valueColor: amountValue > remittedValue ? TmColors.warning : TmColors.primary,
              ),
            ],
          ),
        ),
        TextFormField(
          controller: _comment,
          maxLines: 2,
          decoration: const InputDecoration(labelText: 'Commentaire'),
        ),
        PrimaryButton(label: 'Enregistrer la recette', icon: Icons.check, loading: loading, onPressed: _save),
      ],
    );
  }
}
