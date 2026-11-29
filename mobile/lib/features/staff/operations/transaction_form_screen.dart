import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../fleet/driver_detail_screen.dart';
import '../shell/staff_providers.dart';

/// Avance, prêt, retenue exceptionnelle ou remboursement d'un chauffeur.
class TransactionFormScreen extends ConsumerStatefulWidget {
  const TransactionFormScreen({super.key, required this.type, this.driverId});

  final String type;
  final int? driverId;

  @override
  ConsumerState<TransactionFormScreen> createState() => _TransactionFormScreenState();
}

class _TransactionFormScreenState extends ConsumerState<TransactionFormScreen> with ApiFormState {
  static const _types = {
    'advance': 'Avance sur commission',
    'loan': 'Prêt au chauffeur',
    'exceptional_deduction': 'Retenue exceptionnelle',
    'repayment': 'Remboursement',
  };

  final _amount = TextEditingController();
  final _reason = TextEditingController();
  late String _type = widget.type;
  late int? _driverId = widget.driverId;
  DateTime _date = DateTime.now();
  DateTime? _dueOn;

  Future<void> _save() async {
    DriverTransaction? saved;
    final ok = await submit(() async {
      saved = await ref.read(staffRepositoryProvider).recordTransaction({
        'driver_id': _driverId,
        'type': _type,
        'amount': parseIntOrNull(_amount.text),
        'date': isoDate(_date),
        'reason': _reason.text.trim().isEmpty ? null : _reason.text.trim(),
        'due_on': _dueOn == null || _type == 'repayment' ? null : isoDate(_dueOn!),
      });
    });
    if (ok && mounted) {
      refreshFinancialData(ref);
      if (_driverId != null) ref.invalidate(driverSheetProvider(_driverId!));
      showSuccess(
        context,
        saved?.isPending == true ? 'Opération envoyée pour validation du propriétaire' : 'Opération enregistrée',
      );
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;
    final drivers = ref.watch(driversProvider).value ?? const <Driver>[];
    final driver = drivers.where((d) => d.id == _driverId).firstOrNull;
    final needsApproval = !isAdmin && _type != 'repayment';

    return FormPage(
      title: _types[_type] ?? 'Opération chauffeur',
      formKey: formKey,
      children: [
        ?errorBanner(),
        SegmentedButton<String>(
          showSelectedIcon: false,
          segments: const [
            ButtonSegment(value: 'advance', label: Text('Avance')),
            ButtonSegment(value: 'loan', label: Text('Prêt')),
            ButtonSegment(value: 'repayment', label: Text('Rembours.')),
          ],
          selected: {_type == 'exceptional_deduction' ? 'advance' : _type},
          onSelectionChanged: (s) => setState(() => _type = s.first),
        ),
        if (_type != 'repayment')
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: _type == 'exceptional_deduction',
            onChanged: (v) => setState(() => _type = v == true ? 'exceptional_deduction' : 'advance'),
            title: const Text('Retenue exceptionnelle (dommage, amende…)'),
            subtitle: const Text('Explicitement autorisée, déduite de la commission'),
          ),
        DropdownButtonFormField<int>(
          isExpanded: true,
          initialValue: _driverId,
          decoration: InputDecoration(labelText: 'Chauffeur *', errorText: fieldError('driver_id')),
          items: [for (final d in drivers) DropdownMenuItem(value: d.id, child: Text(d.fullName))],
          validator: (v) => v == null ? 'Choisissez un chauffeur' : null,
          onChanged: (v) => setState(() => _driverId = v),
        ),
        if (driver != null)
          Text(
            'Dette actuelle : ${fcfa(driver.stats['debt'] ?? 0)}',
            style: TextStyle(color: (driver.stats['debt'] ?? 0) > 0 ? TmColors.error : TmColors.textMuted),
          ),
        AmountField(controller: _amount, label: 'Montant *', errorText: fieldError('amount')),
        DateField(
          label: 'Date *',
          value: _date,
          errorText: fieldError('date'),
          onChanged: (d) => setState(() => _date = d),
        ),
        TextFormField(
          controller: _reason,
          decoration: InputDecoration(labelText: 'Motif', errorText: fieldError('reason')),
        ),
        if (_type == 'loan')
          DateField(
            label: 'Date prévue de remboursement',
            value: _dueOn,
            firstDate: DateTime.now().subtract(const Duration(days: 365)),
            lastDate: DateTime(DateTime.now().year + 3),
            onChanged: (d) => setState(() => _dueOn = d),
          ),
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(10)),
          child: Text(
            _type == 'repayment'
                ? 'Le remboursement diminue la dette du chauffeur. Il ne peut pas dépasser sa dette.'
                : 'Une avance ou un prêt n\'est pas une dépense : c\'est une créance, retenue sur la commission '
                      '${_type == 'loan' ? 'à partir de la date prévue' : 'à la fin du mois'}.'
                      '${needsApproval ? '\n\nCette opération sera soumise à la validation du propriétaire.' : ''}',
            style: const TextStyle(color: TmColors.primaryDark, fontSize: 13),
          ),
        ),
        PrimaryButton(
          label: needsApproval ? 'Envoyer pour validation' : 'Enregistrer',
          loading: loading,
          onPressed: _save,
        ),
      ],
    );
  }
}
