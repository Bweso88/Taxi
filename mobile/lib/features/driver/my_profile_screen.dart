import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/format/formatters.dart';
import '../../core/theme/tm_colors.dart';
import '../../core/widgets/ui.dart';
import '../auth/application/session_controller.dart';
import 'driver_header.dart';
import 'driver_providers.dart';

/// « Mon profil » : identité, véhicule affecté, compte de paiement, contact, déconnexion.
class MyProfileScreen extends ConsumerWidget {
  const MyProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).value;
    final driver = user?.driver;
    final vehicle = ref.watch(myVehicleProvider);

    return Scaffold(
      appBar: const DriverHeader(),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Panel(
            child: Column(
              children: [
                InitialsAvatar(driver?.fullName ?? user?.name ?? '', size: 72),
                const SizedBox(height: 10),
                Text(
                  driver?.fullName ?? user?.name ?? '',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
                ),
                Text(driver?.phone ?? user?.phone ?? '', style: const TextStyle(color: TmColors.textMuted)),
                if (driver?.licenseExpiresOn != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text(
                      'Permis valable jusqu\'au ${fullDate(driver!.licenseExpiresOn)}',
                      style: const TextStyle(fontSize: 13, color: TmColors.textMuted),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          const SectionTitle('Mon véhicule affecté'),
          AsyncBody(
            value: vehicle,
            onRetry: () => ref.invalidate(myVehicleProvider),
            builder: (v) => Panel(
              child: v == null
                  ? const Text('Aucun véhicule ne vous est affecté.', style: TextStyle(color: TmColors.textMuted))
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        PlateText(v['plate_number'] as String, size: 18),
                        const SizedBox(height: 8),
                        InfoRow('Modèle', '${v['brand']} ${v['model']}'),
                        InfoRow('Kilométrage', '${amount(asInt(v['mileage']))} km'),
                        InfoRow('Statut', v['status_label'] as String),
                        if (v['next_oil_change_km'] != null)
                          InfoRow(
                            'Prochaine vidange',
                            asInt(v['next_oil_change_km']) >= 0
                                ? 'Dans ${amount(asInt(v['next_oil_change_km']))} km'
                                : 'Dépassée de ${amount(-asInt(v['next_oil_change_km']))} km',
                            valueColor: asInt(v['next_oil_change_km']) < 500 ? TmColors.warning : null,
                          ),
                      ],
                    ),
            ),
          ),
          const SizedBox(height: 16),
          Panel(
            padding: EdgeInsets.zero,
            child: Column(
              children: [
                ListTile(
                  leading: const Icon(Icons.account_balance_wallet_outlined, color: TmColors.primary),
                  title: const Text('Compte de paiement'),
                  subtitle: Text(
                    driver?.paymentMethodLabel != null
                        ? '${driver!.paymentMethodLabel} · ${driver.paymentAccount ?? ''}'
                        : 'Non renseigné',
                  ),
                ),
                const Divider(),
                ListTile(
                  leading: const Icon(Icons.support_agent, color: TmColors.primary),
                  title: const Text('Contacter le gestionnaire'),
                  subtitle: Text(user?.managerPhone ?? 'Numéro non renseigné par le propriétaire'),
                  trailing: user?.managerPhone != null ? const Icon(Icons.chevron_right) : null,
                  onTap: user?.managerPhone == null
                      ? null
                      : () async {
                          final phone = user!.managerPhone!;
                          final ok = await launchUrl(Uri(scheme: 'tel', path: phone.replaceAll(' ', '')));
                          if (!ok) {
                            await Clipboard.setData(ClipboardData(text: phone));
                            if (context.mounted) showSuccess(context, 'Numéro copié');
                          }
                        },
                ),
                const Divider(),
                ListTile(
                  leading: const Icon(Icons.logout, color: TmColors.error),
                  title: const Text(
                    'Se déconnecter',
                    style: TextStyle(color: TmColors.error, fontWeight: FontWeight.w600),
                  ),
                  onTap: () => ref.read(sessionProvider.notifier).logout(),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
