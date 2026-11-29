import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format/formatters.dart';
import '../../core/theme/tm_colors.dart';
import '../../core/widgets/open_link.dart';
import '../../core/widgets/ui.dart';
import '../shared/driver_repository.dart';
import '../shared/models.dart';
import 'driver_header.dart';
import 'driver_providers.dart';

/// « Mes finances » : fiche de paie du mois, avances et dettes, paiements reçus.
class MyFinancesScreen extends ConsumerWidget {
  const MyFinancesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final finances = ref.watch(myFinancesProvider);
    final period = ref.watch(driverPeriodProvider);

    return Scaffold(
      appBar: const DriverHeader(),
      body: AsyncBody(
        value: finances,
        onRetry: () => ref.invalidate(myFinancesProvider),
        builder: (f) {
          final p = asJson(f['payroll']);
          final details = asJson(p['details']);
          final validated = p['validated'] == true;
          final debts = mapList(f['debts'], DriverTransaction.fromJson);
          final requests = mapList(unwrapList(f['requests']), DriverTransaction.fromJson);
          final payments = mapList(unwrapList(f['payments']), Payment.fromJson);
          final rate = asDouble(f['commission_rate']) ?? 25;
          final unremitted = asInt(details['unremitted']);

          return RefreshIndicator(
            onRefresh: () => ref.refresh(myFinancesProvider.future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [PeriodSwitcher(period: period, onChanged: ref.read(driverPeriodProvider.notifier).set)],
                ),
                Panel(
                  child: Column(
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              'Ma fiche de paie · ${periodLabel(period)}',
                              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
                            ),
                          ),
                          StatusBadge('${rate.toStringAsFixed(rate % 1 == 0 ? 0 : 1)} % comm.', tone: Tone.success),
                        ],
                      ),
                      const SizedBox(height: 8),
                      InfoRow('Recettes du mois', fcfa(asInt(p['gross_revenue']))),
                      InfoRow('Commission brute', fcfa(asInt(p['commission']))),
                      InfoRow('Avances & dettes à déduire', fcfa(-asInt(p['deductions'])), valueColor: TmColors.error),
                      if (!validated && unremitted > 0) InfoRow('dont recettes non remises', fcfa(unremitted)),
                      if (validated) InfoRow('Déjà payé', fcfa(-asInt(p['paid'])), valueColor: TmColors.error),
                      const Divider(height: 16),
                      InfoRow(
                        validated ? 'Net à recevoir' : 'Net estimé à recevoir',
                        fcfa(asInt(p['remaining'])),
                        bold: true,
                        valueColor: TmColors.primary,
                      ),
                      if (asInt(p['carried_debt']) > 0)
                        InfoRow(
                          'Dette reportée au mois suivant',
                          fcfa(asInt(p['carried_debt'])),
                          valueColor: TmColors.error,
                        ),
                      if (!validated)
                        const Padding(
                          padding: EdgeInsets.only(top: 8),
                          child: Text(
                            'Estimation sur les recettes validées. Le montant définitif est arrêté par le propriétaire en fin de mois.',
                            style: TextStyle(fontSize: 12, color: TmColors.textMuted),
                          ),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: 20),
                SectionTitle(
                  'Avances et dettes',
                  trailing: Text(
                    'Reste : ${fcfa(asInt(f['debt_remaining']))}',
                    style: const TextStyle(color: TmColors.error, fontWeight: FontWeight.w600),
                  ),
                ),
                for (final t in requests)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: AlertBanner(
                      title: 'Demande · ${t.typeLabel} · ${fcfa(t.amount)}',
                      detail: '${shortDate(t.date)}${t.reason != null ? ' · ${t.reason}' : ''}',
                      trailing: t.statusLabel,
                      tone: t.status == 'rejected' ? Tone.error : Tone.info,
                    ),
                  ),
                if (debts.isEmpty)
                  const Panel(
                    child: Text('Aucune avance ni dette.', style: TextStyle(color: TmColors.textMuted)),
                  ),
                for (final t in debts)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(t.typeLabel, style: const TextStyle(fontWeight: FontWeight.w600)),
                              ),
                              StatusBadge(
                                (t.remaining ?? 0) == 0 ? 'Soldé' : 'En cours',
                                tone: (t.remaining ?? 0) == 0 ? Tone.success : Tone.warning,
                              ),
                            ],
                          ),
                          Text(
                            '${shortDate(t.date)} · Initial : ${fcfa(t.amount)}${t.reason != null ? ' · ${t.reason}' : ''}',
                            style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                          ),
                          if ((t.remaining ?? 0) > 0) ...[
                            const SizedBox(height: 6),
                            Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    'Remboursé : ${fcfa(t.repaid ?? 0)}',
                                    style: const TextStyle(fontSize: 13),
                                  ),
                                ),
                                Text(
                                  'Reste : ${fcfa(t.remaining ?? 0)}',
                                  style: const TextStyle(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w600,
                                    color: TmColors.error,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 6),
                            ClipRRect(
                              borderRadius: BorderRadius.circular(999),
                              child: LinearProgressIndicator(
                                value: t.amount == 0 ? 0 : (t.repaid ?? 0) / t.amount,
                                minHeight: 6,
                                color: TmColors.primary,
                                backgroundColor: TmColors.background,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  onPressed: () => context.push('/driver/advance'),
                  icon: const Icon(Icons.request_quote_outlined),
                  label: const Text('Demander une avance'),
                ),
                const SizedBox(height: 20),
                const SectionTitle('Paiements reçus'),
                if (payments.isEmpty)
                  const Panel(
                    child: Text('Aucun paiement.', style: TextStyle(color: TmColors.textMuted)),
                  ),
                for (final pay in payments)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Paiement ${pay.period != null ? periodLongLabel(pay.period!).toLowerCase() : ''}',
                                  style: const TextStyle(fontWeight: FontWeight.w600),
                                ),
                                Text(
                                  '${fullDate(pay.paidOn)} · ${pay.methodLabel}',
                                  style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                                ),
                              ],
                            ),
                          ),
                          MoneyText(pay.amount, signed: true, color: TmColors.primary, size: 14),
                          TextButton(
                            onPressed: () =>
                                openSignedLink(context, () => ref.read(driverRepositoryProvider).receiptLink(pay.id)),
                            child: const Text('Reçu'),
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
