import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taxi_manager/core/api/api_client.dart';
import 'package:taxi_manager/core/storage/token_storage.dart';
import 'package:taxi_manager/core/theme/tm_theme.dart';

/// Réponse JSON réelle de l'API (capturée sur les données de démonstration).
Json fixture(String name) => jsonDecode(File('test/fixtures/$name.json').readAsStringSync()) as Json;

/// Client d'API factice : associe chaque chemin à une fixture et enregistre les appels.
class FakeApiClient extends ApiClient {
  FakeApiClient(this.routes) : super(Dio());

  final Map<String, Json Function()> routes;
  final calls = <String>[];

  Json _answer(String method, String path, [Map<String, dynamic>? body]) {
    calls.add('$method $path${body == null ? '' : ' ${jsonEncode(body)}'}');
    final handler = routes['$method $path'] ?? routes[path];
    if (handler == null) throw StateError('Route non simulée : $method $path');
    return handler();
  }

  @override
  Future<Json> get(String path, {Map<String, dynamic>? query}) async => _answer('GET', path);

  @override
  Future<Json> post(String path, [Map<String, dynamic>? body]) async => _answer('POST', path, body);

  @override
  Future<Json> patch(String path, [Map<String, dynamic>? body]) async => _answer('PATCH', path, body);
}

/// Routes de l'espace propriétaire, alimentées par les fixtures.
Map<String, Json Function()> staffRoutes() => {
  '/me': () => fixture('login_admin'),
  '/dashboard': () => fixture('dashboard'),
  '/vehicles': () => fixture('vehicles'),
  '/drivers': () => fixture('drivers'),
  '/revenues': () => fixture('revenues'),
  '/expenses': () => fixture('expenses'),
  '/driver-debts': () => fixture('debts'),
  '/driver-transactions': () => fixture('transactions_requested'),
  '/payrolls': () => fixture('payrolls'),
  '/vehicles/1': () => fixture('vehicle_1'),
  '/vehicles/1/financials': () => fixture('vehicle_1_financials'),
  '/vehicles/1/history': () => fixture('vehicle_1_history'),
  '/maintenance': () => fixture('maintenance_1'),
  '/maintenance/summary': () => fixture('maintenance_summary'),
  '/oil-changes': () => fixture('oil_changes'),
  '/insurances': () => fixture('insurances'),
  '/notifications': () => fixture('notifications'),
  '/notifications/unread': () => {'unread': fixture('notifications')['unread']},
  'POST /notifications/read-all': () => {},
  '/business-debts': () => fixture('business_debts'),
  '/business-debts/2': () => fixture('business_debt'),
  '/drivers/1': () => fixture('driver_1'),
  '/drivers/1/financials': () => fixture('driver_1_financials'),
  '/expense-categories': () => fixture('categories'),
  '/settings': () => fixture('settings'),
  '/users': () => fixture('users'),
};

Map<String, Json Function()> driverRoutes() => {
  '/me': () => fixture('login_driver'),
  '/me/dashboard': () => fixture('me_dashboard'),
  '/me/revenues': () => fixture('me_revenues'),
  '/me/finances': () => fixture('me_finances'),
  '/me/vehicle': () => fixture('me_vehicle'),
  '/me/tracking': () => {
    'data': {'enabled': false, 'consented': false, 'interval_minutes': 5, 'shift': null},
  },
};

Future<void> initFrench() async {
  await initializeDateFormatting('fr_FR');
  Intl.defaultLocale = 'fr_FR';
}

/// Environnement de test : thème, localisation française, API simulée, jeton présent.
Future<ProviderContainer> pumpWithApi(
  WidgetTester tester,
  Widget child,
  FakeApiClient api, {
  bool loggedIn = true,
  List overrides = const [],
}) async {
  await initFrench();
  tester.view.physicalSize = const Size(1170, 2532);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);

  final storage = InMemoryTokenStorage();
  if (loggedIn) await storage.write('test-token');
  final container = ProviderContainer(
    overrides: [
      apiClientProvider.overrideWithValue(api),
      tokenStorageProvider.overrideWithValue(storage),
      ...overrides,
    ],
  );
  addTearDown(container.dispose);

  // L'écran testé est poussé au-dessus d'une page d'accueil, comme dans l'app (retour possible).
  final router = GoRouter(
    routes: [
      GoRoute(
        path: '/',
        builder: (_, _) => const Scaffold(body: Text('Accueil de test')),
      ),
      GoRoute(path: '/screen', builder: (_, _) => child),
    ],
  );
  addTearDown(router.dispose);

  await tester.pumpWidget(
    UncontrolledProviderScope(
      container: container,
      child: MaterialApp.router(
        theme: TmTheme.light(),
        locale: const Locale('fr', 'FR'),
        supportedLocales: const [Locale('fr', 'FR')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        routerConfig: router,
      ),
    ),
  );
  router.push('/screen');
  await tester.pump();
  return container;
}
