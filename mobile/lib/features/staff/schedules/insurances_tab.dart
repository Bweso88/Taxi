import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import 'schedule_providers.dart';

/// Sous-menu « Assurances » : validité de l'assurance de chaque taxi.
class InsurancesTab extends ConsumerWidget {
  const InsurancesTab({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final rows = ref.watch(insurancesProvider);
    final canOperate = ref.watch(sessionProvider).value?.canOperate ?? false;

    return AsyncBody(
      value: rows,
      onRetry: () => ref.invalidate(insurancesProvider),
      builder: (list) => RefreshIndicator(
        onRefresh: () => ref.refresh(insurancesProvider.future),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          children: [
            const Text(
              'Rappels 2 semaines puis 1 semaine avant la fin de chaque assurance.',
              style: TextStyle(fontSize: 12, color: TmColors.textMuted),
            ),
            const SizedBox(height: 8),
            if (list.isEmpty) const EmptyState('Aucun véhicule.', icon: Icons.shield_outlined),
            for (final r in list)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: _InsuranceCard(row: r, canOperate: canOperate),
              ),
          ],
        ),
      ),
    );
  }
}

class _InsuranceCard extends StatelessWidget {
  const _InsuranceCard({required this.row, required this.canOperate});

  final Json row;
  final bool canOperate;

  @override
  Widget build(BuildContext context) {
    final v = asJson(row['vehicle']);
    final i = row['insurance'] == null ? null : asJson(row['insurance']);
    final days = i == null ? null : asInt(i['days_left']);
    final (badge, tone) = switch (i?['status']) {
      'expired' => ('Expirée', Tone.error),
      'expiring' => (days == 0 ? 'Expire aujourd\'hui' : 'Expire dans $days j', days! <= 7 ? Tone.error : Tone.warning),
      'valid' => ('Valide', Tone.success),
      _ => ('Non renseignée', Tone.warning),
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
                    Text(v['label'] as String, style: const TextStyle(fontSize: 13, color: TmColors.textMuted)),
                  ],
                ),
              ),
              StatusBadge(badge, tone: tone),
            ],
          ),
          const SizedBox(height: 8),
          if (i != null) ...[
            InfoRow('Assureur', '${i['insurer']}${i['policy_number'] != null ? ' · ${i['policy_number']}' : ''}'),
            InfoRow('Période', 'Du ${fullDate(i['starts_on'] as String?)} au ${fullDate(i['ends_on'] as String?)}'),
            if (i['amount'] != null) InfoRow('Prime', fcfa(asInt(i['amount']))),
          ] else
            const Text('Aucune assurance enregistrée pour ce taxi.', style: TextStyle(color: TmColors.textMuted)),
          if (canOperate) ...[
            const SizedBox(height: 8),
            SizedBox(
              width: double.infinity,
              child: (i == null || i['status'] != 'valid')
                  ? FilledButton(
                      onPressed: () => context.push('/staff/vehicles/${v['id']}/insurance'),
                      child: Text(i == null ? 'Enregistrer l\'assurance' : 'Renouveler'),
                    )
                  : OutlinedButton(
                      onPressed: () => context.push('/staff/vehicles/${v['id']}/insurance'),
                      child: const Text('Nouvelle assurance'),
                    ),
            ),
          ],
        ],
      ),
    );
  }
}
