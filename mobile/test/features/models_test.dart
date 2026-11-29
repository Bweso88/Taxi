import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/features/shared/models.dart';

import '../support/fake_api.dart';

/// Les modèles lisent les réponses réelles de l'API sans erreur.
void main() {
  test('véhicules et chauffeurs', () {
    final vehicles = mapList(fixture('vehicles')['data'], Vehicle.fromJson);
    expect(vehicles, isNotEmpty);
    expect(vehicles.first.stats.containsKey('owner_result'), isTrue);
    final drivers = mapList(fixture('drivers')['data'], Driver.fromJson);
    expect(drivers.first.commissionRate, 25);
    expect(drivers.first.stats.containsKey('debt'), isTrue);
  });

  test('recettes : générées, remises et parts', () {
    final revenues = mapList(fixture('revenues')['data'], Revenue.fromJson);
    expect(revenues, isNotEmpty);
    for (final r in revenues.where((r) => r.status == 'validated')) {
      expect(r.driverShare + r.ownerShare, r.amount);
      expect(r.outstanding, r.amount - r.remitted);
    }
  });

  test('dépenses, dettes et opérations', () {
    expect(mapList(fixture('expenses')['data'], Expense.fromJson), isNotEmpty);
    final debts = mapList(fixture('debts')['data'], DriverDebt.fromJson);
    for (final d in debts) {
      expect(d.items.fold<int>(0, (s, i) => s + i.remaining), d.balance);
    }
    final pending = mapList(fixture('transactions_requested')['data'], DriverTransaction.fromJson);
    expect(pending.every((t) => t.isPending), isTrue);
  });

  test('rémunérations validées et prévisionnelles', () {
    final current = mapList(fixture('payrolls')['data'], PayrollLine.fromRow);
    expect(current.every((l) => !l.validated), isTrue);
    for (final l in current) {
      expect(l.net, l.commission - l.deductions);
    }
    final october = mapList(fixture('payrolls_oct')['data'], PayrollLine.fromRow);
    expect(october.every((l) => l.validated && l.payrollId != null), isTrue);
    expect(october.expand((l) => l.payments), isNotEmpty);
  });

  test('alertes du tableau de bord', () {
    final alerts = mapList(fixture('dashboard')['data']['alerts'], Alert.fromJson);
    expect(alerts.map((a) => a.severity), everyElement(isIn(['critical', 'warning', 'info'])));
  });
}
