import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_exception.dart';
import '../data/auth_repository.dart';
import '../data/models.dart';

/// Session courante : `null` = non connecté.
final sessionProvider = AsyncNotifierProvider<SessionController, AppUser?>(SessionController.new);

class SessionController extends AsyncNotifier<AppUser?> {
  AuthRepository get _repo => ref.read(authRepositoryProvider);

  @override
  Future<AppUser?> build() async {
    try {
      return await _repo.restoreSession();
    } on ApiException catch (e) {
      // Jeton expiré ou révoqué : on repart d'une session vide.
      if (e.isUnauthenticated || e.statusCode == 403) {
        await _repo.logout().catchError((_) {});
        return null;
      }
      rethrow;
    }
  }

  /// Les erreurs sont relancées pour être affichées par le formulaire.
  Future<void> login(String identifier, String password) async {
    final user = await _repo.login(identifier: identifier, password: password);
    state = AsyncData(user);
  }

  Future<void> logout() async {
    await _repo.logout().catchError((_) {});
    state = const AsyncData(null);
  }
}
