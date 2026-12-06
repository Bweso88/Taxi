import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../operations/new_operation_sheet.dart';
import '../schedules/notifications_screen.dart';
import '../schedules/schedule_providers.dart';
import '../shell/staff_providers.dart';

/// Tableau de bord : résultat net, indicateurs, recettes 7 jours, alertes, top taxis.
class DashboardScreen extends ConsumerWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).value;
    final dashboard = ref.watch(dashboardProvider);

    return Scaffold(
      appBar: TmHeader(
        subtitle: '${user?.role.label ?? ''} · Tableau de bord',
        trailing: const NotificationBell(),
        action: (user?.canOperate ?? false)
            ? HeaderButton(
                label: 'Opération',
                onPressed: () => showNewOperationSheet(context, ref, isAdmin: user?.isAdmin ?? false),
              )
            : null,
      ),
      body: AsyncBody(
        value: dashboard,
        onRetry: () => ref.invalidate(dashboardProvider),
        builder: (data) => RefreshIndicator(
          onRefresh: () {
            ref.invalidate(unreadNotificationsProvider);
            return ref.refresh(dashboardProvider.future);
          },
          child: _DashboardBody(data: data),
        ),
      ),
    );
  }
}

class _DashboardBody extends ConsumerWidget {
  const _DashboardBody({required this.data});

