import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/core/format/formatters.dart';
import 'package:taxi_manager/core/router/router.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:taxi_manager/features/auth/data/models.dart';
import 'package:taxi_manager/features/staff/dashboard/dashboard_screen.dart';
import 'package:taxi_manager/features/staff/fleet/vehicle_detail_screen.dart';
import 'package:taxi_manager/features/staff/reports/repairs_screen.dart';

import '../support/fake_api.dart';

/// Compte « Lecteur » : consulte tout, ne peut rien saisir.
void main() {
  late FakeApiClient api;
  setUp(() => api = FakeApiClient({...staffRoutes(), '/me': () => fixture('login_viewer')}));

  test('le lecteur accède à l\'espace du personnel sans droit de saisie', () {
    final viewer = AppUser.fromProfile(fixture('login_viewer'));
    expect(viewer.role, AppRole.viewer);
    expect(viewer.canOperate, isFalse);
    expect(redirectFor(AsyncData(viewer), '/login'), '/staff');
  });

  testWidgets('tableau de bord sans bouton « Opération »', (tester) async {
    await pumpWithApi(tester, const DashboardScreen(), api);
    await tester.pumpAndSettle();

    expect(find.text('Résultat net propriétaire'), findsOneWidget);
    expect(find.textContaining('Lecteur'), findsOneWidget);
    expect(find.text('Opération'), findsNothing);
  });

  testWidgets('fiche véhicule consultable, sans actions de saisie', (tester) async {
    await pumpWithApi(tester, const VehicleDetailScreen(vehicleId: 1), api);
    await tester.pumpAndSettle();

    expect(find.text('État financier'), findsOneWidget);
    expect(find.text('Dépense'), findsNothing);
    expect(find.text('Maintenance'), findsNothing);
  });

  testWidgets('analyse des réparations : systèmes et pièces rachetées', (tester) async {
    await pumpWithApi(tester, const RepairsScreen(), api);
    await tester.pumpAndSettle();

    final data = fixture('maintenance_summary')['data'] as Map;
    expect(find.text(fcfa(asInt(data['total_cost']))), findsOneWidget);
    expect(find.text('Pièces rachetées'), findsOneWidget);
    expect(find.textContaining('Batterie 70Ah'), findsWidgets);
    await tester.scrollUntilVisible(find.text('Par système'), 300);
    expect(find.textContaining('Électrique'), findsWidgets);
  });
}
