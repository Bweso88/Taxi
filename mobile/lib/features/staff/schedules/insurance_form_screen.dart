import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';
import 'schedule_providers.dart';

/// Souscription ou renouvellement d'une assurance ; la prime est enregistrée comme dépense.
class InsuranceFormScreen extends ConsumerStatefulWidget {
  const InsuranceFormScreen({super.key, required this.vehicleId});

  final int vehicleId;

  @override
  ConsumerState<InsuranceFormScreen> createState() => _InsuranceFormScreenState();
}

class _InsuranceFormScreenState extends ConsumerState<InsuranceFormScreen> with ApiFormState {
  final _insurer = TextEditingController();
  final _policy = TextEditingController();
  final _amount = TextEditingController();
  final _notes = TextEditingController();
  DateTime _start = DateTime.now();
  late DateTime _end = DateTime(_start.year + 1, _start.month, _start.day).subtract(const Duration(days: 1));

  Future<void> _save() async {
    final ok = await submit(() async {
      await ref.read(staffRepositoryProvider).recordInsurance(widget.vehicleId, {
        'insurer': _insurer.text.trim(),
        'policy_number': _policy.text.trim().isEmpty ? null : _policy.text.trim(),
        'starts_on': isoDate(_start),
        'ends_on': isoDate(_end),
        'amount': parseIntOrNull(_amount.text),
        'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
      });
    });
    if (ok && mounted) {
      ref.invalidate(insurancesProvider);
      ref.invalidate(unreadNotificationsProvider);
      refreshFinancialData(ref);
      showSuccess(context, 'Assurance enregistrée');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final vehicle = (ref.watch(vehiclesProvider).value ?? const []).where((v) => v.id == widget.vehicleId).firstOrNull;
    return FormPage(
      title: 'Assurance${vehicle != null ? ' · ${vehicle.plateNumber}' : ''}',
      formKey: formKey,
      children: [
        ?errorBanner(),
        TextFormField(
          controller: _insurer,
          decoration: InputDecoration(labelText: 'Assureur *', errorText: fieldError('insurer')),
          validator: (v) => (v == null || v.trim().isEmpty) ? 'Champ obligatoire' : null,
        ),
        TextFormField(
          controller: _policy,
          decoration: const InputDecoration(labelText: 'N° de police'),
        ),
        DateField(
          label: 'Début *',
          value: _start,
          lastDate: DateTime(DateTime.now().year + 2),
          errorText: fieldError('starts_on'),
          onChanged: (d) => setState(() {
            _start = d;
            _end = DateTime(d.year + 1, d.month, d.day).subtract(const Duration(days: 1));
          }),
        ),
        DateField(
          label: 'Fin *',
          value: _end,
          firstDate: _start,
          lastDate: DateTime(DateTime.now().year + 5),
          errorText: fieldError('ends_on'),
          onChanged: (d) => setState(() => _end = d),
        ),
        AmountField(
          controller: _amount,
          label: 'Prime payée',
          required: false,
          errorText: fieldError('amount'),
          helper: 'Enregistrée comme dépense « Assurance » du véhicule',
        ),
        TextFormField(
          controller: _notes,
          maxLines: 2,
          decoration: const InputDecoration(labelText: 'Notes'),
        ),
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(10)),
          child: Text(
            'Rappels le ${fullDate(isoDate(_end.subtract(const Duration(days: 14))))} (2 semaines avant) '
            'et le ${fullDate(isoDate(_end.subtract(const Duration(days: 7))))} (1 semaine avant).',
            style: const TextStyle(color: TmColors.primaryDark, fontSize: 13),
          ),
        ),
        PrimaryButton(label: 'Enregistrer', loading: loading, onPressed: _save),
      ],
    );
  }
}
