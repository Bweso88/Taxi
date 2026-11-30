import 'dart:async';
import 'dart:io' show Platform;

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../api/api_client.dart';
import '../config/env.dart';

/// Clé du ScaffoldMessenger global : affichage d'un rappel reçu quand l'app est ouverte.
final scaffoldMessengerKey = GlobalKey<ScaffoldMessengerState>();

final pushServiceProvider = Provider<PushService>(
  (ref) => Env.firebaseConfigured ? FirebasePushService(ref.watch(apiClientProvider)) : NoopPushService(),
);

/// Notifications push : enregistrement du téléphone auprès du serveur, réception et ouverture.
abstract class PushService {
  /// Appelée quand l'utilisateur touche une notification (route à ouvrir).
  void Function(String route)? onOpenRoute;

  /// Appelée quand un rappel arrive alors que l'app est ouverte.
  VoidCallback? onForegroundMessage;

  Future<void> register();

  Future<void> unregister();
}

/// Push désactivé (Firebase non configuré, tests) : les notifications restent dans l'application.
class NoopPushService extends PushService {
  @override
  Future<void> register() async {}

  @override
  Future<void> unregister() async {}
}

class FirebasePushService extends PushService {
  FirebasePushService(this._api);

  final ApiClient _api;
  bool _listening = false;
  String? _token;

  static Future<void> _ensureInitialized() async {
    if (Firebase.apps.isNotEmpty) return;
    await Firebase.initializeApp(
      options: const FirebaseOptions(
        apiKey: Env.firebaseApiKey,
        appId: Env.firebaseAppId,
        messagingSenderId: Env.firebaseSenderId,
        projectId: Env.firebaseProjectId,
      ),
    );
  }

  String get _platform => Platform.isIOS ? 'ios' : 'android';

  /// Demande l'autorisation, puis envoie le jeton du téléphone au serveur. Une erreur (pas de réseau,
  /// autorisation refusée) n'empêche jamais l'utilisation de l'app.
  @override
  Future<void> register() async {
    try {
      await _ensureInitialized();
      final messaging = FirebaseMessaging.instance;
      final settings = await messaging.requestPermission();
      if (settings.authorizationStatus == AuthorizationStatus.denied) return;

      // Jeton d'enregistrement FCM, accepté par l'API d'envoi HTTP v1 utilisée par le serveur.
      // getToken / onTokenRefresh sont marqués obsolètes dans firebase_messaging 17 au profit de
      // l'identifiant d'installation (register / onRegistered) ; à migrer côté app et serveur ensemble.
      // ignore: deprecated_member_use
      _token = await messaging.getToken();
      if (_token != null) await _api.post('/devices', {'token': _token, 'platform': _platform});

      if (_listening) return;
      _listening = true;
      // ignore: deprecated_member_use
      messaging.onTokenRefresh.listen((token) {
        _token = token;
        _api.post('/devices', {'token': token, 'platform': _platform}).ignore();
      });
      FirebaseMessaging.onMessage.listen((message) {
        onForegroundMessage?.call();
        final title = message.notification?.title;
        if (title != null) {
          scaffoldMessengerKey.currentState?.showSnackBar(
            SnackBar(
              content: Text(title),
              action: SnackBarAction(label: 'Voir', onPressed: () => onOpenRoute?.call(_route(message))),
            ),
          );
        }
      });
      FirebaseMessaging.onMessageOpenedApp.listen((message) => onOpenRoute?.call(_route(message)));
      final initial = await messaging.getInitialMessage();
      if (initial != null) onOpenRoute?.call(_route(initial));
    } catch (e) {
      debugPrint('Notifications push indisponibles : $e');
    }
  }

  /// À la déconnexion : ce téléphone ne reçoit plus les rappels de ce compte.
  @override
  Future<void> unregister() async {
    try {
      // ignore: deprecated_member_use
      final token = _token ?? (Firebase.apps.isEmpty ? null : await FirebaseMessaging.instance.getToken());
      if (token != null) await _api.delete('/devices?token=${Uri.encodeQueryComponent(token)}');
    } catch (e) {
      debugPrint('Désenregistrement push impossible : $e');
    }
  }

  String _route(RemoteMessage message) => message.data['route'] as String? ?? '/staff/notifications';
}
