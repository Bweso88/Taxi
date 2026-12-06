import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/format/formatters.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';

/// Mois affiché dans les écrans du personnel (partagé entre onglets).
final staffPeriodProvider = NotifierProvider<StaffPeriod, String>(StaffPeriod.new);

class StaffPeriod extends Notifier<String> {
  @override
  String build() => periodKey(DateTime.now());

  void set(String period) => state = period;
}

/// Filtre de la liste des véhicules (Flotte) : all, active, late, down. Réglable depuis le tableau de bord.
final fleetFilterProvider = NotifierProvider<FleetFilter, String>(FleetFilter.new);

class FleetFilter extends Notifier<String> {
  @override
  String build() => 'all';

  void set(String value) => state = value;
}

final dashboardProvider = FutureProvider.autoDispose<Json>(
  (ref) => ref.watch(staffRepositoryProvider).dashboard(ref.watch(staffPeriodProvider)),
);

final vehiclesProvider = FutureProvider.autoDispose<List<Vehicle>>(
  (ref) => ref.watch(staffRepositoryProvider).vehicles(ref.watch(staffPeriodProvider)),
);

final driversProvider = FutureProvider.autoDispose<List<Driver>>(
  (ref) => ref.watch(staffRepositoryProvider).drivers(ref.watch(staffPeriodProvider)),
);

final expensesProvider = FutureProvider.autoDispose<PageResult<Expense>>(
  (ref) => ref.watch(staffRepositoryProvider).expenses(period: ref.watch(staffPeriodProvider)),
);

final debtsProvider = FutureProvider.autoDispose<(List<DriverDebt>, Json)>(
  (ref) => ref.watch(staffRepositoryProvider).debts(),
);

final pendingTransactionsProvider = FutureProvider.autoDispose<List<DriverTransaction>>(
  (ref) => ref.watch(staffRepositoryProvider).transactions(status: 'requested'),
);

final payrollsProvider = FutureProvider.autoDispose<(List<PayrollLine>, Json)>(
  (ref) => ref.watch(staffRepositoryProvider).payrolls(ref.watch(staffPeriodProvider)),
);

final expenseCategoriesProvider = FutureProvider<List<ExpenseCategory>>(
  (ref) => ref.watch(staffRepositoryProvider).expenseCategories(),
);

/// Après une opération : rafraîchit tout ce qui en dépend.
void refreshFinancialData(WidgetRef ref) {
  ref
    ..invalidate(dashboardProvider)
    ..invalidate(vehiclesProvider)
    ..invalidate(driversProvider)
    ..invalidate(expensesProvider)
    ..invalidate(debtsProvider)
    ..invalidate(pendingTransactionsProvider)
    ..invalidate(payrollsProvider);
}