  final Json data;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final k = asJson(data['kpis']);
    final charts = asJson(data['charts']);
    final week = asJson(charts['revenue_7_days']);
    final points = (week['points'] as List).cast<Map>();
    final change = asDouble(week['change']);
    final alerts = mapList(data['alerts'], Alert.fromJson);
    final top = (data['top_vehicles'] as List).cast<Map>().take(3).toList();
    final period = data['period'] as String;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.end,
          children: [PeriodSwitcher(period: period, onChanged: ref.read(staffPeriodProvider.notifier).set)],
        ),
        HeroCard(
          label: 'Résultat net propriétaire',
          value: fcfa(asInt(k['owner_result'])),
          badge: periodLabel(period),
          stats: [
            ('Recettes mois', fcfa(asInt(k['revenue_month']))),
            ('Dépenses mois', fcfa(asInt(k['expenses_month']))),
          ],
        ),
        const SizedBox(height: 16),
        KpiGrid(
          children: [
            KpiCard(
              label: 'Recettes jour',
              value: fcfa(asInt(k['revenue_today'])),
              icon: Icons.today,
              onTap: () => context.push('/staff/revenues'),
            ),
            KpiCard(
              label: 'Taxis actifs',
              value: '${k['vehicles_active']} / ${k['vehicles_total']}',
              icon: Icons.local_taxi,
              color: TmColors.primary,
              onTap: () {
                ref.read(fleetFilterProvider.notifier).set('active');
                context.go('/staff/fleet');
              },
            ),
            KpiCard(
              label: 'Dettes chauffeurs',
              value: fcfa(asInt(k['debts_total'])),
              icon: Icons.account_balance_wallet,
              color: TmColors.onErrorContainer,
              onTap: () => context.go('/staff/finances'),
            ),
            KpiCard(
              label: 'Immobilisés',
              value: '${k['vehicles_down']} taxi${asInt(k['vehicles_down']) > 1 ? 's' : ''}',
              icon: Icons.build,
              color: TmColors.warning,
              onTap: () {
                ref.read(fleetFilterProvider.notifier).set('down');
                context.go('/staff/fleet');
              },
            ),
            KpiCard(
              label: 'Dettes entreprise',
              value: fcfa(asInt(k['business_debts_total'])),
              icon: Icons.account_balance_outlined,
              color: asInt(k['business_debts_total']) > 0 ? TmColors.onErrorContainer : TmColors.text,
              onTap: () => context.go('/staff/finances'),
            ),
            KpiCard(
              label: 'Échéances du mois',
              value: fcfa(asInt(k['business_debts_due_month'])),
              icon: Icons.event_outlined,
              color: asInt(k['business_debts_due_month']) > 0 ? TmColors.warning : TmColors.text,
            ),
            KpiCard(
              label: 'Commissions du mois',
              value: fcfa(asInt(k['commission_month'])),
              icon: Icons.groups_outlined,
            ),
            KpiCard(
              label: 'Reste à encaisser',
              value: fcfa(asInt(k['outstanding_revenue'])),
              icon: Icons.hourglass_bottom,
              color: asInt(k['outstanding_revenue']) > 0 ? TmColors.warning : TmColors.text,
              onTap: () => context.push('/staff/revenues?status=outstanding'),
            ),
          ],
        ),
        const SizedBox(height: 16),
        Panel(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Expanded(
                    child: Text('Recettes · 7 jours', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                  ),
                  if (change != null)
                    Text(
                      '${change >= 0 ? '+' : ''}${change.toStringAsFixed(1).replaceAll('.', ',')} %',
                      style: TextStyle(
                        fontWeight: FontWeight.w600,
                        color: change >= 0 ? TmColors.primary : TmColors.error,
                      ),
                    ),
                ],
              ),
              Text(fcfa(asInt(week['total'])), style: const TextStyle(color: TmColors.textMuted, fontSize: 13)),
              const SizedBox(height: 12),
              AreaLineChart(
                values: [for (final p in points) asInt(p['value'])],
                labels: [for (final p in points) p['label'] as String],
              ),
            ],
          ),
        ),
        const SizedBox(height: 20),
        SectionTitle(
          'Alertes prioritaires',
          trailing: alerts.isEmpty
              ? const StatusBadge('Aucune', tone: Tone.success)
              : TextButton.icon(
                  onPressed: () => _dismiss(context, ref, alerts.map((a) => a.key).toList()),
                  icon: const Icon(Icons.clear_all, size: 18),
                  label: const Text('Tout effacer'),
                ),
        ),
        if (alerts.isNotEmpty)
          const Padding(
            padding: EdgeInsets.only(bottom: 8),
            child: Text(
              'Glissez une alerte sur le côté pour la masquer. Elle revient si la situation change.',
              style: TextStyle(fontSize: 12, color: TmColors.textMuted),
            ),
          ),
        if (alerts.isEmpty)
          Panel(
            child: Row(
              children: [
                const Expanded(
                  child: Text('Tout est en ordre.', style: TextStyle(color: TmColors.textMuted)),
                ),
                if (asInt(data['alerts_hidden']) > 0)
                  TextButton(
                    onPressed: () => _restore(context, ref),
                    child: Text('Réafficher (${asInt(data['alerts_hidden'])})'),
                  ),
              ],
            ),
          ),
        for (final a in alerts)
          Dismissible(
            key: ValueKey('alert-${a.key}-${a.title}'),
            onDismissed: (_) => _dismiss(context, ref, [a.key]),
            child: Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: AlertBanner(
                title: a.title,
                detail: a.detail,
                trailing: a.amount == null ? null : fcfa(a.amount!),
                tone: switch (a.severity) {
                  'critical' => Tone.error,
                  'warning' => Tone.warning,
                  _ => Tone.info,
                },
                onTap: () => _openAlert(context, a),
              ),
            ),
          ),
        const SizedBox(height: 12),
        const SectionTitle('Top taxis du mois'),
        for (final v in top)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Panel(
              onTap: () => context.push('/staff/vehicles/${v['id']}'),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        PlateText(v['plate_number'] as String),
                        const SizedBox(height: 2),
                        Text(
                          'Recettes : ${fcfa(asInt(v['revenue']))}',
                          style: const TextStyle(color: TmColors.textMuted, fontSize: 13),
                        ),
                      ],
                    ),
                  ),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      MoneyText(
                        asInt(v['owner_result']),
                        signed: true,
                        color: asInt(v['owner_result']) >= 0 ? TmColors.primary : TmColors.error,
                      ),
                      const SizedBox(height: 4),
                      StatusBadge(
                        v['status_label'] as String,
                        tone: v['status'] == 'active' ? Tone.success : Tone.warning,
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }

  /// Masque des alertes (les données ne sont pas effacées).
  Future<void> _dismiss(BuildContext context, WidgetRef ref, List<String> keys) async {
    try {
      await ref.read(staffRepositoryProvider).dismissAlerts(keys);
      ref.invalidate(dashboardProvider);
      if (context.mounted) showSuccess(context, keys.length > 1 ? 'Alertes masquées' : 'Alerte masquée');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }

  Future<void> _restore(BuildContext context, WidgetRef ref) async {
    try {
      await ref.read(staffRepositoryProvider).restoreAlerts();
      ref.invalidate(dashboardProvider);
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }

  void _openAlert(BuildContext context, Alert a) {
    switch (a.type) {
      case 'unremitted':
        context.push('/staff/revenues?status=outstanding');
      case 'revenues_to_validate':
        context.push('/staff/revenues?status=declared');
      case 'advance_requests' ||
          'commissions_to_validate' ||
          'expenses_to_approve' ||
          'debt_installment_due' ||
          'debt_installment_overdue':
        context.go('/staff/finances');
      default:
        if (a.vehicleId != null) context.push('/staff/vehicles/${a.vehicleId}');
        if (a.driverId != null) context.push('/staff/drivers/${a.driverId}');
    }
  }
}
