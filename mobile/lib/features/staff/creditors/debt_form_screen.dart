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
import 'creditors_tab.dart';

/// Nouvelle dette de l'entreprise avec un plan de remboursement en mensualités égales.
class DebtFormScreen extends ConsumerStatefulWidget {
  const DebtFormScreen({super.key});

  @override
  ConsumerState<DebtFormScreen> createState() => _DebtFormScreenState();
}

class _DebtFormScreenState extends ConsumerState<DebtFormScreen> with ApiFormState {
  final _creditor = TextEditingController();
  final _phone = TextEditingController();
  final _purpose = TextEditingController();
  final _principal = TextEditingController();
  final _total = TextEditingController();
  final _count = TextEditingController(text: '12');
  final _notes = TextEditingController();
  int? _vehicleId;
  DateTime _startedOn = DateTime.now();
  late DateTime _firstDue = DateTime(_startedOn.year, _startedOn.month + 1, _startedOn.day.clamp(1, 28));

  Future<void> _save() async {
    final ok = await submit(() async {
      final debt = await ref.read(staffRepositoryProvider).recordBusinessDebt({
        'creditor': _creditor.text.trim(),
        'creditor_phone': _phone.text.trim().isEmpty ? null : _phone.text.trim(),
        'purpose': _purpose.text.trim(),
        'vehicle_id': _vehicleId,
        'principal': parseIntOrNull(_principal.text),
        'total_to_repay': parseIntOrNull(_total.text),
        'started_on': isoDate(_startedOn),
        'installments_count': parseIntOrNull(_count.text),
        'first_due_on': isoDate(_firstDue),
        'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
      });
      if (mounted) context.replace('/staff/business-debts/${debt['id']}');
    });
    if (ok && mounted) {
      ref.invalidate(businessDebtsProvider);
      refreshFinancialData(ref);
      showSuccess(context, 'Dette enregistrée');
    }
  }

  @override
  Widget build(BuildContext context) {
    final vehicles = ref.watch(vehiclesProvider).value ?? const <Vehicle>[];
    final total = parseIntOrNull(_total.text) ?? parseIntOrNull(_principal.text) ?? 0;
    final count = parseIntOrNull(_count.text) ?? 0;

    return FormPage(
      title: 'Nouvelle dette',
      formKey: formKey,
      children: [
        ?errorBanner(),
        TextFormField(
          controller: _creditor,
          decoration: InputDecoration(
            labelText: 'Créancier *',
            hintText: 'Banque, garage, particulier…',
            errorText: fieldError('creditor'),
          ),
          validator: (v) => (v == null || v.trim().isEmpty) ? 'Champ obligatoire' : null,
        ),
        TextFormField(
          controller: _phone,
          keyboardType: TextInputType.phone,
          decoration: const InputDecoration(labelText: 'Téléphone du créancier'),
        ),
        TextFormField(
          controller: _purpose,
          decoration: InputDecoration(
            labelText: 'Objet *',
            hintText: 'Achat du taxi, réparation…',
            errorText: fieldError('purpose'),
          ),
          validator: (v) => (v == null || v.trim().isEmpty) ? 'Champ obligatoire' : null,
        ),
        DropdownButtonFormField<int?>(
          isExpanded: true,
          initialValue: _vehicleId,
          decoration: const InputDecoration(labelText: 'Véhicule concerné'),
          items: [
            const DropdownMenuItem(value: null, child: Text('Aucun (dette générale)')),
            for (final v in vehicles) DropdownMenuItem(value: v.id, child: Text('${v.plateNumber} · ${v.label}')),
          ],
          onChanged: (v) => setState(() => _vehicleId = v),
        ),
        AmountField(
          controller: _principal,
          label: 'Montant emprunté *',
          errorText: fieldError('principal'),
          onChanged: (_) => setState(() {}),
        ),
        AmountField(
          controller: _total,
          label: 'Total à rembourser (intérêts compris)',
          required: false,
          errorText: fieldError('total_to_repay'),
          helper: 'Vide = montant emprunté (sans intérêts)',
          onChanged: (_) => setState(() {}),
        ),
        DateField(label: 'Date de l\'emprunt *', value: _startedOn, onChanged: (d) => setState(() => _startedOn = d)),
        NumberField(controller: _count, label: 'Nombre de mensualités *', errorText: fieldError('installments_count')),
        DateField(
          label: 'Première échéance *',
          value: _firstDue,
          firstDate: DateTime(2015),
          lastDate: DateTime(DateTime.now().year + 5),
          errorText: fieldError('first_due_on'),
          onChanged: (d) => setState(() => _firstDue = d),
        ),
        if (total > 0 && count > 0)
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(10)),
            child: Text(
              '$count mensualités d\'environ ${fcfa((total / count).floor())}, à partir du ${fullDate(isoDate(_firstDue))}. '
              'Rappel une semaine avant chaque échéance.',
              style: const TextStyle(color: TmColors.primaryDark, fontSize: 13),
            ),
          ),
        TextFormField(
          controller: _notes,
          maxLines: 2,
          decoration: const InputDecoration(labelText: 'Notes'),
        ),
        PrimaryButton(label: 'Enregistrer', loading: loading, onPressed: _save),
      ],
    );
  }
}
