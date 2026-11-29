import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/open_link.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';

/// Détail de la rémunération d'un chauffeur : calcul, validation, paiements, reçus.
Future<void> showPayrollSheet(
  BuildContext context,
  WidgetRef ref, {
  required PayrollLine line,
  required String period,
}) {
  final isAdmin = ref.read(sessionProvider).value?.isAdmin ?? false;
  return showModalBottomSheet<void>(
    context: context,
    useRootNavigator: true,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (sheet) => DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      maxChildSize: 0.95,
      builder: (_, controller) => ListView(
        controller: controller,
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        children: [
          Text(line.driver.label, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
          Text('Rémunération · ${periodLongLabel(period)}', style: const TextStyle(color: TmColors.textMuted)),
          const SizedBox(height: 12),
          InfoRow('Recettes du mois', fcfa(line.grossRevenue)),
          InfoRow('Commission brute', fcfa(line.commission)),
          if (line.unremitted > 0) InfoRow('Recettes non remises', fcfa(-line.unremitted), valueColor: TmColors.error),
          if (line.eligibleDebt > 0 || line.validated)
            InfoRow(
              'Avances & dettes exigibles',
              fcfa(-(line.validated ? line.deductions : line.eligibleDebt)),
              valueColor: TmColors.error,
            ),
          InfoRow('Retenues appliquées', fcfa(-line.deductions), valueColor: TmColors.error),
          const Divider(height: 16),
          InfoRow('Net à payer', fcfa(line.net), bold: true, valueColor: TmColors.primary),
          if (line.validated) ...[
            InfoRow('Déjà payé', fcfa(line.paid)),
            InfoRow('Reste à payer', fcfa(line.remaining), bold: true),
          ],
          InfoRow('Dette reportée au mois suivant', fcfa(line.carriedDebt)),
          if (line.pendingDeclarations > 0)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: AlertBanner(
                title: '${line.pendingDeclarations} recette(s) déclarée(s) à valider',
                detail: 'Validez ou annulez-les avant de valider la rémunération.',
              ),
            ),
          const SizedBox(height: 16),
          if (isAdmin && !line.validated)
            PrimaryButton(
              label: 'Valider la rémunération',
              icon: Icons.verified_outlined,
              onPressed: line.pendingDeclarations > 0
                  ? null
                  : () async {
                      final ok = await confirmAction(
                        sheet,
                        title: 'Valider la rémunération',
                        message:
                            'Le calcul sera figé : les recettes non remises deviennent une dette et la retenue de ${fcfa(line.deductions)} est inscrite au compte du chauffeur.',
                        confirm: 'Valider',
                      );
                      if (!ok || !sheet.mounted) return;
                      try {
                        await ref.read(staffRepositoryProvider).validatePayroll(line.driver.id, period);
                        refreshFinancialData(ref);
                        if (sheet.mounted) {
                          Navigator.pop(sheet);
                          showSuccess(context, 'Rémunération validée');
                        }
                      } catch (e) {
                        if (sheet.mounted) showError(sheet, e);
                      }
                    },
            ),
          if (isAdmin && line.validated && line.remaining > 0)
            PrimaryButton(
              label: 'Enregistrer un paiement',
              icon: Icons.payments_outlined,
              onPressed: () async {
                Navigator.pop(sheet);
                await showModalBottomSheet<void>(
                  context: context,
                  useRootNavigator: true,
                  isScrollControlled: true,
                  showDragHandle: true,
                  builder: (_) => _PaymentForm(line: line),
                );
              },
            ),
          if (line.payments.isNotEmpty) ...[
            const SizedBox(height: 16),
            const SectionTitle('Paiements'),
            for (final p in line.payments)
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Icon(
                  Icons.account_balance,
                  color: p.status == 'cancelled' ? TmColors.textMuted : TmColors.primary,
                ),
                title: Text('${fcfa(p.amount)} · ${p.methodLabel}'),
                subtitle: Text(
                  '${fullDate(p.paidOn)} · ${p.receiptNumber}${p.status == 'cancelled' ? ' · annulé' : ''}',
                ),
                trailing: TextButton(
                  onPressed: () => openSignedLink(sheet, () => ref.read(staffRepositoryProvider).receiptLink(p.id)),
                  child: const Text('Reçu'),
                ),
              ),
          ],
        ],
      ),
    ),
  );
}

class _PaymentForm extends ConsumerStatefulWidget {
  const _PaymentForm({required this.line});

  final PayrollLine line;

  @override
  ConsumerState<_PaymentForm> createState() => _PaymentFormState();
}

class _PaymentFormState extends ConsumerState<_PaymentForm> with ApiFormState {
  late final _amount = TextEditingController(text: '${widget.line.remaining}');
  final _reference = TextEditingController();
  String _method = 'mtn_momo';
  DateTime _date = DateTime.now();

  Future<void> _save() async {
    Payment? payment;
    final ok = await submit(() async {
      payment = await ref.read(staffRepositoryProvider).pay(widget.line.payrollId!, {
        'amount': parseIntOrNull(_amount.text),
        'method': _method,
        'paid_on': isoDate(_date),
        'reference': _reference.text.trim().isEmpty ? null : _reference.text.trim(),
      });
    });
    if (ok && mounted) {
      refreshFinancialData(ref);
      Navigator.pop(context);
      final p = payment!;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Paiement enregistré · ${p.receiptNumber}'),
          action: SnackBarAction(
            label: 'Reçu',
            textColor: Colors.white,
            onPressed: () => openSignedLink(context, () => ref.read(staffRepositoryProvider).receiptLink(p.id)),
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.viewInsetsOf(context).bottom + 16),
      child: Form(
        key: formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'Paiement · ${widget.line.driver.label}',
              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
            ),
            Text('Reste à payer : ${fcfa(widget.line.remaining)}', style: const TextStyle(color: TmColors.textMuted)),
            const SizedBox(height: 12),
            ?errorBanner(),
            AmountField(controller: _amount, label: 'Montant payé (total ou partiel)', errorText: fieldError('amount')),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              isExpanded: true,
              initialValue: _method,
              decoration: const InputDecoration(labelText: 'Mode de paiement'),
              items: const [
                DropdownMenuItem(value: 'cash', child: Text('Espèces')),
                DropdownMenuItem(value: 'mtn_momo', child: Text('MTN Mobile Money')),
                DropdownMenuItem(value: 'airtel_money', child: Text('Airtel Money')),
                DropdownMenuItem(value: 'bank_transfer', child: Text('Virement bancaire')),
              ],
              onChanged: (v) => setState(() => _method = v ?? 'cash'),
            ),
            const SizedBox(height: 12),
            DateField(
              label: 'Date du paiement',
              value: _date,
              errorText: fieldError('paid_on'),
              onChanged: (d) => setState(() => _date = d),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _reference,
              decoration: const InputDecoration(labelText: 'Référence de transaction (facultatif)'),
            ),
            const SizedBox(height: 16),
            PrimaryButton(label: 'Enregistrer le paiement', loading: loading, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
