import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';
import 'fleet_screen.dart';

typedef VehicleSheet = ({Vehicle vehicle, Json financials, Json history, List<MaintenanceRecord> maintenance});

final vehicleSheetProvider = FutureProvider.autoDispose.family<VehicleSheet, int>((ref, id) async {
  final repo = ref.watch(staffRepositoryProvider);
  final period = ref.watch(staffPeriodProvider);
  final results = await Future.wait([
    repo.vehicle(id),
    repo.vehicleFinancials(id, period),
    repo.vehicleHistory(id),
    repo.maintenance(id),
  ]);
  return (
    vehicle: results[0] as Vehicle,
    financials: results[1] as Json,
    history: results[2] as Json,
    maintenance: results[3] as List<MaintenanceRecord>,
  );
});

/// Fiche détaillée d'un taxi : état financier de la période, actions, historique.
class VehicleDetailScreen extends ConsumerWidget {
  const VehicleDetailScreen({super.key, required this.vehicleId});

  final int vehicleId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sheet = ref.watch(vehicleSheetProvider(vehicleId));
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text(sheet.value?.vehicle.plateNumber ?? 'Véhicule'),
        actions: [
          if (isAdmin)
            IconButton(
              tooltip: 'Modifier',
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => context.push('/staff/vehicles/$vehicleId/edit'),
            ),
        ],
      ),
      body: AsyncBody(
        value: sheet,
        onRetry: () => ref.invalidate(vehicleSheetProvider(vehicleId)),
        builder: (s) => RefreshIndicator(
          onRefresh: () => ref.refresh(vehicleSheetProvider(vehicleId).future),
          child: _Body(sheet: s, isAdmin: isAdmin, canOperate: ref.watch(sessionProvider).value?.canOperate ?? false),
        ),
      ),
    );
  }
}

class _Body extends ConsumerWidget {
  const _Body({required this.sheet, required this.isAdmin, required this.canOperate});

