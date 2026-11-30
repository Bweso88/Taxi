import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';

final businessDebtsProvider = FutureProvider.autoDispose<Json>(
  (ref) => ref.watch(staffRepositoryProvider).businessDebts(),
);

/// Onglet « Créanciers » : ce que l'entreprise doit (prêts, crédits fournisseurs) et ses échéances.
class CreditorsTab extends ConsumerWidget {
  const CreditorsTab({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final debts = ref.watch(businessDebtsProvider);
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;

    return AsyncBody(
      value: debts,
      onRetry: () => ref.invalidate(businessDebtsProvider),
      builder: (json) {
        final s = asJson(json['summary']);
        final list = unwrapList(json['data']).cast<Map>();
        return RefreshIndicator(
          onRefresh: () => ref.refresh(businessDebtsProvider.future),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
            children: [
              HeroCard(
                label: 'Dettes de l\'entreprise',
                value: fcfa(asInt(s['remaining'])),
                badge: '${s['creditors']} créancier${asInt(s['creditors']) > 1 ? 's' : ''}',
                stats: [('À payer ce mois', fcfa(asInt(s['due_this_month']))), ('Impayés', fcfa(asInt(s['overdue'])))],
              ),
              const SizedBox(height: 8),
              const Text(
                'Le remboursement d\'un emprunt sort de la caisse mais n\'est pas une dépense d\'exploitation.',
                style: TextStyle(fontSize: 12, color: TmColors.textMuted),
              ),
              if (isAdmin) ...[
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: () => context.push('/staff/business-debts/new'),
                  icon: const Icon(Icons.add),
                  label: const Text('Nouvelle dette'),
                ),
              ],
              const SizedBox(height: 16),
              if (list.isEmpty) const EmptyState('Aucune dette enregistrée.', icon: Icons.account_balance_outlined),
              for (final d in list)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: DebtCard(debt: d.cast<String, dynamic>()),
                ),
            ],
          ),
        );
      },
    );
  }
}

class DebtCard extends StatelessWidget {
  const DebtCard({super.key, required this.debt});

  final Json debt;

  @override
  Widget build(BuildContext context) {
    final d = debt;
    final next = d['next_installment'] == null ? null : asJson(d['next_installment']);
    final total = asInt(d['total_to_repay']);
    final paid = asInt(d['paid']);
    final (badge, tone) = switch (d['status']) {
      'repaid' => ('Soldée', Tone.success),
      'late' => ('Impayé', Tone.error),
      _ =>
        next != null && next['status'] == 'due_soon'
            ? ('Échéance J-${next['days_left']}', Tone.warning)
            : ('En cours', Tone.info),
    };

    return Panel(
      onTap: () => context.push('/staff/business-debts/${d['id']}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(d['creditor'] as String, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
                    Text(
                      '${d['purpose']}${d['vehicle'] != null ? ' · ${(d['vehicle'] as Map)['plate_number']}' : ''}',
                      style: const TextStyle(fontSize: 13, color: TmColors.textMuted),
                    ),
                  ],
                ),
              ),
              StatusBadge(badge, tone: tone),
            ],
          ),
          const SizedBox(height: 10),
          ClipRRect(
            borderRadius: BorderRadius.circular(999),
            child: LinearProgressIndicator(
              value: total == 0 ? 0 : paid / total,
              minHeight: 6,
              color: TmColors.primary,
              backgroundColor: TmColors.background,
            ),
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              Expanded(
                child: Text(
                  'Remboursé ${amount(paid)} / ${amount(total)}',
                  style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                ),
              ),
              Text(
                'Reste ${fcfa(asInt(d['remaining']))}',
                style: const TextStyle(fontWeight: FontWeight.w600, color: TmColors.error, fontFeatures: tabular),
              ),
            ],
          ),
          if (next != null) ...[
            const Divider(height: 20),
            Text(
              'Prochaine échéance : ${fcfa(asInt(next['remaining']))} le ${fullDate(next['due_on'] as String?)}',
              style: TextStyle(fontSize: 13, color: next['status'] == 'overdue' ? TmColors.error : TmColors.text),
            ),
          ],
        ],
      ),
    );
  }
}
