import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/core/api/api_client.dart';
import 'package:taxi_manager/features/staff/dashboard/dashboard_screen.dart';
import 'package:taxi_manager/features/staff/fleet/vehicle_detail_screen.dart';

import '../support/fake_api.dart';

/// Véhicule en panne, sans aucune dépense (cas d'une base remise à zéro).
Json brokenVehicle() {
  final v = fixture('vehicle_1');
  (v['data'] as Map)
    ..['status'] = 'broken'
    ..['status_label'] = 'En panne';
  return v;
}

Json emptyFinancials() {
  final f = fixture('vehicle_1_financials');
  // Ancienne réponse du serveur : tableau vide au lieu d'un objet.
  (f['data'] as Map)['expenses_by_group'] = <Object>[];
  return f;
}

void main() {
  late FakeApiClient api;
  setUp(() {
    api = FakeApiClient({
      ...staffRoutes(),
      '/vehicles/1': brokenVehicle,
      '/vehicles/1/financials': emptyFinancials,
      'POST /vehicles/1/status': () => {},
      'POST /alerts/dismiss': () => {'dismissed': 1},
    });
  });

  testWidgets('fiche d\'un taxi sans dépense : affichée, avec « Remettre en service »', (tester) async {
    await pumpWithApi(tester, const VehicleDetailScreen(vehicleId: 1), api);
    await tester.pumpAndSettle();

    expect(find.text('Ce taxi est en panne.'), findsOneWidget);

    await tester.tap(find.text('Remettre en service'));
    await tester.pumpAndSettle();
    final call = api.calls.firstWhere((c) => c.startsWith('POST /vehicles/1/status'));
    expect(call, contains('"status":"active"'));

    // Le reste de la fiche s'affiche aussi (avant la correction, l'écran restait vide).
    await tester.scrollUntilVisible(find.text('État financier'), 300);
    expect(find.text('État financier'), findsOneWidget);
  });

  testWidgets('tableau de bord : « Tout effacer » masque les alertes', (tester) async {
    await pumpWithApi(tester, const DashboardScreen(), api);
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(find.text('Tout effacer'), 300);
    await tester.tap(find.text('Tout effacer'));
    await tester.pumpAndSettle();
    expect(api.calls.where((c) => c.startsWith('POST /alerts/dismiss')), hasLength(1));
  });
}
