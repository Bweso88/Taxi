import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format/formatters.dart';
import '../../core/theme/tm_colors.dart';
import '../../core/widgets/form_widgets.dart';
import '../../core/widgets/ui.dart';
import '../auth/application/session_controller.dart';
import '../shared/driver_repository.dart';
import 'driver_providers.dart';

/// Formulaire de déclaration de la recette du jour (réutilisé dans « Mes recettes »).
class DeclareRevenueForm extends ConsumerStatefulWidget {
  const DeclareRevenueForm({super.key, this.onSaved});

  final VoidCallback? onSaved;

  @override
  ConsumerState<DeclareRevenueForm> createState() => _DeclareRevenueFormState();
}

class _DeclareRevenueFormState extends ConsumerState<DeclareRevenueForm> with ApiFormState {
  final _amount = TextEditingController();
  final _remitted = TextEditingController();
  final _startKm = TextEditingController();
  final _endKm = TextEditingController();
  final _comment = TextEditingController();
  DateTime _date = DateTime.now();
  bool _remittedTouched = false;

  Future<void> _save() async {
    final ok = await submit(() async {
      await ref.read(driverRepositoryProvider).declareRevenue({
        'date': isoDate(_date),
        'amount': parseIntOrNull(_amount.text),
        'remitted_amount': parseIntOrNull(_remitted.text) ?? 0,
        'start_mileage': parseIntOrNull(_startKm.text),
        'end_mileage': parseIntOrNull(_endKm.text),
        'comment': _comment.text.trim().isEmpty ? null : _comment.text.trim(),
      });
    });
    if (ok && mounted) {
      ref
        ..invalidate(myDashboardProvider)
        ..invalidate(myRevenuesProvider)
        ..invalidate(myFinancesProvider);
      for (final c in [_amount, _remitted, _startKm, _endKm, _comment]) {
        c.clear();
      }
      _remittedTouched = false;
      showSuccess(context, 'Recette déclarée, en attente de validation');
      widget.onSaved?.call();
    }
  }

  @override
  Widget build(BuildContext context) {
    final rate = ref.watch(sessionProvider).value?.driver?.commissionRate ?? 25;
    final value = parseIntOrNull(_amount.text) ?? 0;
    final remitted = parseIntOrNull(_remitted.text) ?? 0;
    final share = (value * rate / 100).round();
    final rateLabel = rate.toStringAsFixed(rate % 1 == 0 ? 0 : 1);

    return Form(
      key: formKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ?errorBanner(),
          DateField(
            label: 'Date',
            value: _date,
            firstDate: DateTime.now().subtract(const Duration(days: 7)),
            errorText: fieldError('date'),
            onChanged: (d) => setState(() => _date = d),
          ),
          const SizedBox(height: 12),
          AmountField(
            controller: _amount,
            label: 'Recette du jour',
            errorText: fieldError('amount'),
            onChanged: (v) => setState(() {
              if (!_remittedTouched) _remitted.text = v;
            }),
          ),
          const SizedBox(height: 12),
          AmountField(
            controller: _remitted,
            label: 'Montant remis',
            errorText: fieldError('remitted_amount'),
            onChanged: (_) => setState(() => _remittedTouched = true),
          ),
          const SizedBox(height: 12),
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
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(10)),
            child: Column(
              children: [
                InfoRow('Part chauffeur ($rateLabel %)', fcfa(share)),
                InfoRow(
                  'Part propriétaire (${(100 - rate).toStringAsFixed(rate % 1 == 0 ? 0 : 1)} %)',
                  fcfa(value - share),
                ),
                InfoRow(
                  'Reste à remettre',
                  fcfa((value - remitted).clamp(0, value)),
                  valueColor: value > remitted ? TmColors.warning : TmColors.primary,
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          TextFormField(
            controller: _comment,
            decoration: const InputDecoration(labelText: 'Commentaire (facultatif)'),
          ),
          const SizedBox(height: 16),
          PrimaryButton(label: 'Enregistrer la recette', icon: Icons.check, loading: loading, onPressed: _save),
        ],
      ),
    );
  }
}

class DeclareRevenueScreen extends StatelessWidget {
  const DeclareRevenueScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Déclarer ma recette')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [DeclareRevenueForm(onSaved: () => context.pop())],
      ),
    );
  }
}
