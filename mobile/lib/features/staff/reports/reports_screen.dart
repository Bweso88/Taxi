import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/open_link.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../schedules/notifications_screen.dart';
import '../shell/staff_providers.dart';

const reportTypes = [
  ('daily_revenues', 'Recettes journalières', Icons.today),
  ('monthly_revenues', 'Recettes mensuelles', Icons.calendar_month),
  ('annual', 'Rapport annuel', Icons.date_range),
  ('expenses', 'Dépenses', Icons.receipt_long),
  ('repairs', 'Réparations et pièces', Icons.build),
  ('vehicle_profitability', 'Rentabilité par taxi', Icons.local_taxi),
  ('global_profitability', 'Rentabilité globale', Icons.insights),
  ('commissions', 'Commissions', Icons.groups),
  ('advances', 'Avances et prêts', Icons.request_quote),
  ('debts', 'Dettes des chauffeurs', Icons.account_balance_wallet),
  ('repayments', 'Remboursements', Icons.savings),
  ('driver_payments', 'Paiements aux chauffeurs', Icons.payments),
  ('business_debts', 'Dettes de l\'entreprise', Icons.account_balance),
  ('cash', 'Rapport de caisse', Icons.point_of_sale),
];

/// Rapports : synthèse du mois, graphiques, 12 rapports exportables en PDF et Excel.
class ReportsScreen extends ConsumerWidget {
  const ReportsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).value;
    final dashboard = ref.watch(dashboardProvider);
    final period = ref.watch(staffPeriodProvider);

    return Scaffold(
      appBar: TmHeader(
        subtitle: '${user?.role.label ?? ''} · Rapports',
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            const NotificationBell(),
            IconButton(
              tooltip: 'Paramètres',
              icon: const Icon(Icons.settings_outlined),
              onPressed: () => context.push('/staff/settings'),
            ),
          ],
        ),
      ),
      body: AsyncBody(
        value: dashboard,
        onRetry: () => ref.invalidate(dashboardProvider),
        builder: (data) {
          final k = asJson(data['kpis']);
          final charts = asJson(data['charts']);
          final weekly = (charts['weekly'] as List).cast<Map>();
          final monthly = (charts['monthly'] as List).cast<Map>();
          final ranking = (data['top_drivers'] as List).cast<Map>();
          final margin = asDouble(k['margin']);
          return RefreshIndicator(
            onRefresh: () => ref.refresh(dashboardProvider.future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [PeriodSwitcher(period: period, onChanged: ref.read(staffPeriodProvider.notifier).set)],
                ),
                HeroCard(
                  label: 'Résultat global',
                  value: fcfa(asInt(k['owner_result'])),
                  badge: periodLabel(period),
                  stats: [
                    ('Marge nette', margin == null ? '—' : '${margin.toStringAsFixed(1).replaceAll('.', ',')} %'),
                    ('Commissions', fcfa(asInt(k['commission_month']))),
                  ],
                ),
                const SizedBox(height: 16),
                Panel(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Recettes vs Dépenses', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                      const SizedBox(height: 4),
                      const ChartLegend(items: [('Rec.', TmColors.primary), ('Dép.', TmColors.error)]),
                      const SizedBox(height: 12),
                      GroupedBarChart(
                        labels: [for (final w in weekly) w['label'] as String],
                        first: [for (final w in weekly) asInt(w['revenue'])],
                        second: [for (final w in weekly) asInt(w['expenses'])],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                Panel(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Évolution sur 6 mois', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                      const SizedBox(height: 4),
                      const ChartLegend(items: [('Recettes', TmColors.primary), ('Dépenses', TmColors.error)]),
                      const SizedBox(height: 12),
                      GroupedBarChart(
                        labels: [for (final m in monthly) m['label'] as String],
                        first: [for (final m in monthly) asInt(m['revenue'])],
                        second: [for (final m in monthly) asInt(m['expenses'])],
                      ),
                    ],
                  ),
                ),
                if (ranking.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  const SectionTitle('Classement des chauffeurs'),
                  Panel(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    child: Column(
                      children: [
                        for (final (i, d) in ranking.indexed)
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            leading: CircleAvatar(
                              radius: 14,
                              backgroundColor: i == 0 ? TmColors.primary : TmColors.tint,
                              child: Text(
                                '${i + 1}',
                                style: TextStyle(fontSize: 12, color: i == 0 ? Colors.white : TmColors.primaryDark),
                              ),
                            ),
                            title: Text(d['name'] as String),
                            subtitle: Text('${d['days']} jours travaillés'),
                            trailing: MoneyText(asInt(d['revenue']), size: 14),
                          ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                Panel(
                  onTap: () => context.push('/staff/repairs'),
                  child: const Row(
                    children: [
                      Icon(Icons.build_circle_outlined, color: TmColors.primary, size: 32),
                      SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Analyse des réparations', style: TextStyle(fontWeight: FontWeight.w600)),
                            Text(
                              'Mécanique, électrique, pièces achetées, pièces rachetées',
                              style: TextStyle(fontSize: 12, color: TmColors.textMuted),
                            ),
                          ],
                        ),
                      ),
                      Icon(Icons.chevron_right),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                const SectionTitle('Rapports disponibles'),
                for (final (type, label, icon) in reportTypes)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      padding: const EdgeInsets.fromLTRB(14, 8, 8, 8),
                      onTap: () => _preview(context, ref, type, label, period),
                      child: Row(
                        children: [
                          Container(
                            width: 38,
                            height: 38,
                            decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(8)),
                            child: Icon(icon, color: TmColors.primary, size: 20),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
                                Text(
                                  type == 'annual' ? 'Année ${period.substring(0, 4)}' : periodLongLabel(period),
                                  style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                                ),
                              ],
                            ),
                          ),
                          _ExportButton(label: 'PDF', onTap: () => _export(context, ref, type, period, 'pdf')),
                          _ExportButton(label: 'Excel', onTap: () => _export(context, ref, type, period, 'xlsx')),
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

  void _export(BuildContext context, WidgetRef ref, String type, String period, String format) =>
      openSignedLink(context, () => ref.read(staffRepositoryProvider).reportLink(type, period, format));

  Future<void> _preview(BuildContext context, WidgetRef ref, String type, String label, String period) async {
    await showModalBottomSheet<void>(
      context: context,
      useRootNavigator: true,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheet) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.8,
        maxChildSize: 0.95,
        builder: (_, controller) => FutureBuilder<Json>(
          future: ref.read(staffRepositoryProvider).report(type, period),
          builder: (_, snap) {
            if (snap.hasError) return Center(child: Text(snap.error.toString()));
            if (!snap.hasData) return const Center(child: CircularProgressIndicator());
            return _ReportPreview(report: snap.data!, controller: controller);
          },
        ),
      ),
    );
  }
}

class _ExportButton extends StatelessWidget {
  const _ExportButton({required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return TextButton(
      style: TextButton.styleFrom(minimumSize: const Size(48, 40), padding: const EdgeInsets.symmetric(horizontal: 8)),
      onPressed: onTap,
      child: Text(label, style: const TextStyle(fontWeight: FontWeight.w700)),
    );
  }
}

class _ReportPreview extends StatelessWidget {
  const _ReportPreview({required this.report, required this.controller});

  final Json report;
  final ScrollController controller;

  String _cell(Object? v, String type) {
    if (v == null || v == '') return '—';
    return switch (type) {
      'money' => amount(asInt(v)),
      'number' => amount(asInt(v)),
      'percent' => '${asDouble(v)?.toStringAsFixed(1).replaceAll('.', ',')} %',
      'date' => fullDate(v.toString()),
      _ => v.toString(),
    };
  }

  @override
  Widget build(BuildContext context) {
    final columns = (report['columns'] as List).cast<Map>();
    final rows = (report['rows'] as List).cast<Map>();
    final totals = report['totals'] as Map?;
    DataCell cell(Map row, Map c, {bool bold = false}) {
      final v = row[c['key']];
      return DataCell(
        Text(
          v is String && c['type'] != 'text' && c['type'] != 'date' ? v : _cell(v, c['type'] as String),
          style: TextStyle(fontWeight: bold ? FontWeight.w700 : null, fontFeatures: tabular),
        ),
      );
    }

    return ListView(
      controller: controller,
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
      children: [
        Text(report['title'] as String, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
        Text(report['subtitle'] as String, style: const TextStyle(color: TmColors.textMuted)),
        const SizedBox(height: 12),
        if (rows.isEmpty) const EmptyState('Aucune donnée sur cette période.'),
        if (rows.isNotEmpty)
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: DataTable(
              headingRowColor: const WidgetStatePropertyAll(TmColors.tint),
              columnSpacing: 18,
              headingRowHeight: 40,
              dataRowMinHeight: 36,
              dataRowMaxHeight: 44,
              columns: [
                for (final c in columns)
                  DataColumn(
                    numeric: const {'money', 'number', 'percent'}.contains(c['type']),
                    label: Text(
                      c['label'] as String,
                      style: const TextStyle(fontWeight: FontWeight.w700, color: TmColors.primaryDark),
                    ),
                  ),
              ],
              rows: [
                for (final r in rows) DataRow(cells: [for (final c in columns) cell(r, c)]),
                if (totals != null) DataRow(cells: [for (final c in columns) cell(totals, c, bold: true)]),
              ],
            ),
          ),
      ],
    );
  }
}
