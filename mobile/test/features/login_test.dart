import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taxi_manager/core/api/api_exception.dart';
import 'package:taxi_manager/features/auth/application/session_controller.dart';
import 'package:taxi_manager/features/auth/presentation/login_screen.dart';

import '../support/fake_api.dart';

void main() {
  testWidgets('affiche l\'erreur renvoyée par l\'API', (tester) async {
    final api = FakeApiClient({
      'POST /auth/login': () => throw ApiException(
        'Identifiant ou mot de passe incorrect.',
        statusCode: 422,
        fieldErrors: {
          'identifier': ['Identifiant ou mot de passe incorrect.'],
        },
      ),
    });
    await pumpWithApi(tester, const LoginScreen(), api, loggedIn: false);
    await tester.pumpAndSettle();

    await tester.enterText(find.widgetWithText(TextFormField, 'E-mail ou téléphone'), '06 600 00 01');
    await tester.enterText(find.widgetWithText(TextFormField, 'Mot de passe'), 'mauvais');
    await tester.tap(find.text('Se connecter'));
    await tester.pumpAndSettle();

    expect(find.text('Identifiant ou mot de passe incorrect.'), findsWidgets);
  });

  testWidgets('ouvre la session après une connexion réussie', (tester) async {
    final api = FakeApiClient({'POST /auth/login': () => fixture('login_admin')});
    final container = await pumpWithApi(tester, const LoginScreen(), api, loggedIn: false);
    await tester.pumpAndSettle();

    await tester.enterText(
      find.widgetWithText(TextFormField, 'E-mail ou téléphone'),
      'demo.proprietaire@taxi-manager.test',
    );
    await tester.enterText(find.widgetWithText(TextFormField, 'Mot de passe'), 'Demo1234!');
    await tester.tap(find.text('Se connecter'));
    await tester.pumpAndSettle();

    expect(container.read(sessionProvider).value?.isAdmin, isTrue);
  });
}
