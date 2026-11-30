import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/open_link.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';

final repairsProvider = FutureProvider.autoDispose<Json>(
  (ref) => ref.watch(staffRepositoryProvider).maintenanceSummary(ref.watch(staffPeriodProvider)),
);

/// Réparations du mois : coût par système (mécanique, électrique…), par taxi, pièces achetées,
/// pièces rachetées plusieurs fois et détail des interventions.
class RepairsScreen extends ConsumerWidget {
  const RepairsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final repairs = ref.watch(repairsProvider);
    final period = ref.watch(staffPeriodProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Réparations et pièces'),
        actions: [
          IconButton(
            tooltip: 'Exporter en PDF',
            icon: const Icon(Icons.picture_as_pdf_outlined),
            onPressed: () =>
                openSignedLink(context, () => ref.read(staffRepositoryProvider).reportLink('repairs', period, 'pdf')),
          ),
          IconButton(
            tooltip: 'Exporter en Excel',
            icon: const Icon(Icons.table_chart_outlined),
            onPressed: () =>
                openSignedLink(context, () => ref.read(staffRepositoryProvider).reportLink('repairs', period, 'xlsx')),
          ),
        ],
      ),
      body: AsyncBody(
        value: repairs,
        onRetry: () => ref.invalidate(repairsProvider),
        builder: (d) {
          final total = asInt(d['total_cost']);
          final systems = unwrapList(d['by_system']).cast<Map>();
          final vehicles = unwrapList(d['by_vehicle']).cast<Map>();
          final parts = unwrapList(d['parts']).cast<Map>();
          final repeated = unwrapList(d['repeated_parts']).cast<Map>();
          final interventions = unwrapList(d['interventions']).cast<Map>();

          return RefreshIndicator(
            onRefresh: () => ref.refresh(repairsProvider.future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [PeriodSwitcher(period: period, onChanged: ref.read(staffPeriodProvider.notifier).set)],
                ),
                HeroCard(
                  label: 'Coût des réparations et de l\'entretien',
                  value: fcfa(total),
                  badge: periodLabel(period),
                  stats: [('Interventions', '${d['count']}'), ('Pièces différentes', '${parts.length}')],
                ),
                if (repeated.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  SectionTitle('Pièces rachetées', trailing: StatusBadge('${repeated.length}', tone: Tone.error)),
                  const Text(
                    'Même pièce achetée plusieurs fois pour un même taxi sur les 12 derniers mois.',
                    style: TextStyle(fontSize: 12, color: TmColors.textMuted),
                  ),
                  const SizedBox(height: 8),
                  for (final r in repeated)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: AlertBanner(
                        tone: Tone.error,
                        title: '${r['part']} · ${(r['vehicle'] as Map)['plate_number']} · ${r['times']} fois',
                        detail:
                            '${r['system_label']} · ${[for (final x in (r['dates'] as List)) fullDate(x as String)].join(', ')}',
                        trailing: fcfa(asInt(r['total_cost'])),
                        onTap: () => context.push('/staff/vehicles/${(r['vehicle'] as Map)['id']}'),
                      ),
                    ),
                ],
                const SizedBox(height: 16),
                const SectionTitle('Par système'),
                Panel(
                  child: systems.isEmpty
                      ? const Text('Aucune intervention ce mois-ci.', style: TextStyle(color: TmColors.textMuted))
                      : Column(
                          children: [
                            for (final s in systems)
                              ShareBar(
                                label: '${s['label']} (${s['count']})',
                                value: asInt(s['cost']),
                                total: total,
                                color: s['system'] == 'electrical' ? TmColors.warning : TmColors.primary,
                              ),
                          ],
                        ),
                ),
                if (vehicles.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  const SectionTitle('Par taxi'),
                  Panel(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                    child: Column(
                      children: [
                        for (final v in vehicles)
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            title: PlateText((v['vehicle'] as Map)['plate_number'] as String? ?? ''),
                            subtitle: Text('${v['count']} intervention${asInt(v['count']) > 1 ? 's' : ''}'),
                            trailing: MoneyText(asInt(v['cost']), color: TmColors.error, size: 14),
                            onTap: () => context.push('/staff/vehicles/${(v['vehicle'] as Map)['id']}'),
                          ),
                      ],
                    ),
                  ),
                ],
                if (parts.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  const SectionTitle('Pièces achetées'),
                  Panel(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                    child: Column(
                      children: [
                        for (final p in parts)
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            title: Text(p['part'] as String, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text(
                              [
                                'Qté ${p['quantity']}',
                                if (asInt(p['purchases']) > 1) '${p['purchases']} achats',
                                if (p['average_unit_price'] != null) '${fcfa(asInt(p['average_unit_price']))} / unité',
                                (p['vehicles'] as List).join(', '),
                              ].join(' · '),
                            ),
                            trailing: MoneyText(asInt(p['total_cost']), size: 14),
                          ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                const SectionTitle('Détail des interventions'),
                if (interventions.isEmpty)
                  const EmptyState('Aucune intervention ce mois-ci.', icon: Icons.build_outlined),
                for (final i in interventions)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      onTap: () => context.push('/staff/vehicles/${i['vehicle_id']}'),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${i['type_label']} · ${i['description']}',
                                  style: const TextStyle(fontWeight: FontWeight.w600),
                                ),
                                Text(
                                  [
                                    '${i['vehicle']}',
                                    shortDate(i['date'] as String?),
                                    i['system_label'],
                                    if (i['part'] != null)
                                      '${i['part']}${asInt(i['quantity']) > 1 ? ' × ${i['quantity']}' : ''}',
                                    ?i['garage'],
                                  ].join(' · '),
                                  style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                                ),
                              ],
                            ),
                          ),
                          MoneyText(asInt(i['cost']), color: TmColors.error, size: 14),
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
}
