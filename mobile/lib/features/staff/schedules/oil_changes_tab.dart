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
import 'schedule_providers.dart';

/// Sous-menu « Vidanges » : vidange mensuelle à jour fixe de chaque taxi.
class OilChangesTab extends ConsumerWidget {
  const OilChangesTab({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final rows = ref.watch(oilChangesProvider);
    final canOperate = ref.watch(sessionProvider).value?.canOperate ?? false;

    return AsyncBody(
      value: rows,
      onRetry: () => ref.invalidate(oilChangesProvider),
      builder: (list) => RefreshIndicator(
        onRefresh: () => ref.refresh(oilChangesProvider.future),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          children: [
            const Text(
              'Une vidange par mois, à jour fixe. Rappel une semaine avant l\'échéance.',
              style: TextStyle(fontSize: 12, color: TmColors.textMuted),
            ),
            const SizedBox(height: 8),
            if (list.isEmpty) const EmptyState('Aucun véhicule.', icon: Icons.oil_barrel_outlined),
            for (final r in list)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: _OilCard(row: r, canOperate: canOperate),
              ),
          ],
        ),
      ),
    );
  }
}

class _OilCard extends ConsumerWidget {
  const _OilCard({required this.row, required this.canOperate});

  final Json row;
  final bool canOperate;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final v = asJson(row['vehicle']);
    final s = row['schedule'] == null ? null : asJson(row['schedule']);
    final days = s == null ? null : asInt(s['days_left']);
    final (badge, tone) = switch (s?['status']) {
      'overdue' => ('En retard de ${-days!} j', Tone.error),
      'due_soon' => (days == 0 ? 'Aujourd\'hui' : 'Dans $days j', Tone.warning),
      'ok' => ('Dans $days j', Tone.success),
      _ => ('Non planifiée', Tone.neutral),
    };

    return Panel(
      onTap: () => context.push('/staff/vehicles/${v['id']}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    PlateText(v['plate_number'] as String),
                    Text(
                      '${v['label']}${v['driver'] != null ? ' · ${v['driver']}' : ''}',
                      style: const TextStyle(fontSize: 13, color: TmColors.textMuted),
                    ),
                  ],
                ),
              ),
              StatusBadge(badge, tone: tone),
            ],
          ),
          const SizedBox(height: 8),
          if (s != null) ...[
            InfoRow('Jour de vidange', 'Le ${s['day']} de chaque mois'),
            InfoRow(
              'Prochaine vidange',
              fullDate(s['due_on'] as String?),
              valueColor: tone == Tone.error ? TmColors.error : null,
            ),
            InfoRow(
              'Dernière vidange',
              s['last_on'] == null
                  ? 'Aucune enregistrée'
                  : '${fullDate(s['last_on'] as String?)}${s['last_mileage'] != null ? ' · ${amount(asInt(s['last_mileage']))} km' : ''}',
            ),
          ] else
            const Text(
              'Définissez le jour du mois où ce taxi est vidangé.',
              style: TextStyle(color: TmColors.textMuted),
            ),
          if (canOperate) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: () => _setDay(context, ref, v, s == null ? null : asInt(s['day'])),
                    child: Text(s == null ? 'Définir le jour' : 'Changer le jour'),
                  ),
                ),
                if (s != null) ...[
                  const SizedBox(width: 8),
                  Expanded(
                    child: FilledButton(
                      onPressed: () => context.push('/staff/maintenance/new?vehicle=${v['id']}&type=oil_change'),
                      child: const Text('Vidange faite'),
                    ),
                  ),
                ],
              ],
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _setDay(BuildContext context, WidgetRef ref, Json v, int? current) async {
    var day = current ?? DateTime.now().day.clamp(1, 28);
    final chosen = await showDialog<int>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (dialog, setDialog) => AlertDialog(
          title: Text('Vidange de ${v['plate_number']}'),
          content: DropdownButtonFormField<int>(
            isExpanded: true,
            initialValue: day,
            decoration: const InputDecoration(labelText: 'Jour du mois'),
            items: [for (var d = 1; d <= 28; d++) DropdownMenuItem(value: d, child: Text('Le $d de chaque mois'))],
            onChanged: (d) => setDialog(() => day = d ?? day),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialog), child: const Text('Annuler')),
            FilledButton(onPressed: () => Navigator.pop(dialog, day), child: const Text('Enregistrer')),
          ],
        ),
      ),
    );
    if (chosen == null || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).setOilDay(asInt(v['id']), chosen);
      ref.invalidate(oilChangesProvider);
      if (context.mounted) showSuccess(context, 'Vidange planifiée le $chosen de chaque mois');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}
