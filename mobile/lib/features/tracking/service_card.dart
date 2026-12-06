import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme/tm_colors.dart';
import '../../core/widgets/ui.dart';
import 'tracking_controller.dart';

/// Carte « Mon service » de l'accueil chauffeur. Absente tant que le propriétaire n'a pas activé
/// le suivi de position.
class ServiceCard extends ConsumerWidget {
  const ServiceCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tracking = ref.watch(trackingProvider).value;
    if (tracking == null || !tracking.enabled) return const SizedBox.shrink();

    final start = tracking.shiftStartedAt?.toLocal();
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: Panel(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(
                  tracking.inShift ? Icons.location_on : Icons.location_off_outlined,
                  color: tracking.inShift ? TmColors.primary : TmColors.textMuted,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    tracking.inShift ? 'En service' : 'Hors service',
                    style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
                  ),
                ),
                if (tracking.inShift) const StatusBadge('Position partagée', tone: Tone.success),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              tracking.inShift
                  ? 'Depuis ${start!.hour.toString().padLeft(2, '0')}:${start.minute.toString().padLeft(2, '0')}. '
                        'Votre position est envoyée toutes les ${tracking.intervalMinutes} min jusqu\'à la fin du service.'
                        '${tracking.pending > 0 ? ' ${tracking.pending} position(s) en attente de réseau.' : ''}'
                  : 'Pendant le service, votre position est partagée avec le propriétaire. Hors service, elle ne l\'est jamais.',
              style: const TextStyle(fontSize: 13, color: TmColors.textMuted),
            ),
            const SizedBox(height: 12),
            if (tracking.inShift)
              OutlinedButton.icon(
                onPressed: () => _run(context, () async {
                  await ref.read(trackingProvider.notifier).endShift();
                  return null;
                }, 'Service terminé'),
                icon: const Icon(Icons.stop_circle_outlined),
                label: const Text('Terminer mon service'),
              )
            else
              FilledButton.icon(
                onPressed: () async {
                  if (!tracking.consented && !await _askConsent(context, ref)) return;
                  if (context.mounted) {
                    await _run(context, () => ref.read(trackingProvider.notifier).startShift(), 'Service commencé');
                  }
                },
                icon: const Icon(Icons.play_circle_outline),
                label: const Text('Commencer mon service'),
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _run(BuildContext context, Future<String?> Function() action, String success) async {
    try {
      final error = await action();
      if (!context.mounted) return;
      error == null ? showSuccess(context, success) : showError(context, error);
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }

  /// Information du chauffeur avant le premier service (accord enregistré sur le serveur).
  Future<bool> _askConsent(BuildContext context, WidgetRef ref) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Partage de position'),
        content: const Text(
          'Pendant votre service, votre position est envoyée au propriétaire de la flotte toutes les quelques minutes. '
          'Elle ne l\'est jamais hors service. Une notification reste affichée tant que le partage est actif. '
          'Les positions sont effacées après 90 jours.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Refuser')),
          FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('J\'accepte')),
        ],
      ),
    );
    if (ok != true) return false;
    try {
      await ref.read(trackingProvider.notifier).consent();
      return true;
    } catch (e) {
      if (context.mounted) showError(context, e);
      return false;
    }
  }
}
