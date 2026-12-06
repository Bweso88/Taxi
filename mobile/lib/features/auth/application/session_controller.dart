import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/push/push_service.dart';
import '../../tracking/tracking_controller.dart';
import '../data/auth_repository.dart';
import '../data/models.dart';

/// Session courante : `null` = non connecté.
final sessionProvider = AsyncNotifierProvider<SessionController, AppUser?>(SessionController.new);

class SessionController extends AsyncNotifier<AppUser?> {
  AuthRepository get _repo => ref.read(authRepositoryProvider);

  @override
  Future<AppUser?> build() async {
    try {
      final user = await _repo.restoreSession();
      _registerPush(user);
      return user;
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
    _registerPush(user);
  }

  Future<void> logout() async {
    await ref.read(pushServiceProvider).unregister();
    // Un chauffeur qui se déconnecte en service arrête de partager sa position.
    final isDriver = state.value?.role == AppRole.driver;
    if (isDriver && (ref.read(trackingProvider).value?.inShift ?? false)) {
      await ref.read(trackingProvider.notifier).endShift().catchError((_) {});
    }
    await _repo.logout().catchError((_) {});
    state = const AsyncData(null);
  }

  /// Les rappels (assurances, vidanges, échéances) sont envoyés au personnel, pas aux chauffeurs.
  void _registerPush(AppUser? user) {
    if (user != null && user.isStaff) unawaited(ref.read(pushServiceProvider).register());
  }
}