  final VehicleSheet sheet;
  final bool isAdmin;
  final bool canOperate;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final v = sheet.vehicle;
    final f = sheet.financials;
    final byGroup = asJson(f['expenses_by_group']);
    final expensesTotal = asInt(f['expenses']);
    final assignments = unwrapList(sheet.history['assignments']);
    final downtimes = unwrapList(sheet.history['downtimes']);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        Panel(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        PlateText(v.plateNumber, size: 18),
                        Text(
                          '${v.label}${v.year != null ? ' · ${v.year}' : ''}',
                          style: const TextStyle(color: TmColors.textMuted),
                        ),
                      ],
                    ),
                  ),
                  StatusBadge(v.statusLabel, tone: vehicleTone(v)),
                ],
              ),
              const Divider(height: 24),
              InfoRow('Chauffeur actuel', v.currentDriver?.label ?? 'Non affecté'),
              InfoRow('Kilométrage', '${amount(v.mileage)} km'),
              InfoRow('Carburant', v.fuelTypeLabel),
              if (v.purchasePrice != null) InfoRow("Prix d'achat", fcfa(v.purchasePrice!)),
              if (v.acquiredOn != null) InfoRow('Acquis le', fullDate(v.acquiredOn)),
              if (v.notes != null && v.notes!.isNotEmpty) InfoRow('Observations', v.notes!),
            ],
          ),
        ),
        if (canOperate) ...[
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              ActionChip(
                avatar: const Icon(Icons.payments_outlined, size: 18),
                label: const Text('Recette'),
                onPressed: () => context.push('/staff/revenues/new?vehicle=${v.id}'),
              ),
              ActionChip(
                avatar: const Icon(Icons.receipt_long_outlined, size: 18),
                label: const Text('Dépense'),
                onPressed: () => context.push('/staff/expenses/new?vehicle=${v.id}'),
              ),
              ActionChip(
                avatar: const Icon(Icons.build_outlined, size: 18),
                label: const Text('Maintenance'),
                onPressed: () => context.push('/staff/maintenance/new?vehicle=${v.id}'),
              ),
              ActionChip(
                avatar: const Icon(Icons.swap_horiz, size: 18),
                label: const Text('Statut'),
                onPressed: () => _changeStatus(context, ref, v),
              ),
              if (isAdmin && v.status != 'sold')
                ActionChip(
                  avatar: const Icon(Icons.person_add_alt, size: 18),
                  label: const Text('Affecter un chauffeur'),
                  onPressed: () => _assign(context, ref, v),
                ),
            ],
          ),
        ],
        const SizedBox(height: 16),
        SectionTitle(
          'État financier',
          trailing: PeriodSwitcher(
            period: ref.watch(staffPeriodProvider),
            onChanged: ref.read(staffPeriodProvider.notifier).set,
          ),
        ),
        Panel(
          child: Column(
            children: [
              InfoRow('Total des recettes', fcfa(asInt(f['revenue']))),
              InfoRow('Part du chauffeur', fcfa(asInt(f['commission']))),
              InfoRow('Part du propriétaire', fcfa(asInt(f['owner_share']))),
              InfoRow('Total des dépenses', fcfa(-asInt(f['expenses'])), valueColor: TmColors.error),
              const Divider(height: 16),
              InfoRow(
                'Résultat net',
                fcfa(asInt(f['owner_result'])),
                bold: true,
                valueColor: asInt(f['owner_result']) >= 0 ? TmColors.primary : TmColors.error,
              ),
              const Divider(height: 16),
              InfoRow('Montants remis', fcfa(asInt(f['remitted']))),
              InfoRow(
                'Restant à remettre',
                fcfa(asInt(f['outstanding'])),
                valueColor: asInt(f['outstanding']) > 0 ? TmColors.warning : null,
              ),
              InfoRow('Jours travaillés', '${f['worked_days']}'),
              InfoRow("Jours d'immobilisation", '${f['downtime_days']}'),
            ],
          ),
        ),
        if (byGroup.isNotEmpty) ...[
          const SizedBox(height: 16),
          const SectionTitle('Répartition des dépenses'),
          Panel(
            child: Column(
              children: [
                for (final e in byGroup.entries)
                  ShareBar(
                    label: _groupLabel(e.key),
                    value: asInt(e.value),
                    total: expensesTotal,
                    color: TmColors.error,
                  ),
              ],
            ),
          ),
        ],
        const SizedBox(height: 16),
        const SectionTitle('Maintenance'),
        if (sheet.maintenance.isEmpty)
          const Panel(
            child: Text('Aucune intervention enregistrée.', style: TextStyle(color: TmColors.textMuted)),
          ),
        for (final m in sheet.maintenance.take(10))
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Panel(
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${m.typeLabel} · ${m.description}', style: const TextStyle(fontWeight: FontWeight.w600)),
                        if (m.partName != null || m.systemLabel != null)
                          Text(
                            [
                              ?m.systemLabel,
                              if (m.partName != null) '${m.partName}${m.quantity > 1 ? ' × ${m.quantity}' : ''}',
                            ].join(' · '),
                            style: const TextStyle(fontSize: 13),
                          ),
                        Text(
                          [
                            fullDate(m.performedOn),
                            if (m.mileage != null) '${amount(m.mileage!)} km',
                            if (m.nextDueMileage != null) 'prochaine à ${amount(m.nextDueMileage!)} km',
                            if (m.nextDueOn != null) 'échéance ${fullDate(m.nextDueOn)}',
                          ].join(' · '),
                          style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                        ),
                      ],
                    ),
                  ),
                  if (m.cost != null) MoneyText(-m.cost!, color: TmColors.error, size: 14),
                ],
              ),
            ),
          ),
        const SizedBox(height: 16),
        const SectionTitle('Historique des affectations'),
        Panel(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Column(
            children: [
              if (assignments.isEmpty) const Padding(padding: EdgeInsets.all(8), child: Text('Aucune affectation.')),
              for (final a in assignments.cast<Map>())
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(a['is_current'] == true ? Icons.person : Icons.history, color: TmColors.primary),
                  title: Text((a['driver'] as Map)['name']?.toString() ?? ''),
                  subtitle: Text(
                    'Du ${fullDate(a['starts_on'] as String?)}${a['ends_on'] != null ? ' au ${fullDate(a['ends_on'] as String?)}' : ' · en cours'}',
                  ),
                ),
            ],
          ),
        ),
        if (downtimes.isNotEmpty) ...[
          const SizedBox(height: 16),
          const SectionTitle("Périodes d'immobilisation"),
          Panel(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Column(
              children: [
                for (final d in downtimes.cast<Map>())
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.build_circle_outlined, color: TmColors.warning),
                    title: Text(d['reason'] as String),
                    subtitle: Text(
                      'Du ${fullDate(d['starts_on'] as String?)}${d['ends_on'] != null ? ' au ${fullDate(d['ends_on'] as String?)}' : ' · en cours'}',
                    ),
                  ),
              ],
            ),
          ),
        ],
      ],
    );
  }

  String _groupLabel(String g) =>
      const {
        'fuel': 'Carburant',
        'maintenance': 'Entretien',
        'repair': 'Réparations',
        'daily': 'Charges quotidiennes',
        'administrative': 'Charges administratives',
        'general': 'Frais généraux',
      }[g] ??
      g;

  Future<void> _changeStatus(BuildContext context, WidgetRef ref, Vehicle v) async {
    const statuses = {
      'active': 'En activité',
      'broken': 'En panne',
      'maintenance': 'En maintenance',
      'immobilized': 'Immobilisé',
      'sold': 'Vendu',
    };
    final reason = TextEditingController();
    final selected = await showModalBottomSheet<String>(
      context: context,
      useRootNavigator: true,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (sheet) => Padding(
        padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.viewInsetsOf(sheet).bottom + 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Changer le statut', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
            const SizedBox(height: 4),
            const Text(
              "Panne, maintenance et immobilisation ouvrent une période d'immobilisation ; le retour en activité la clôture.",
              style: TextStyle(color: TmColors.textMuted, fontSize: 13),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: reason,
              decoration: const InputDecoration(labelText: 'Motif (facultatif)'),
            ),
            const SizedBox(height: 8),
            for (final e in statuses.entries)
              if (e.key != v.status && (e.key != 'sold' || isAdmin))
                ListTile(
                  title: Text(e.value),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.pop(sheet, e.key),
                ),
          ],
        ),
      ),
    );
    if (selected == null || !context.mounted) return;
    try {
      await ref
          .read(staffRepositoryProvider)
          .changeVehicleStatus(v.id, selected, reason: reason.text.trim().isEmpty ? null : reason.text.trim());
      ref.invalidate(vehicleSheetProvider(v.id));
      refreshFinancialData(ref);
      if (context.mounted) showSuccess(context, 'Statut mis à jour');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }

  Future<void> _assign(BuildContext context, WidgetRef ref, Vehicle v) async {
    final drivers = await ref.read(driversProvider.future);
    if (!context.mounted) return;
    final candidates = drivers.where((d) => d.status == 'active' && d.id != v.currentDriver?.id).toList();
    var start = DateTime.now();
    final chosen = await showModalBottomSheet<Driver>(
      context: context,
      useRootNavigator: true,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (sheet) => StatefulBuilder(
        builder: (sheet, setSheet) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'Affecter un chauffeur à ${v.plateNumber}',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
                ),
                const SizedBox(height: 4),
                const Text(
                  "L'affectation en cours sera clôturée la veille : l'historique est conservé.",
                  style: TextStyle(color: TmColors.textMuted, fontSize: 13),
                ),
                const SizedBox(height: 12),
                DateField(label: 'À partir du', value: start, onChanged: (d) => setSheet(() => start = d)),
                const SizedBox(height: 8),
                if (candidates.isEmpty)
                  const Padding(padding: EdgeInsets.all(16), child: Text('Aucun chauffeur actif disponible.')),
                Flexible(
                  child: ListView(
                    shrinkWrap: true,
                    children: [
                      for (final d in candidates)
                        ListTile(
                          leading: InitialsAvatar(d.fullName, size: 36),
                          title: Text(d.fullName),
                          subtitle: Text(
                            d.currentVehicle != null
                                ? 'Actuellement sur ${d.currentVehicle!.plateNumber}'
                                : 'Sans véhicule',
                          ),
                          onTap: () => Navigator.pop(sheet, d),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    if (chosen == null || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).assignDriver(v.id, chosen.id, isoDate(start));
      ref.invalidate(vehicleSheetProvider(v.id));
      refreshFinancialData(ref);
      if (context.mounted) showSuccess(context, '${chosen.fullName} affecté à ${v.plateNumber}');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}
