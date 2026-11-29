import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/core/router/router.dart';
import 'package:taxi_manager/features/auth/data/models.dart';

import '../support/fake_api.dart';

void main() {
  final admin = AppUser.fromProfile(fixture('login_admin'));
  final driver = AppUser.fromProfile(fixture('login_driver'));

  test('envoie un visiteur non connecté vers la connexion', () {
    expect(redirectFor(const AsyncData(null), '/staff'), '/login');
    expect(redirectFor(const AsyncData(null), '/login'), isNull);
  });

  test('affiche le démarrage pendant la restauration de session', () {
    expect(redirectFor(const AsyncLoading(), '/staff'), '/splash');
  });

  test('sépare les espaces propriétaire et chauffeur', () {
    expect(admin.role, AppRole.admin);
    expect(redirectFor(AsyncData(admin), '/login'), '/staff');
    expect(redirectFor(AsyncData(admin), '/driver/finances'), '/staff');
    expect(redirectFor(AsyncData(admin), '/staff/vehicles/1'), isNull);

    expect(driver.role, AppRole.driver);
    expect(driver.driver?.currentVehicle?.plateNumber, isNotNull);
    expect(redirectFor(AsyncData(driver), '/staff'), '/driver');
    expect(redirectFor(AsyncData(driver), '/driver/revenues'), isNull);
  });
}
