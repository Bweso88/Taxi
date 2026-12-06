import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/theme/tm_colors.dart';
import '../fleet/vehicle_status_sheet.dart';

/// Feuille « Nouvelle opération » : accès rapide aux saisies du quotidien.
Future<void> showNewOperationSheet(BuildContext context, WidgetRef ref, {required bool isAdmin}) {
  return showModalBottomSheet<void>(
    context: context,
    useRootNavigator: true,
    showDragHandle: true,
    isScrollControlled: true,
    backgroundColor: TmColors.surface,
    builder: (sheet) {
      void go(String location) {
        Navigator.pop(sheet);
        context.push(location);
      }

      return SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(8, 0, 8, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Padding(
                padding: EdgeInsets.fromLTRB(16, 0, 16, 8),
                child: Text('Nouvelle opération', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
              ),
              _tile(
                Icons.payments_outlined,
                'Remise d\'enveloppes',
                'Recettes de la semaine (ou d\'une journée)',
                () => go('/staff/revenues/new'),
              ),
              _tile(
                Icons.receipt_long_outlined,
                'Dépense',
                'Carburant, entretien, charges…',
                () => go('/staff/expenses/new'),
              ),
              _tile(
                Icons.request_quote_outlined,
                'Avance ou prêt',
                isAdmin ? 'Créance sur un chauffeur' : 'Soumis à la validation du propriétaire',
                () => go('/staff/transactions/new?type=advance'),
              ),
              _tile(
                Icons.savings_outlined,
                'Remboursement',
                'Argent rendu par un chauffeur',
                () => go('/staff/transactions/new?type=repayment'),
              ),
              _tile(
                Icons.build_outlined,
                'Maintenance',
                'Vidange, réparation, pneus…',
                () => go('/staff/maintenance/new'),
              ),
              _tile(Icons.swap_horiz, 'État d\'un taxi', 'En panne, en maintenance, remettre en service…', () {
                Navigator.pop(sheet);
                pickVehicleAndChangeStatus(context, ref);
              }),
            ],
          ),
        ),
      );
    },
  );
}

Widget _tile(IconData icon, String title, String subtitle, VoidCallback onTap) => ListTile(
  leading: Container(
    width: 40,
    height: 40,
    decoration: BoxDecoration(color: TmColors.tint, borderRadius: BorderRadius.circular(8)),
    child: Icon(icon, color: TmColors.primary),
  ),
  title: Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
  subtitle: Text(subtitle),
  trailing: const Icon(Icons.chevron_right),
  onTap: onTap,
);
