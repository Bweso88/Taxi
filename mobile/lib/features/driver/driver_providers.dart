import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_client.dart';
import '../../core/format/formatters.dart';
import '../shared/driver_repository.dart';
import '../shared/models.dart';

final driverPeriodProvider = NotifierProvider<DriverPeriod, String>(DriverPeriod.new);

class DriverPeriod extends Notifier<String> {
  @override
  String build() => periodKey(DateTime.now());

  void set(String period) => state = period;
}

final myDashboardProvider = FutureProvider.autoDispose<Json>((ref) => ref.watch(driverRepositoryProvider).dashboard());

final myRevenuesProvider = FutureProvider.autoDispose<PageResult<Revenue>>(
  (ref) => ref.watch(driverRepositoryProvider).revenues(ref.watch(driverPeriodProvider)),
);

final myFinancesProvider = FutureProvider.autoDispose<Json>(
  (ref) => ref.watch(driverRepositoryProvider).finances(ref.watch(driverPeriodProvider)),
);

final myVehicleProvider = FutureProvider.autoDispose<Json?>((ref) => ref.watch(driverRepositoryProvider).vehicle());
