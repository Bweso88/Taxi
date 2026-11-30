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

typedef DriverSheet = ({Driver driver, Json financials, List<Json> history});

final driverSheetProvider = FutureProvider.autoDispose.family<DriverSheet, int>((ref, id) async {
  final repo = ref.watch(staffRepositoryProvider);
  final results = await Future.wait([repo.driver(id), repo.driverFinancials(id)]);
  final fin = results[1] as Json;
  return (
    driver: results[0] as Driver,
    financials: asJson(fin['data']),
    history: [for (final h in (fin['history'] as List? ?? const [])) asJson(h)],
  );
});

/// Fiche financière d'un chauffeur : cumuls, dettes, paiements et historique chronologique.
class DriverDetailScreen extends ConsumerWidget {
  const DriverDetailScreen({super.key, required this.driverId});

  final int driverId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sheet = ref.watch(driverSheetProvider(driverId));
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text(sheet.value?.driver.fullName ?? 'Chauffeur'),
        actions: [
          if (isAdmin)
            IconButton(
              tooltip: 'Modifier',
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => context.push('/staff/drivers/$driverId/edit'),
            ),
        ],
      ),
      body: AsyncBody(
        value: sheet,
        onRetry: () => ref.invalidate(driverSheetProvider(driverId)),
        builder: (s) => RefreshIndicator(
          onRefresh: () => ref.refresh(driverSheetProvider(driverId).future),
          child: _body(context, s, ref.watch(sessionProvider).value?.canOperate ?? false),
        ),
      ),
    );
  }

  Widget _body(BuildContext context, DriverSheet s, bool canOperate) {
    final d = s.driver;
    final f = s.financials;
    final debt = asInt(f['debt_remaining']);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        Panel(
          child: Column(
            children: [
              Row(
                children: [
                  InitialsAvatar(d.fullName, size: 52),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(d.fullName, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
                        Text(d.phone, style: const TextStyle(color: TmColors.textMuted)),
                      ],
                    ),
                  ),
                  StatusBadge(d.statusLabel, tone: d.status == 'active' ? Tone.success : Tone.neutral),
                ],
              ),
              const Divider(height: 24),
              InfoRow('Véhicule affecté', d.currentVehicle?.plateNumber ?? 'Aucun'),
              InfoRow('Taux de commission', '${d.rateLabel}${d.hasCustomRate ? '' : ' (par défaut)'}'),
              if (d.licenseNumber != null) InfoRow('Permis', d.licenseNumber!),
              if (d.licenseExpiresOn != null) InfoRow('Expiration du permis', fullDate(d.licenseExpiresOn)),
              if (d.hiredOn != null) InfoRow('Recruté le', fullDate(d.hiredOn)),
              if (d.paymentMethodLabel != null)
                InfoRow('Paiement', '${d.paymentMethodLabel} · ${d.paymentAccount ?? ''}'),
              InfoRow('Accès à l\'application', d.hasAccount ? 'Oui' : 'Non'),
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
                avatar: const Icon(Icons.request_quote_outlined, size: 18),
                label: const Text('Avance / prêt'),
                onPressed: () => context.push('/staff/transactions/new?type=advance&driver=${d.id}'),
              ),
              ActionChip(
                avatar: const Icon(Icons.savings_outlined, size: 18),
                label: const Text('Remboursement'),
                onPressed: () => context.push('/staff/transactions/new?type=repayment&driver=${d.id}'),
              ),
            ],
          ),
        ],
        const SizedBox(height: 16),
        const SectionTitle('Compte financier (cumul)'),
        Panel(
          child: Column(
            children: [
              InfoRow('Recettes générées', fcfa(asInt(f['revenue_total']))),
              InfoRow('Commission brute cumulée', fcfa(asInt(f['commission_total']))),
              InfoRow('Avances reçues', fcfa(asInt(f['advances_total']))),
              InfoRow('Prêts en cours', fcfa(asInt(f['loans_outstanding']))),
              InfoRow(
                'Remboursements effectués',
                fcfa(asInt(f['repayments_total']) + asInt(f['payroll_deductions_total'])),
              ),
              InfoRow('Dettes restantes', fcfa(debt), valueColor: debt > 0 ? TmColors.error : null, bold: true),
              const Divider(height: 16),
              InfoRow('Commission déjà payée', fcfa(asInt(f['commission_paid']))),
              InfoRow(
                'Solde restant à payer',
                fcfa(asInt(f['remaining_to_pay'])),
                bold: true,
                valueColor: TmColors.primary,
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        const SectionTitle('Historique des opérations'),
        if (s.history.isEmpty)
          const Panel(
            child: Text('Aucune opération.', style: TextStyle(color: TmColors.textMuted)),
          ),
        if (s.history.isNotEmpty)
          Panel(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            child: Column(children: [for (final h in s.history) _HistoryTile(h)]),
          ),
      ],
    );
  }
}

class _HistoryTile extends StatelessWidget {
  const _HistoryTile(this.item);

  final Json item;

  @override
  Widget build(BuildContext context) {
    final amount = asInt(item['amount']);
    final cancelled = item['status'] == 'cancelled';
    final kind = item['kind'] as String;
    final (icon, color) = switch (kind) {
      'payment' => (Icons.account_balance, TmColors.primary),
      'payroll' => (Icons.receipt_long, TmColors.primaryDark),
      _ => amount > 0 ? (Icons.call_made, TmColors.error) : (Icons.call_received, TmColors.primary),
    };
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(icon, color: color),
      title: Text(item['label'] as String, style: TextStyle(decoration: cancelled ? TextDecoration.lineThrough : null)),
      subtitle: Text(
        [fullDate(item['date'] as String?), if (item['description'] != null) item['description']].join(' · '),
      ),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(
            fcfa(amount.abs()),
            style: TextStyle(
              fontWeight: FontWeight.w600,
              color: cancelled ? TmColors.textMuted : color,
              fontFeatures: tabular,
            ),
          ),
          if (item['status'] == 'requested')
            const Text('En attente', style: TextStyle(fontSize: 11, color: TmColors.warning)),
          if (cancelled) const Text('Annulée', style: TextStyle(fontSize: 11, color: TmColors.textMuted)),
        ],
      ),
    );
  }
}
