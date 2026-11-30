import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import 'schedule_providers.dart';

final notificationsProvider = FutureProvider.autoDispose<Json>(
  (ref) => ref.watch(staffRepositoryProvider).notifications(),
);

/// Cloche de l'en-tête avec le nombre de notifications non lues.
class NotificationBell extends ConsumerWidget {
  const NotificationBell({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final unread = ref.watch(unreadNotificationsProvider).value ?? 0;
    return IconButton(
      tooltip: unread > 0 ? '$unread notification(s) non lue(s)' : 'Notifications',
      onPressed: () => context.push('/staff/notifications'),
      icon: Badge(
        isLabelVisible: unread > 0,
        label: Text(unread > 99 ? '99+' : '$unread'),
        backgroundColor: TmColors.error,
        child: const Icon(Icons.notifications_outlined),
      ),
    );
  }
}

/// Rappels : assurances, vidanges, échéances des dettes de l'entreprise.
class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  bool _marked = false;

  /// À l'ouverture, les notifications affichées sont marquées comme lues (la mise en forme « non lue »
  /// reste visible jusqu'à la prochaine ouverture).
  Future<void> _markRead() async {
    if (_marked) return;
    _marked = true;
    await ref.read(staffRepositoryProvider).markNotificationsRead().catchError((_) {});
    ref.invalidate(unreadNotificationsProvider);
  }

  @override
  Widget build(BuildContext context) {
    final notifications = ref.watch(notificationsProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: AsyncBody(
        value: notifications,
        onRetry: () => ref.invalidate(notificationsProvider),
        builder: (json) {
          WidgetsBinding.instance.addPostFrameCallback((_) => _markRead());
          final items = unwrapList(json['data']).cast<Map>();
          return RefreshIndicator(
            onRefresh: () => ref.refresh(notificationsProvider.future),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                if (items.isEmpty) const EmptyState('Aucune notification.', icon: Icons.notifications_none),
                for (final n in items)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Panel(
                      onTap: n['vehicle_id'] == null ? null : () => context.push('/staff/vehicles/${n['vehicle_id']}'),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Icon(switch (n['type'] as String) {
                            final t when t.startsWith('insurance') => Icons.shield_outlined,
                            final t when t.startsWith('oil') => Icons.oil_barrel_outlined,
                            _ => Icons.account_balance_outlined,
                          }, color: n['severity'] == 'critical' ? TmColors.error : TmColors.warning),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  n['title'] as String,
                                  style: TextStyle(fontWeight: n['read'] == true ? FontWeight.w500 : FontWeight.w700),
                                ),
                                if (n['body'] != null) Text(n['body'] as String, style: const TextStyle(fontSize: 13)),
                                const SizedBox(height: 2),
                                Text(
                                  'Reçue le ${fullDate((n['created_at'] as String?)?.substring(0, 10))}',
                                  style: const TextStyle(fontSize: 12, color: TmColors.textMuted),
                                ),
                              ],
                            ),
                          ),
                          if (n['read'] != true)
                            Container(
                              width: 8,
                              height: 8,
                              margin: const EdgeInsets.only(top: 6),
                              decoration: const BoxDecoration(color: TmColors.error, shape: BoxShape.circle),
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
