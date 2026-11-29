import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/token_storage.dart';
import 'models.dart';

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => ApiAuthRepository(ref.watch(apiClientProvider), ref.watch(tokenStorageProvider)),
);

abstract interface class AuthRepository {
  Future<AppUser?> restoreSession();
  Future<AppUser> login({required String identifier, required String password});
  Future<AppUser> me();
  Future<void> logout();
}

class ApiAuthRepository implements AuthRepository {
  ApiAuthRepository(this._api, this._storage);

  final ApiClient _api;
  final TokenStorage _storage;

  @override
  Future<AppUser?> restoreSession() async {
    if (await _storage.read() == null) return null;
    return me();
  }

  @override
  Future<AppUser> login({required String identifier, required String password}) async {
    final json = await _api.post('/auth/login', {
      'identifier': identifier,
      'password': password,
      'device_name': 'mobile',
    });
    await _storage.write(json['token'] as String);
    return AppUser.fromProfile(json);
  }

  @override
  Future<AppUser> me() async => AppUser.fromProfile(await _api.get('/me'));

  @override
  Future<void> logout() async {
    try {
      await _api.post('/auth/logout');
    } finally {
      await _storage.clear();
    }
  }
}
