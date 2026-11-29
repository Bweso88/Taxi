import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format/formatters.dart';
import '../../core/theme/tm_colors.dart';
import '../../core/widgets/ui.dart';
import '../auth/application/session_controller.dart';
import 'declare_revenue_screen.dart';
import 'driver_header.dart';
import 'driver_providers.dart';

/// « Mes recettes » : total du mois, ma part, déclaration et historique.
class MyRevenuesScreen extends ConsumerWidget {
  const MyRevenuesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final revenues = ref.watch(myRevenuesProvider);
    final period = ref.watch(driverPeriodProvider);
    final hasVehicle = ref.watch(sessionProvider).value?.driver?.currentVehicle != null;

    return Scaffold(
      appBar: const DriverHeader(),
      body: AsyncBody(
        value: revenues,
        onRetry: () => ref.invalidate(myRevenuesProvider),
        builder: (page) {
          final s = page.summary;
          return RefreshIndicator(
            onRefresh: () => ref.refresh(myRevenuesProvider.future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [PeriodSwitcher(period: period, onChanged: ref.read(driverPeriodProvider.notifier).set)],
                ),
                KpiGrid(
                  children: [
                    KpiCard(label: 'Total du mois', value: fcfa(asInt(s['total'])), icon: Icons.trending_up),
                    KpiCard(
                      label: 'Ma part (${asDouble(s['commission_rate'])?.toStringAsFixed(0)} %)',
                      value: fcfa(asInt(s['driver_share'])),
                      icon: Icons.account_balance_wallet,
                      color: TmColors.primary,
                    ),
                  ],
                ),
                if (asInt(s['outstanding']) > 0) ...[
                  const SizedBox(height: 12),
                  AlertBanner(
                    title: 'Reste à remettre : ${fcfa(asInt(s['outstanding']))}',
                    detail: 'Sans remise, ce montant sera retenu sur votre commission du mois.',
                  ),
                ],
                if (hasVehicle && period == periodKey(DateTime.now())) ...[
                  const SizedBox(height: 16),
                  SectionTitle(
                    'Déclarer ma recette',
                    trailing: Text(
                      fullDate(isoDate(DateTime.now())),
                      style: const TextStyle(color: TmColors.textMuted),
                    ),
                  ),
                  const Panel(child: DeclareRevenueForm()),
                ],
                const SizedBox(height: 20),
                SectionTitle(
                  'Historique des recettes',
                  trailing: Text('${page.items.length} journée(s)', style: const TextStyle(color: TmColors.textMuted)),
                ),
                if (page.items.isEmpty) const EmptyState('Aucune recette ce mois-ci.'),
                for (final r in page.items)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${shortDate(r.date)}${r.distance != null ? ' · ${r.distance} km' : ''}',
                                  style: const TextStyle(fontWeight: FontWeight.w600),
                                ),
                                Text(
                                  r.outstanding > 0
                                      ? 'Reste : ${fcfa(r.outstanding)}'
                                      : 'Ma part : ${fcfa(r.driverShare)}',
                                  style: TextStyle(
                                    fontSize: 13,
                                    color: r.outstanding > 0 ? TmColors.warning : TmColors.textMuted,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              MoneyText(r.amount),
                              const SizedBox(height: 4),
                              StatusBadge(
                                r.isDeclared ? 'À valider' : (r.outstanding > 0 ? 'Partiel' : 'Remis'),
                                tone: r.isDeclared ? Tone.info : (r.outstanding > 0 ? Tone.warning : Tone.success),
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
      ),
    );
  }
}
