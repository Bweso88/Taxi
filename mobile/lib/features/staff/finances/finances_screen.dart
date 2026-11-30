import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../creditors/creditors_tab.dart';
import '../schedules/notifications_screen.dart';
import '../shell/staff_providers.dart';
import 'payroll_sheet.dart';
import 'revenues_screen.dart';

/// Finances : recettes, dépenses, dettes des chauffeurs et commissions du mois.
class FinancesScreen extends ConsumerWidget {
  const FinancesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).value;
    return DefaultTabController(
      length: 5,
      child: Builder(
        builder: (context) {
          final tabs = DefaultTabController.of(context);
          return Scaffold(
            appBar: TmHeader(
              subtitle: '${user?.role.label ?? ''} · Finances',
              trailing: const NotificationBell(),
              action: !(user?.canOperate ?? false)
                  ? null
                  : AnimatedBuilder(
                      animation: tabs,
                      builder: (_, _) => HeaderButton(
                        label: const ['Recette', 'Dépense', 'Avance', 'Recette', 'Recette'][tabs.index],
                        onPressed: () => context.push(
                          const [
                            '/staff/revenues/new',
                            '/staff/expenses/new',
                            '/staff/transactions/new?type=advance',
                            '/staff/revenues/new',
                            '/staff/revenues/new',
                          ][tabs.index],
                        ),
                      ),
                    ),
            ),
            body: Column(
              children: const [
                Material(
                  color: TmColors.surface,
                  child: TabBar(
                    isScrollable: true,
                    tabAlignment: TabAlignment.start,
                    tabs: [
                      Tab(text: 'Recettes'),
                      Tab(text: 'Dépenses'),
                      Tab(text: 'Dettes chauffeurs'),
                      Tab(text: 'Commissions'),
                      Tab(text: 'Créanciers'),
                    ],
                  ),
                ),
                Expanded(
                  child: TabBarView(
                    children: [RevenuesTab(), _ExpensesTab(), _DebtsTab(), _CommissionsTab(), CreditorsTab()],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

Widget _periodRow(WidgetRef ref) => Row(
  mainAxisAlignment: MainAxisAlignment.end,
  children: [
    PeriodSwitcher(period: ref.watch(staffPeriodProvider), onChanged: ref.read(staffPeriodProvider.notifier).set),
  ],
);

class _ExpensesTab extends ConsumerWidget {
  const _ExpensesTab();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final expenses = ref.watch(expensesProvider);
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;
    final canOperate = ref.watch(sessionProvider).value?.canOperate ?? false;

    return AsyncBody(
      value: expenses,
      onRetry: () => ref.invalidate(expensesProvider),
      builder: (page) {
        final total = asInt(page.summary['total']);
        final groups = (page.summary['by_group'] as List).cast<Map>().where((g) => asInt(g['total']) > 0).toList();
        return RefreshIndicator(
          onRefresh: () => ref.refresh(expensesProvider.future),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
            children: [
              _periodRow(ref),
              Panel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Dépenses du mois',
                      style: TextStyle(color: TmColors.textMuted, fontWeight: FontWeight.w600, fontSize: 12),
                    ),
                    MoneyText(total, size: 24, color: TmColors.error, weight: FontWeight.w700),
                    const SizedBox(height: 8),
                    for (final g in groups)
                      ShareBar(
                        label: g['label'] as String,
                        value: asInt(g['total']),
                        total: total,
                        color: TmColors.error,
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              const SectionTitle('Dernières dépenses'),
              if (page.items.isEmpty) const EmptyState('Aucune dépense ce mois-ci.'),
              for (final e in page.items)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Panel(
                    onTap: () => _expenseActions(context, ref, e, isAdmin, canOperate),
                    child: Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(e.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                              Text(
                                [
                                  e.vehicle?.label ?? 'Général',
                                  shortDate(e.date),
                                  if (e.supplier != null) e.supplier!,
                                ].join(' · '),
                                style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                              ),
                            ],
                          ),
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            MoneyText(-e.amount, color: TmColors.error, size: 14),
                            if (e.status == 'pending') const StatusBadge('À valider', tone: Tone.warning),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }

  Future<void> _expenseActions(BuildContext context, WidgetRef ref, Expense e, bool isAdmin, bool canOperate) async {
    final repo = ref.read(staffRepositoryProvider);
    final choice = await showModalBottomSheet<String>(
      context: context,
      useRootNavigator: true,
      showDragHandle: true,
      builder: (sheet) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              title: Text(e.label, style: const TextStyle(fontWeight: FontWeight.w600)),
              subtitle: Text(
                '${e.groupLabel} · ${e.categoryName}\n${fullDate(e.date)} · ${fcfa(e.amount)}'
                '${e.liters != null ? ' · ${e.liters} L' : ''}${e.hasReceipt ? ' · justificatif joint' : ''}',
              ),
              isThreeLine: true,
            ),
            const Divider(),
            if (isAdmin && e.status == 'pending')
              ListTile(
                leading: const Icon(Icons.verified_outlined, color: TmColors.primary),
                title: const Text('Approuver'),
                onTap: () => Navigator.pop(sheet, 'approve'),
              ),
            if (isAdmin || (e.status == 'pending' && canOperate))
              ListTile(
                leading: const Icon(Icons.block, color: TmColors.error),
                title: const Text('Annuler (avec motif)'),
                onTap: () => Navigator.pop(sheet, 'cancel'),
              ),
          ],
        ),
      ),
    );
    if (choice == null || !context.mounted) return;
    try {
      if (choice == 'approve') {
        await repo.approveExpense(e.id);
      } else {
        final reason = await askReason(context, title: 'Annuler la dépense');
        if (reason == null) return;
        await repo.cancelExpense(e.id, reason);
      }
      refreshFinancialData(ref);
      if (context.mounted) showSuccess(context, choice == 'approve' ? 'Dépense approuvée' : 'Dépense annulée');
    } catch (err) {
      if (context.mounted) showError(context, err);
    }
  }
}

class _DebtsTab extends ConsumerWidget {
  const _DebtsTab();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final debts = ref.watch(debtsProvider);
    final pending = ref.watch(pendingTransactionsProvider).value ?? const <DriverTransaction>[];
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;

    return AsyncBody(
      value: debts,
      onRetry: () => ref.invalidate(debtsProvider),
      builder: (data) {
        final (rows, summary) = data;
        return RefreshIndicator(
          onRefresh: () => ref.refresh(debtsProvider.future),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
            children: [
              HeroCard(
                label: 'Dette globale restante',
                value: fcfa(asInt(summary['total'])),
                badge: '${summary['drivers']} dossier${asInt(summary['drivers']) > 1 ? 's' : ''}',
              ),
              const SizedBox(height: 8),
              const Text(
                'Les avances et prêts sont des créances, pas des dépenses : ils ne réduisent pas le résultat.',
                style: TextStyle(color: TmColors.textMuted, fontSize: 12),
              ),
              if (pending.isNotEmpty) ...[
                const SizedBox(height: 16),
                SectionTitle('Demandes en attente', trailing: StatusBadge('${pending.length}', tone: Tone.warning)),
                for (final t in pending)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  '${t.driver?.label ?? ''} · ${t.typeLabel}',
                                  style: const TextStyle(fontWeight: FontWeight.w600),
                                ),
                              ),
                              MoneyText(t.amount),
                            ],
                          ),
                          Text(
                            '${fullDate(t.date)}${t.reason != null ? ' · ${t.reason}' : ''}',
                            style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                          ),
                          if (isAdmin)
                            Wrap(
                              alignment: WrapAlignment.end,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                TextButton(
                                  onPressed: () => _review(context, ref, t, approve: false),
                                  child: const Text('Refuser'),
                                ),
                                const SizedBox(width: 8),
                                FilledButton(
                                  style: FilledButton.styleFrom(minimumSize: const Size(0, 38)),
                                  onPressed: () => _review(context, ref, t, approve: true),
                                  child: const Text('Valider et verser'),
                                ),
                              ],
                            )
                          else
                            const Padding(
                              padding: EdgeInsets.only(top: 6),
                              child: Text(
                                'En attente du propriétaire',
                                style: TextStyle(fontSize: 12, color: TmColors.warning),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ),
              ],
              const SizedBox(height: 16),
              const SectionTitle('Dettes par chauffeur'),
              if (rows.isEmpty) const EmptyState('Aucune dette en cours.', icon: Icons.verified_outlined),
              for (final d in rows)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Panel(
                    onTap: () => context.push('/staff/drivers/${d.driver.id}'),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            InitialsAvatar(d.driver.label, size: 34),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(d.driver.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                            ),
                            MoneyText(d.balance, color: TmColors.error),
                          ],
                        ),
                        const SizedBox(height: 6),
                        for (final i in d.items)
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    '${i.typeLabel} · ${shortDate(i.date)}${i.repaid > 0 ? ' · remboursé ${amount(i.repaid)}' : ''}',
                                    style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                                  ),
                                ),
                                Text(
                                  'Reste ${amount(i.remaining)}',
                                  style: const TextStyle(
                                    fontSize: 12,
                                    fontWeight: FontWeight.w600,
                                    fontFeatures: tabular,
                                  ),
                                ),
                              ],
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }

  Future<void> _review(BuildContext context, WidgetRef ref, DriverTransaction t, {required bool approve}) async {
    final repo = ref.read(staffRepositoryProvider);
    try {
      if (approve) {
        final ok = await confirmAction(
          context,
          title: 'Valider ${t.typeLabel.toLowerCase()}',
          message: '${fcfa(t.amount)} versés aujourd\'hui à ${t.driver?.label}. Le montant sera ajouté à sa dette.',
          confirm: 'Valider',
        );
        if (!ok) return;
        await repo.approveTransaction(t.id);
      } else {
        final reason = await askReason(context, title: 'Refuser la demande', confirm: 'Refuser');
        if (reason == null) return;
        await repo.rejectTransaction(t.id, reason);
      }
      refreshFinancialData(ref);
      if (context.mounted) showSuccess(context, approve ? 'Opération validée' : 'Demande refusée');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}

class _CommissionsTab extends ConsumerWidget {
  const _CommissionsTab();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final payrolls = ref.watch(payrollsProvider);
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;

    return AsyncBody(
      value: payrolls,
      onRetry: () => ref.invalidate(payrollsProvider),
      builder: (data) {
        final (lines, summary) = data;
        final period = summary['period'] as String;
        return RefreshIndicator(
          onRefresh: () => ref.refresh(payrollsProvider.future),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
            children: [
              _periodRow(ref),
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(color: TmColors.primaryDark, borderRadius: BorderRadius.circular(10)),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Net à verser · ${periodLabel(period)}',
                            style: const TextStyle(color: TmColors.tint, fontSize: 12, fontWeight: FontWeight.w600),
                          ),
                          FittedBox(
                            child: Text(
                              fcfa(asInt(summary['remaining_total'])),
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 22,
                                fontWeight: FontWeight.w700,
                                fontFeatures: tabular,
                              ),
                            ),
                          ),
                          Text(
                            'Commissions ${amount(asInt(summary['commission_total']))} · retenues ${amount(asInt(summary['deductions_total']))}',
                            style: const TextStyle(color: TmColors.tint, fontSize: 12),
                          ),
                        ],
                      ),
                    ),
                    if (summary['is_closed'] == true)
                      const StatusBadge('Clôturé', tone: Tone.success)
                    else if (isAdmin && summary['can_close'] == true)
                      FilledButton(
                        style: FilledButton.styleFrom(
                          backgroundColor: Colors.white,
                          foregroundColor: TmColors.primaryDark,
                          minimumSize: const Size(0, 40),
                        ),
                        onPressed: () => _close(context, ref, period),
                        child: const Text('Clôturer'),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
              Text(
                summary['is_closed'] == true
                    ? 'Mois clôturé : les opérations de ce mois sont verrouillées. Les paiements restent possibles.'
                    : 'Montants prévisionnels tant que la rémunération n\'est pas validée. La clôture valide tout et verrouille le mois.',
                style: const TextStyle(color: TmColors.textMuted, fontSize: 12),
              ),
              const SizedBox(height: 12),
              if (lines.isEmpty) const EmptyState('Aucune activité ce mois-ci.'),
              for (final l in lines)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Panel(
                    onTap: () => showPayrollSheet(context, ref, line: l, period: period),
                    child: Row(
                      children: [
                        InitialsAvatar(l.driver.label, size: 36),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(l.driver.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                              Text(
                                'Brut ${amount(l.commission)} · Déduit ${amount(l.deductions)}',
                                style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                              ),
                            ],
                          ),
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            MoneyText(l.net, color: TmColors.primary),
                            const SizedBox(height: 4),
                            StatusBadge(
                              l.statusLabel ?? '',
                              tone: switch (l.status) {
                                'paid' => Tone.success,
                                'partially_paid' => Tone.warning,
                                'validated' => Tone.info,
                                _ => Tone.neutral,
                              },
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }

  Future<void> _close(BuildContext context, WidgetRef ref, String period) async {
    final ok = await confirmAction(
      context,
      title: 'Clôturer ${periodLongLabel(period)}',
      message: 'Toutes les rémunérations restantes seront validées et les opérations de ce mois seront définitivement verrouillées.',
      confirm: 'Clôturer',
    );
    if (!ok || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).closeMonth(period);
      refreshFinancialData(ref);
      if (context.mounted) showSuccess(context, 'Mois clôturé');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}
