import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../schedules/schedule_providers.dart';
import 'creditors_tab.dart';

final businessDebtProvider = FutureProvider.autoDispose.family<Json, int>(
  (ref, id) => ref.watch(staffRepositoryProvider).businessDebt(id),
);

/// Détail d'une dette : échéancier (payée, partielle, en retard), remboursements, paiement.
class DebtDetailScreen extends ConsumerWidget {
  const DebtDetailScreen({super.key, required this.debtId});

  final int debtId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final debt = ref.watch(businessDebtProvider(debtId));
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;

    return Scaffold(
      appBar: AppBar(title: Text(debt.value?['creditor'] as String? ?? 'Dette')),
      body: AsyncBody(
        value: debt,
        onRetry: () => ref.invalidate(businessDebtProvider(debtId)),
        builder: (d) {
          final installments = unwrapList(d['installments']).cast<Map>();
          final payments = unwrapList(d['payments']).cast<Map>();
          return RefreshIndicator(
            onRefresh: () => ref.refresh(businessDebtProvider(debtId).future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
              children: [
                DebtCard(debt: d),
                const SizedBox(height: 12),
                Panel(
                  child: Column(
                    children: [
                      InfoRow('Montant emprunté', fcfa(asInt(d['principal']))),
                      InfoRow('Intérêts et frais', fcfa(asInt(d['interest']))),
                      InfoRow('Total à rembourser', fcfa(asInt(d['total_to_repay'])), bold: true),
                      InfoRow('Date de l\'emprunt', fullDate(d['started_on'] as String?)),
                      if (d['creditor_phone'] != null) InfoRow('Téléphone', d['creditor_phone'] as String),
                      if (d['notes'] != null) InfoRow('Notes', d['notes'] as String),
                    ],
                  ),
                ),
                if (isAdmin && asInt(d['remaining']) > 0) ...[
                  const SizedBox(height: 12),
                  PrimaryButton(
                    label: 'Enregistrer un remboursement',
                    icon: Icons.payments_outlined,
                    onPressed: () => showModalBottomSheet<void>(
                      context: context,
                      useRootNavigator: true,
                      isScrollControlled: true,
                      showDragHandle: true,
                      builder: (_) => _PaymentForm(debt: d),
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                SectionTitle(
                  'Échéancier',
                  trailing: Text(
                    '${d['installments_paid']} / ${d['installments_count']} payées',
                    style: const TextStyle(color: TmColors.textMuted),
                  ),
                ),
                Panel(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                  child: Column(
                    children: [
                      for (final i in installments)
                        ListTile(
                          contentPadding: EdgeInsets.zero,
                          leading: CircleAvatar(
                            radius: 14,
                            backgroundColor: TmColors.tint,
                            child: Text(
                              '${i['number']}',
                              style: const TextStyle(fontSize: 12, color: TmColors.primaryDark),
                            ),
                          ),
                          title: Text(fullDate(i['due_on'] as String?)),
                          subtitle: asInt(i['paid']) > 0 && asInt(i['remaining']) > 0
                              ? Text('Payé ${fcfa(asInt(i['paid']))} · reste ${fcfa(asInt(i['remaining']))}')
                              : null,
                          trailing: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              Text(
                                fcfa(asInt(i['amount'])),
                                style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: tabular),
                              ),
                              StatusBadge(
                                switch (i['status']) {
                                  'paid' => 'Payée',
                                  'partial' => 'Partielle',
                                  'overdue' => 'En retard',
                                  'due_soon' => 'J-${i['days_left']}',
                                  _ => 'À venir',
                                },
                                tone: switch (i['status']) {
                                  'paid' => Tone.success,
                                  'overdue' => Tone.error,
                                  'due_soon' || 'partial' => Tone.warning,
                                  _ => Tone.neutral,
                                },
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                const SectionTitle('Remboursements'),
                if (payments.isEmpty)
                  const Panel(
                    child: Text('Aucun remboursement.', style: TextStyle(color: TmColors.textMuted)),
                  ),
                for (final p in payments)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      onTap: isAdmin && p['status'] != 'cancelled' ? () => _cancel(context, ref, p) : null,
                      child: Row(
                        children: [
                          Expanded(
                            child: Text(
                              '${fullDate(p['paid_on'] as String?)} · ${p['method_label']}${p['status'] == 'cancelled' ? ' · annulé' : ''}',
                              style: TextStyle(
                                decoration: p['status'] == 'cancelled' ? TextDecoration.lineThrough : null,
                              ),
                            ),
                          ),
                          MoneyText(asInt(p['amount']), size: 14),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _cancel(BuildContext context, WidgetRef ref, Map p) async {
    final reason = await askReason(context, title: 'Annuler ce remboursement');
    if (reason == null || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).cancelBusinessDebtPayment(asInt(p['id']), reason);
      ref
        ..invalidate(businessDebtProvider(debtId))
        ..invalidate(businessDebtsProvider);
      if (context.mounted) showSuccess(context, 'Remboursement annulé');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}

class _PaymentForm extends ConsumerStatefulWidget {
  const _PaymentForm({required this.debt});

  final Json debt;

  @override
  ConsumerState<_PaymentForm> createState() => _PaymentFormState();
}

class _PaymentFormState extends ConsumerState<_PaymentForm> with ApiFormState {
  late final _amount = TextEditingController(
    text: '${asInt((widget.debt['next_installment'] as Map?)?['remaining'] ?? widget.debt['remaining'])}',
  );
  final _reference = TextEditingController();
  String _method = 'bank_transfer';
  DateTime _date = DateTime.now();

  Future<void> _save() async {
    final id = asInt(widget.debt['id']);
    final ok = await submit(() async {
      await ref.read(staffRepositoryProvider).payBusinessDebt(id, {
        'amount': parseIntOrNull(_amount.text),
        'paid_on': isoDate(_date),
        'method': _method,
        'reference': _reference.text.trim().isEmpty ? null : _reference.text.trim(),
      });
    });
    if (ok && mounted) {
      ref
        ..invalidate(businessDebtProvider(id))
        ..invalidate(businessDebtsProvider)
        ..invalidate(unreadNotificationsProvider);
      Navigator.pop(context);
      showSuccess(context, 'Remboursement enregistré');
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
              'Remboursement · ${widget.debt['creditor']}',
              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
            ),
            Text(
              'Reste dû : ${fcfa(asInt(widget.debt['remaining']))}',
              style: const TextStyle(color: TmColors.textMuted),
            ),
            const SizedBox(height: 12),
            ?errorBanner(),
            AmountField(controller: _amount, label: 'Montant remboursé', errorText: fieldError('amount')),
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
              label: 'Date',
              value: _date,
              errorText: fieldError('paid_on'),
              onChanged: (d) => setState(() => _date = d),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _reference,
              decoration: const InputDecoration(labelText: 'Référence (facultatif)'),
            ),
            const SizedBox(height: 16),
            PrimaryButton(label: 'Enregistrer', loading: loading, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
