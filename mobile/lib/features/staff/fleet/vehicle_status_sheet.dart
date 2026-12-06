import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';
import 'vehicle_detail_screen.dart';

const vehicleStatuses = {
  'active': 'En activité',
  'broken': 'En panne',
  'maintenance': 'En maintenance',
  'immobilized': 'Immobilisé',
  'sold': 'Vendu',
};

/// Change l'état d'un taxi (panne, maintenance, remise en service…). Renvoie true si modifié.
Future<bool> showVehicleStatusSheet(BuildContext context, WidgetRef ref, Vehicle v) async {
  final isAdmin = ref.read(sessionProvider).value?.isAdmin ?? false;
  final reason = TextEditingController();
  final selected = await showModalBottomSheet<String>(
    context: context,
    useRootNavigator: true,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (sheet) => Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.viewInsetsOf(sheet).bottom + 16),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('État de ${v.plateNumber}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
            Text('Actuellement : ${v.statusLabel}', style: const TextStyle(color: TmColors.textMuted)),
            const SizedBox(height: 4),
            const Text(
              "Panne, maintenance et immobilisation comptent comme jours d'immobilisation ; « En activité » les arrête.",
              style: TextStyle(color: TmColors.textMuted, fontSize: 13),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: reason,
              decoration: const InputDecoration(labelText: 'Motif (facultatif)'),
            ),
            const SizedBox(height: 8),
            for (final e in vehicleStatuses.entries)
              if (e.key != v.status && (e.key != 'sold' || isAdmin))
                ListTile(
                  leading: Icon(
                    e.key == 'active' ? Icons.check_circle : Icons.build_circle_outlined,
                    color: e.key == 'active' ? TmColors.primary : TmColors.warning,
                  ),
                  title: Text(
                    e.key == 'active' ? 'En activité (remettre en service)' : e.value,
                    style: TextStyle(fontWeight: e.key == 'active' ? FontWeight.w600 : null),
                  ),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.pop(sheet, e.key),
                ),
          ],
        ),
      ),
    ),
  );
  if (selected == null || !context.mounted) return false;
  return setVehicleStatus(context, ref, v, selected, reason: reason.text.trim().isEmpty ? null : reason.text.trim());
}

/// Enregistre le nouvel état et rafraîchit les écrans concernés.
Future<bool> setVehicleStatus(BuildContext context, WidgetRef ref, Vehicle v, String status, {String? reason}) async {
  try {
    await ref.read(staffRepositoryProvider).changeVehicleStatus(v.id, status, reason: reason);
    ref.invalidate(vehicleSheetProvider(v.id));
    refreshFinancialData(ref);
    if (context.mounted) {
      showSuccess(
        context,
        status == 'active' ? '${v.plateNumber} remis en service' : 'État mis à jour : ${vehicleStatuses[status]}',
      );
    }
    return true;
  } catch (e) {
    if (context.mounted) showError(context, e);
    return false;
  }
}

/// Choix d'un taxi puis de son nouvel état (depuis « Opération »).
Future<void> pickVehicleAndChangeStatus(BuildContext context, WidgetRef ref) async {
  final vehicles = (await ref.read(vehiclesProvider.future)).where((v) => v.status != 'sold').toList();
  if (!context.mounted) return;
  final chosen = await showModalBottomSheet<Vehicle>(
    context: context,
    useRootNavigator: true,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (sheet) => SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: Text('Quel taxi ?', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
          ),
          Flexible(
            child: ListView(
              shrinkWrap: true,
              children: [
                for (final v in vehicles)
                  ListTile(
                    title: PlateText(v.plateNumber),
                    subtitle: Text(v.label),
                    trailing: StatusBadge(v.statusLabel, tone: v.status == 'active' ? Tone.success : Tone.error),
                    onTap: () => Navigator.pop(sheet, v),
                  ),
              ],
            ),
          ),
        ],
      ),
    ),
  );
  if (chosen != null && context.mounted) await showVehicleStatusSheet(context, ref, chosen);
}
