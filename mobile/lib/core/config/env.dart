/// Configuration injectée à la compilation :
/// `flutter run --dart-define=API_BASE_URL=https://api.exemple.cg/api/v1`
abstract final class Env {
  /// Par défaut : backend local vu depuis l'émulateur Android (10.0.2.2 = machine hôte).
  static const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000/api/v1');

  static const appName = 'TAXI MANAGER';

  // Notifications push (Firebase). Valeurs du projet Firebase, fournies à la compilation par Codemagic :
  // --dart-define=FIREBASE_API_KEY=… etc. Sans elles, le push est désactivé (notifications dans l'app).
  static const firebaseApiKey = String.fromEnvironment('FIREBASE_API_KEY');
  static const firebaseAppId = String.fromEnvironment('FIREBASE_APP_ID');
  static const firebaseSenderId = String.fromEnvironment('FIREBASE_MESSAGING_SENDER_ID');
  static const firebaseProjectId = String.fromEnvironment('FIREBASE_PROJECT_ID');

  static bool get firebaseConfigured =>
      firebaseApiKey != '' && firebaseAppId != '' && firebaseSenderId != '' && firebaseProjectId != '';
  static const tagline = 'Gérez vos taxis. Maîtrisez vos revenus.';
}
