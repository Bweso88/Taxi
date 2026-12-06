import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_client.dart';
import '../../core/format/formatters.dart';
import '../../core/theme/tm_colors.dart';
import '../../core/widgets/ui.dart';
import '../shared/models.dart';
import '../tracking/service_card.dart';
import 'driver_header.dart';
import 'driver_providers.dart';

/// Accueil chauffeur : net estimé, recettes, avances, dette, mouvements récents.
class DriverHomeScreen extends ConsumerWidget {
  const DriverHomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final dashboard = ref.watch(myDashboardProvider);
    return Scaffold(
      appBar: const DriverHeader(),
      body: AsyncBody(
        value: dashboard,
        onRetry: () => ref.invalidate(myDashboardProvider),
        builder: (d) {
          final payroll = asJson(d['payroll']);
          final driver = Driver.fromJson(asJson(d['driver']));
          final recent = (d['recent'] as List).cast<Map>();
          final declaredToday = d['declared_today'] == true;
          return RefreshIndicator(
            onRefresh: () => ref.refresh(myDashboardProvider.future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
              children: [
                HeroCard(
                  label: payroll['validated'] == true ? 'Net à recevoir' : 'Net estimé à recevoir',
                  value: fcfa(asInt(payroll['remaining'])),
                  badge: periodLabel(d['period'] as String),
                  stats: [
                    ('Commission (${driver.rateLabel})', fcfa(asInt(payroll['commission']))),
                    ('Reçu ce mois', fcfa(asInt(d['payments_month']))),
                  ],
                ),
                const SizedBox(height: 16),
                KpiGrid(
                  children: [
                    KpiCard(label: 'Recettes du jour', value: fcfa(asInt(d['revenue_today'])), icon: Icons.today),
                    KpiCard(label: 'Recettes du mois', value: fcfa(asInt(d['revenue_month'])), icon: Icons.trending_up),
                    KpiCard(
                      label: 'Avances reçues',
                      value: fcfa(asInt(d['advances_month'])),
                      icon: Icons.account_balance_wallet,
                      color: TmColors.warning,
                    ),
                    KpiCard(
                      label: 'Dette restante',
                      value: fcfa(asInt(d['debt_remaining'])),
                      icon: Icons.error_outline,
                      color: asInt(d['debt_remaining']) > 0 ? TmColors.onErrorContainer : TmColors.text,
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                const ServiceCard(),
                if (driver.currentVehicle != null)
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: declaredToday ? null : () => context.push('/driver/declare'),
                      icon: Icon(declaredToday ? Icons.check_circle : Icons.add_circle),
                      label: Text(declaredToday ? 'Recette du jour déclarée' : 'Déclarer ma recette du jour'),
                    ),
                  ),
                const SizedBox(height: 20),
                const SectionTitle('Historique récent'),
                if (recent.isEmpty)
                  const Panel(
                    child: Text('Aucun mouvement.', style: TextStyle(color: TmColors.textMuted)),
                  ),
                if (recent.isNotEmpty)
                  Panel(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                    child: Column(children: [for (final m in recent) _Movement(m.cast<String, dynamic>())]),
                  ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _Movement extends StatelessWidget {
  const _Movement(this.m);

  final Json m;

  @override
  Widget build(BuildContext context) {
    final kind = m['kind'] as String;
    final (icon, color, prefix) = switch (kind) {
      'payment' => (Icons.account_balance, TmColors.primary, '+'),
      'advance' => (Icons.request_quote, TmColors.warning, ''),
      _ => (Icons.payments, TmColors.primary, ''),
    };
    final tone = switch (m['status']) {
      'validated' || 'paid' || 'approved' => Tone.success,
      'declared' || 'requested' => Tone.info,
      'rejected' => Tone.error,
      _ => Tone.neutral,
    };
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Container(
        width: 38,
        height: 38,
        decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(8)),
        child: Icon(icon, color: color, size: 20),
      ),
      title: Text(m['label'] as String, style: const TextStyle(fontWeight: FontWeight.w600)),
      subtitle: Text([shortDate(m['date'] as String?), if (m['detail'] != null) m['detail']].join(' · ')),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(
            '$prefix${fcfa(asInt(m['amount']))}',
            style: TextStyle(
              fontWeight: FontWeight.w600,
              color: kind == 'payment' ? TmColors.primary : TmColors.text,
              fontFeatures: tabular,
            ),
          ),
          const SizedBox(height: 2),
          StatusBadge(m['status_label'] as String, tone: tone),
        ],
      ),
    );
  }
}
