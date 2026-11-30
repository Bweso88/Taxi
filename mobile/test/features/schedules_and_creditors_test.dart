import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taxi_manager/core/format/formatters.dart';
import 'package:taxi_manager/features/staff/creditors/debt_detail_screen.dart';
import 'package:taxi_manager/features/staff/finances/finances_screen.dart';
import 'package:taxi_manager/features/staff/fleet/fleet_screen.dart';
import 'package:taxi_manager/features/staff/schedules/notifications_screen.dart';

import '../support/fake_api.dart';

void main() {
  late FakeApiClient api;
  setUp(() => api = FakeApiClient(staffRoutes()));

  testWidgets('flotte : sous-menus Vidanges et Assurances', (tester) async {
    await pumpWithApi(tester, const FleetScreen(), api);
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('Vidanges'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Vidanges'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Une vidange par mois'), findsOneWidget);
    expect(find.text('Prochaine vidange'), findsWidgets);
    expect(find.text('Vidange faite'), findsWidgets);

    await tester.ensureVisible(find.text('Assurances'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Assurances'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Rappels 2 semaines puis 1 semaine'), findsOneWidget);
    expect(find.text('Expirée'), findsOneWidget);
    expect(find.textContaining('Expire dans'), findsWidgets);
    expect(find.text('Renouveler'), findsWidgets);
  });

  testWidgets('cloche : compteur de non lues et liste des rappels', (tester) async {
    await pumpWithApi(tester, const Scaffold(body: Center(child: NotificationBell())), api);
    await tester.pumpAndSettle();
    expect(find.text('${fixture('notifications')['unread']}'), findsOneWidget);

    await pumpWithApi(tester, const NotificationsScreen(), api);
    await tester.pumpAndSettle();
    expect(find.textContaining('Assurance expirée'), findsWidgets);
    expect(find.textContaining('Échéance'), findsWidgets);
    expect(api.calls, contains('POST /notifications/read-all'));
  });

  testWidgets('finances : onglet Créanciers', (tester) async {
    await pumpWithApi(tester, const FinancesScreen(), api);
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Créanciers'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Créanciers'));
    await tester.pumpAndSettle();

    final summary = fixture('business_debts')['summary'] as Map;
    expect(find.text('Dettes de l\'entreprise'), findsOneWidget);
    expect(find.text(fcfa(asInt(summary['remaining']))), findsOneWidget);
    expect(find.text('Nouvelle dette'), findsOneWidget);
  });

  testWidgets('dette : échéancier et remboursements', (tester) async {
    await pumpWithApi(tester, const DebtDetailScreen(debtId: 2), api);
    await tester.pumpAndSettle();

    expect(find.text('Total à rembourser'), findsOneWidget);
    expect(find.text('Enregistrer un remboursement'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Remboursements'), 300);
    expect(find.text('Échéancier'), findsOneWidget);
    expect(find.text('En retard'), findsWidgets);
  });
}
