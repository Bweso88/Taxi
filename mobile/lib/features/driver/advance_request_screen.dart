import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme/tm_colors.dart';
import '../../core/widgets/form_widgets.dart';
import '../../core/widgets/ui.dart';
import '../shared/driver_repository.dart';
import 'driver_providers.dart';

/// Demande d'avance ou de prêt envoyée au propriétaire.
class AdvanceRequestScreen extends ConsumerStatefulWidget {
  const AdvanceRequestScreen({super.key});

  @override
  ConsumerState<AdvanceRequestScreen> createState() => _AdvanceRequestScreenState();
}

class _AdvanceRequestScreenState extends ConsumerState<AdvanceRequestScreen> with ApiFormState {
  final _amount = TextEditingController();
  final _reason = TextEditingController();
  String _type = 'advance';

  Future<void> _send() async {
    final ok = await submit(() async {
      await ref.read(driverRepositoryProvider).requestAdvance({
        'type': _type,
        'amount': parseIntOrNull(_amount.text),
        'reason': _reason.text.trim(),
      });
    });
    if (ok && mounted) {
      ref
        ..invalidate(myFinancesProvider)
        ..invalidate(myDashboardProvider);
      showSuccess(context, 'Demande envoyée');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    return FormPage(
      title: 'Demander une avance',
      formKey: formKey,
      children: [
        ?errorBanner(),
        SegmentedButton<String>(
          showSelectedIcon: false,
          segments: const [
            ButtonSegment(value: 'advance', label: Text('Avance sur commission')),
            ButtonSegment(value: 'loan', label: Text('Prêt')),
          ],
          selected: {_type},
          onSelectionChanged: (s) => setState(() => _type = s.first),
        ),
        AmountField(controller: _amount, label: 'Montant demandé', errorText: fieldError('amount')),
        TextFormField(
          controller: _reason,
          decoration: InputDecoration(labelText: 'Motif *', errorText: fieldError('reason')),
          validator: (v) => (v == null || v.trim().isEmpty) ? 'Indiquez le motif' : null,
        ),
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(10)),
          child: const Text(
            'Le propriétaire valide ou refuse votre demande. Une fois versée, la somme est retenue sur votre commission '
            '(avance : en fin de mois ; prêt : selon l\'échéance convenue).',
            style: TextStyle(color: TmColors.primaryDark, fontSize: 13),
          ),
        ),
        PrimaryButton(label: 'Envoyer la demande', loading: loading, onPressed: _send),
      ],
    );
  }
}
