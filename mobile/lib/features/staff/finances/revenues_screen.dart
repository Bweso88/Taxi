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
import '../shell/staff_providers.dart';

final revenueFilterProvider = NotifierProvider<RevenueFilter, String?>(RevenueFilter.new);

class RevenueFilter extends Notifier<String?> {
  @override
  String? build() => null;

  void set(String? value) => state = value;
}

final revenuesProvider = FutureProvider.autoDispose<PageResult<Revenue>>(
  (ref) => ref
      .watch(staffRepositoryProvider)
      .revenues(period: ref.watch(staffPeriodProvider), status: ref.watch(revenueFilterProvider)),
);

/// Écran autonome (depuis le tableau de bord ou une alerte).
class RevenuesScreen extends ConsumerStatefulWidget {
  const RevenuesScreen({super.key, this.initialStatus});

  final String? initialStatus;

  @override
  ConsumerState<RevenuesScreen> createState() => _RevenuesScreenState();
}

class _RevenuesScreenState extends ConsumerState<RevenuesScreen> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() => ref.read(revenueFilterProvider.notifier).set(widget.initialStatus));
  }

  @override
  Widget build(BuildContext context) {
    final canOperate = ref.watch(sessionProvider).value?.canOperate ?? false;
    return Scaffold(
      appBar: AppBar(title: const Text('Recettes')),
      floatingActionButton: !canOperate
          ? null
          : FloatingActionButton.extended(
              onPressed: () => context.push('/staff/revenues/new'),
              icon: const Icon(Icons.add),
              label: const Text('Recette'),
            ),
      body: const RevenuesTab(),
    );
  }
}

/// Liste des recettes du mois avec filtres et actions (valider, complément remis, annuler).
class RevenuesTab extends ConsumerWidget {
  const RevenuesTab({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final revenues = ref.watch(revenuesProvider);
    final filter = ref.watch(revenueFilterProvider);

    return AsyncBody(
      value: revenues,
      onRetry: () => ref.invalidate(revenuesProvider),
      builder: (page) {
        final s = page.summary;
        return RefreshIndicator(
          onRefresh: () => ref.refresh(revenuesProvider.future),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 88),
            children: [
              Row(
                children: [
                  const Expanded(child: SizedBox()),
                  PeriodSwitcher(
                    period: ref.watch(staffPeriodProvider),
                    onChanged: ref.read(staffPeriodProvider.notifier).set,
                  ),
                ],
              ),
              HeroCard(
                label: 'Recettes validées du mois',
                value: fcfa(asInt(s['revenue'])),
                stats: [('Remis', fcfa(asInt(s['remitted']))), ('Reste à encaisser', fcfa(asInt(s['outstanding'])))],
              ),
              const SizedBox(height: 12),
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    for (final (key, label) in [
                      (null, 'Toutes'),
                      ('declared', 'À valider (${s['pending_declarations'] ?? 0})'),
                      ('outstanding', 'Non remises'),
                      ('cancelled', 'Annulées'),
                    ])
                      Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: ChoiceChip(
                          label: Text(label),
                          selected: filter == key,
                          onSelected: (_) => ref.read(revenueFilterProvider.notifier).set(key),
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
              if (page.items.isEmpty) const EmptyState('Aucune recette pour ce filtre.'),
              for (final r in page.items)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: _RevenueCard(revenue: r),
                ),
            ],
          ),
        );
      },
    );
  }
}

class _RevenueCard extends ConsumerWidget {
  const _RevenueCard({required this.revenue});

  final Revenue revenue;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final r = revenue;
    final tone = switch (r.status) {
      'declared' => Tone.info,
      'cancelled' => Tone.neutral,
      _ => r.outstanding > 0 ? Tone.warning : Tone.success,
    };
    final label = r.status == 'validated' ? (r.outstanding > 0 ? 'Partiel' : 'Remis') : r.statusLabel;

    return Panel(
      onTap: r.isCancelled ? null : () => _actions(context, ref),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  children: [
                    PlateText(r.vehicle.label, size: 13),
                    Text(' · ${shortDate(r.date)}', style: const TextStyle(color: TmColors.textMuted, fontSize: 13)),
                  ],
                ),
                Text(r.driver.label, style: const TextStyle(fontSize: 13)),
                Text(
                  r.outstanding > 0 ? 'Reste : ${fcfa(r.outstanding)}' : 'Part chauffeur : ${fcfa(r.driverShare)}',
                  style: TextStyle(fontSize: 12, color: r.outstanding > 0 ? TmColors.warning : TmColors.textMuted),
                ),
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              MoneyText(r.amount, color: r.isCancelled ? TmColors.textMuted : TmColors.text),
              const SizedBox(height: 4),
              StatusBadge(label, tone: tone),
            ],
          ),
        ],
      ),
    );
  }

  Future<void> _actions(BuildContext context, WidgetRef ref) async {
    final r = revenue;
    final isAdmin = ref.read(sessionProvider).value?.isAdmin ?? false;
    final canOperate = ref.read(sessionProvider).value?.canOperate ?? false;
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
              title: Text(
                '${r.vehicle.label} · ${fullDate(r.date)}',
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
              subtitle: Text(
                '${r.driver.label}\nRecette ${fcfa(r.amount)} · remis ${fcfa(r.remitted)}'
                '${r.distance != null ? ' · ${r.distance} km' : ''}${r.comment != null ? '\n${r.comment}' : ''}',
              ),
              isThreeLine: true,
            ),
            const Divider(),
            if (r.isDeclared && canOperate)
              ListTile(
                leading: const Icon(Icons.check_circle_outline, color: TmColors.primary),
                title: const Text('Valider la recette'),
                onTap: () => Navigator.pop(sheet, 'validate'),
              ),
            if (r.status == 'validated' && r.outstanding > 0 && canOperate)
              ListTile(
                leading: const Icon(Icons.savings_outlined, color: TmColors.primary),
                title: const Text('Enregistrer un complément remis'),
                onTap: () => Navigator.pop(sheet, 'remit'),
              ),
            if (isAdmin || (r.isDeclared && canOperate))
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
      switch (choice) {
        case 'validate':
          final remitted = await _askAmount(context, 'Montant remis', r.remitted);
          if (remitted == null) return;
          await repo.validateRevenue(r.id, remitted: remitted);
          if (context.mounted) showSuccess(context, 'Recette validée');
        case 'remit':
          final value = await _askAmount(context, 'Complément remis (reste ${fcfa(r.outstanding)})', r.outstanding);
          if (value == null) return;
          await repo.remitRevenue(r.id, value);
          if (context.mounted) showSuccess(context, 'Complément enregistré');
        case 'cancel':
          final reason = await askReason(context, title: 'Annuler la recette');
          if (reason == null) return;
          await repo.cancelRevenue(r.id, reason);
          if (context.mounted) showSuccess(context, 'Recette annulée');
      }
      ref.invalidate(revenuesProvider);
      refreshFinancialData(ref);
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}

Future<int?> _askAmount(BuildContext context, String label, int initial) {
  final controller = TextEditingController(text: '$initial');
  return showDialog<int>(
    context: context,
    builder: (dialog) => AlertDialog(
      title: Text(label),
      content: AmountField(controller: controller, label: 'Montant'),
      actions: [
        TextButton(onPressed: () => Navigator.pop(dialog), child: const Text('Annuler')),
        FilledButton(
          onPressed: () => Navigator.pop(dialog, parseIntOrNull(controller.text)),
          child: const Text('Confirmer'),
        ),
      ],
    ),
  );
}
