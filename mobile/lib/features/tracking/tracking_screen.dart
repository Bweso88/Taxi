import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_client.dart';
import '../../core/format/formatters.dart';
import '../../core/theme/tm_colors.dart';
import '../../core/widgets/ui.dart';
import '../shared/models.dart';

final liveTrackingProvider = FutureProvider.autoDispose<Json>(
  (ref) => ref.watch(apiClientProvider).get('/tracking/live'),
);

/// Propriétaire : chauffeurs en service et leur dernière position (ouverte dans Google Maps).
class TrackingScreen extends ConsumerWidget {
  const TrackingScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final live = ref.watch(liveTrackingProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Taxis en service')),
      body: AsyncBody(
        value: live,
        onRetry: () => ref.invalidate(liveTrackingProvider),
        builder: (json) {
          final rows = unwrapList(json['data']).cast<Map>();
          return RefreshIndicator(
            onRefresh: () => ref.refresh(liveTrackingProvider.future),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (json['enabled'] != true)
                  const AlertBanner(
                    title: 'Suivi de position désactivé',
                    detail: 'Activez-le dans Rapports → Paramètres pour que les chauffeurs puissent partager leur position.',
                  ),
                if (json['enabled'] == true && rows.isEmpty)
                  const EmptyState('Aucun chauffeur en service pour le moment.', icon: Icons.location_off_outlined),
                for (final r in rows)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: _DriverCard(row: r.cast<String, dynamic>()),
                  ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _DriverCard extends ConsumerWidget {
  const _DriverCard({required this.row});

  final Json row;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final driver = asJson(row['driver']);
    final vehicle = row['vehicle'] == null ? null : asJson(row['vehicle']);
    final p = row['last_position'] == null ? null : asJson(row['last_position']);
    final at = parseDate(p?['recorded_at'] as String?)?.toLocal();
    final minutes = at == null ? null : DateTime.now().difference(at).inMinutes;

    return Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              InitialsAvatar(driver['name'] as String? ?? ''),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(driver['name'] as String? ?? '', style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text(
                      vehicle?['plate_number'] as String? ?? 'Sans véhicule',
                      style: const TextStyle(color: TmColors.textMuted),
                    ),
                  ],
                ),
              ),
              StatusBadge(
                minutes == null ? 'Pas encore de position' : (minutes < 1 ? 'À l\'instant' : 'Il y a $minutes min'),
                tone: minutes == null ? Tone.neutral : (minutes <= 15 ? Tone.success : Tone.warning),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: p == null
                      ? null
                      : () =>
                            _open('https://www.google.com/maps/search/?api=1&query=${p['latitude']},${p['longitude']}'),
                  icon: const Icon(Icons.place_outlined),
                  label: const Text('Position'),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () => _trail(context, ref, asInt(driver['id'])),
                  icon: const Icon(Icons.route_outlined),
                  label: const Text('Trajet du jour'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Future<void> _open(String url) => launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);

  /// Trajet de la journée dans Google Maps (départ, arrivée et jusqu'à 8 points intermédiaires).
  Future<void> _trail(BuildContext context, WidgetRef ref, int driverId) async {
    try {
      final json = await ref.read(apiClientProvider).get('/tracking/drivers/$driverId/trail');
      final points = unwrapList(asJson(json['data'])['points']).cast<Map>();
      if (points.isEmpty) {
        if (context.mounted) showError(context, 'Aucune position aujourd\'hui.');
        return;
      }
      String ll(Map p) => '${p['latitude']},${p['longitude']}';
      final step = (points.length / 9).ceil().clamp(1, points.length);
      final middle = [for (var i = step; i < points.length - 1; i += step) ll(points[i])].take(8).join('|');
      await _open(
        'https://www.google.com/maps/dir/?api=1&origin=${ll(points.first)}&destination=${ll(points.last)}'
        '${middle.isEmpty ? '' : '&waypoints=${Uri.encodeComponent(middle)}'}',
      );
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}
