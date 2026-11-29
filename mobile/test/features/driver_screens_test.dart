import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taxi_manager/features/driver/driver_home_screen.dart';
import 'package:taxi_manager/features/driver/my_finances_screen.dart';
import 'package:taxi_manager/features/driver/my_profile_screen.dart';
import 'package:taxi_manager/features/driver/my_revenues_screen.dart';

import '../support/fake_api.dart';

void main() {
  late FakeApiClient api;
  setUp(() => api = FakeApiClient(driverRoutes()));

  testWidgets('accueil chauffeur : net estimé et indicateurs', (tester) async {
    await pumpWithApi(tester, const DriverHomeScreen(), api);
    await tester.pumpAndSettle();

    expect(find.textContaining('Net estimé à recevoir'), findsOneWidget);
    expect(find.text('Recettes du mois'), findsOneWidget);
    expect(find.text('Dette restante'), findsOneWidget);
    expect(find.text('Historique récent'), findsOneWidget);
  });

  testWidgets('mes recettes : déclaration envoyée à l\'API', (tester) async {
    api.routes['POST /me/revenues'] = () => {'data': {}};
    await pumpWithApi(tester, const MyRevenuesScreen(), api);
    await tester.pumpAndSettle();

    expect(find.text('Total du mois'), findsOneWidget);
    await tester.enterText(find.widgetWithText(TextFormField, 'Recette du jour'), '45000');
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Enregistrer la recette'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Enregistrer la recette'));
    await tester.pumpAndSettle();

    final call = api.calls.lastWhere((c) => c.startsWith('POST /me/revenues'));
    expect(call, contains('"amount":45000'));
    expect(call, contains('"remitted_amount":45000'));
    expect(find.text('Recette déclarée, en attente de validation'), findsOneWidget);
  });

  testWidgets('mes finances : fiche de paie, dettes et paiements', (tester) async {
    await pumpWithApi(tester, const MyFinancesScreen(), api);
    await tester.pumpAndSettle();

    expect(find.textContaining('Ma fiche de paie'), findsOneWidget);
    expect(find.text('Commission brute'), findsOneWidget);
    expect(find.text('Avances et dettes'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Demander une avance'), 300);
    expect(find.text('Demander une avance'), findsOneWidget);
  });

  testWidgets('mon profil : véhicule affecté et déconnexion', (tester) async {
    await pumpWithApi(tester, const MyProfileScreen(), api);
    await tester.pumpAndSettle();

    expect(find.text('Mon véhicule affecté'), findsOneWidget);
    expect(find.text('Se déconnecter'), findsOneWidget);
  });
}
