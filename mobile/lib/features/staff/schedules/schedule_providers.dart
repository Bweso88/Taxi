import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../shared/staff_repository.dart';

final oilChangesProvider = FutureProvider.autoDispose<List<Json>>(
  (ref) => ref.watch(staffRepositoryProvider).oilChanges(),
);

final insurancesProvider = FutureProvider.autoDispose<List<Json>>(
  (ref) => ref.watch(staffRepositoryProvider).insurances(),
);

final unreadNotificationsProvider = FutureProvider.autoDispose<int>(
  (ref) => ref.watch(staffRepositoryProvider).unreadNotifications(),
);
