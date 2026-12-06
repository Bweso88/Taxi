import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taxi_manager/core/format/formatters.dart';
import 'package:taxi_manager/features/staff/dashboard/dashboard_screen.dart';
import 'package:taxi_manager/features/staff/finances/finances_screen.dart';
import 'package:taxi_manager/features/staff/fleet/driver_detail_screen.dart';
import 'package:taxi_manager/features/staff/fleet/fleet_screen.dart';
import 'package:taxi_manager/features/staff/fleet/vehicle_detail_screen.dart';
import 'package:taxi_manager/features/staff/operations/revenue_form_screen.dart';
import 'package:taxi_manager/features/staff/reports/reports_screen.dart';
import 'package:taxi_manager/features/staff/reports/settings_screen.dart';

import '../support/fake_api.dart';

void main() {
  late FakeApiClient api;
  setUp(() => api = FakeApiClient(staffRoutes()));

  testWidgets('tableau de bord : résultat net, indicateurs et alertes', (tester) async {
    await pumpWithApi(tester, const DashboardScreen(), api);
    await tester.pumpAndSettle();

    final kpis = fixture('dashboard')['data']['kpis'] as Map;
    expect(find.text('Résultat net propriétaire'), findsOneWidget);
    expect(find.text(fcfa(asInt(kpis['owner_result']))), findsOneWidget);
    expect(find.text('Taxis actifs'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Alertes prioritaires'), 300);
    expect(find.text('Alertes prioritaires'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Top taxis du mois'), 300);
    await tester.tap(find.text('Opération'));
    await tester.pumpAndSettle();
    expect(find.text('Nouvelle opération'), findsOneWidget);
    expect(find.text('Avance ou prêt'), findsOneWidget);
  });

  testWidgets('flotte : véhicules et chauffeurs', (tester) async {
    await pumpWithApi(tester, const FleetScreen(), api);
    await tester.pumpAndSettle();

    final first = (fixture('vehicles')['data'] as List).first as Map;
    expect(find.text(first['plate_number'] as String), findsWidgets);
    expect(find.text('Net prop.'), findsWidgets);

    await tester.tap(find.textContaining('Chauffeurs ('));
    await tester.pumpAndSettle();
    expect(find.text('Dette restante'), findsWidgets);
  });

  testWidgets('finances : recettes, dépenses, dettes et commissions', (tester) async {
    await pumpWithApi(tester, const FinancesScreen(), api);
    await tester.pumpAndSettle();
    expect(find.text('Recettes validées du mois'), findsOneWidget);

    await tester.tap(find.text('Dépenses'));
    await tester.pumpAndSettle();
    expect(find.text('Dépenses du mois'), findsOneWidget);

    await tester.ensureVisible(find.text('Dettes chauffeurs'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Dettes chauffeurs'));
    await tester.pumpAndSettle();
    expect(find.text('Dette globale restante'), findsOneWidget);

    await tester.ensureVisible(find.text('Commissions'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Commissions'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Net à verser'), findsOneWidget);
  });

  testWidgets('fiche véhicule : état financier et historique', (tester) async {
    await pumpWithApi(tester, const VehicleDetailScreen(vehicleId: 1), api);
    await tester.pumpAndSettle();

    expect(find.text('État financier'), findsOneWidget);
    expect(find.text('Résultat net'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Historique des affectations'), 300);
    expect(find.text('Historique des affectations'), findsOneWidget);
  });

  testWidgets('fiche chauffeur : compte financier', (tester) async {
    await pumpWithApi(tester, const DriverDetailScreen(driverId: 1), api);
    await tester.pumpAndSettle();

    expect(find.text('Compte financier (cumul)'), findsOneWidget);
    expect(find.text('Dettes restantes'), findsOneWidget);
  });

  testWidgets('rapports : synthèse et 12 rapports exportables', (tester) async {
    await pumpWithApi(tester, const ReportsScreen(), api);
    await tester.pumpAndSettle();

    expect(find.text('Résultat global'), findsOneWidget);
    expect(find.text('Recettes vs Dépenses'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Rapport de caisse'), 400);
    expect(find.text('PDF'), findsWidgets);
    expect(find.text('Excel'), findsWidgets);
  });

  testWidgets('paramètres : taux par défaut et comptes du personnel', (tester) async {
    await pumpWithApi(tester, const SettingsScreen(), api);
    await tester.pumpAndSettle();

    expect(find.text('Taux de commission par défaut'), findsOneWidget);
    expect(find.text('Suivi de position des chauffeurs'), findsOneWidget); // désactivé par défaut
    await tester.scrollUntilVisible(find.text('Comptes du personnel'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('Comptes du personnel'), findsOneWidget);
  });

  testWidgets('saisie de recette : calcul des parts et envoi', (tester) async {
    api.routes['POST /revenues'] = () => {'data': (fixture('revenues')['data'] as List).first};
    await pumpWithApi(tester, const RevenueFormScreen(vehicleId: 1), api);
    await tester.pumpAndSettle();

    // Saisie d'une seule journée.
    await tester.tap(find.text('Une journée'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Recette du jour *'), '45000');
    await tester.pumpAndSettle();
    expect(find.text(fcfa(11250)), findsOneWidget); // part chauffeur 25 %
    expect(find.text(fcfa(33750)), findsOneWidget); // part propriétaire

    await tester.enterText(find.widgetWithText(TextFormField, 'Montant remis au propriétaire *'), '40000');
    await tester.pumpAndSettle();
    expect(find.text(fcfa(5000)), findsOneWidget); // reste à remettre

    await tester.scrollUntilVisible(
      find.text('Enregistrer la recette'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Enregistrer la recette'));
    await tester.pumpAndSettle();
    final call = api.calls.lastWhere((c) => c.startsWith('POST /revenues'));
    expect(call, contains('"amount":45000'));
    expect(call, contains('"remitted_amount":40000'));
    expect(call, contains('"vehicle_id":1'));
  });

  testWidgets('remise d\'enveloppes de la semaine : période et nombre d\'enveloppes envoyés', (tester) async {
    api.routes['POST /revenues'] = () => {'data': (fixture('revenues')['data'] as List).first};
    await pumpWithApi(tester, const RevenueFormScreen(vehicleId: 1), api);
    await tester.pumpAndSettle();

    expect(find.text('Remise d\'enveloppes'), findsOneWidget);
    await tester.enterText(find.widgetWithText(TextFormField, 'Montant total des enveloppes *'), '270000');
    await tester.enterText(
      find.byWidgetPredicate((w) => w is TextField && (w.decoration?.labelText ?? '').startsWith('Nombre d')),
      '6',
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Enregistrer la recette'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Enregistrer la recette'));
    await tester.pumpAndSettle();

    final call = api.calls.lastWhere((c) => c.startsWith('POST /revenues'));
    expect(call, contains('"period_start":'));
    expect(call, contains('"envelopes":6'));
    expect(call, contains('"amount":270000'));
  });
}
