import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../config/env.dart';
import '../storage/token_storage.dart';
import 'api_exception.dart';

final tokenStorageProvider = Provider<TokenStorage>((ref) => SecureTokenStorage());

final dioProvider = Provider<Dio>((ref) {
  final storage = ref.watch(tokenStorageProvider);
  final dio = Dio(
    BaseOptions(
      baseUrl: Env.apiBaseUrl,
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
    ),
  );
  dio.interceptors.add(
    InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await storage.read();
        if (token != null) options.headers['Authorization'] = 'Bearer $token';
        handler.next(options);
      },
    ),
  );
  return dio;
});

final apiClientProvider = Provider<ApiClient>((ref) => ApiClient(ref.watch(dioProvider)));

typedef Json = Map<String, dynamic>;

/// Fine surcouche de Dio qui convertit toutes les erreurs en [ApiException].
class ApiClient {
  ApiClient(this._dio);

  final Dio _dio;

  Future<Json> get(String path, {Map<String, dynamic>? query}) =>
      _send(() => _dio.get<Json>(path, queryParameters: _clean(query)));

  Future<Json> post(String path, [Map<String, dynamic>? body]) =>
      _send(() => _dio.post<Json>(path, data: _clean(body)));

  Future<Json> patch(String path, [Map<String, dynamic>? body]) =>
      _send(() => _dio.patch<Json>(path, data: _clean(body)));

  /// Envoi multipart (justificatif, photo). [files] : champ → chemin local.
  Future<Json> postMultipart(String path, Map<String, dynamic> fields, Map<String, String> files) async {
    final form = FormData.fromMap({
      ..._clean(fields)!,
      for (final entry in files.entries) entry.key: await MultipartFile.fromFile(entry.value),
    });
    return _send(() => _dio.post<Json>(path, data: form));
  }

  Future<void> delete(String path) => _send(() => _dio.delete<Json>(path));

  /// Supprime les valeurs nulles (champs facultatifs non renseignés).
  Map<String, dynamic>? _clean(Map<String, dynamic>? data) =>
      data == null ? null : (Map.of(data)..removeWhere((_, v) => v == null));

  Future<Json> _send(Future<Response<Json>> Function() request) async {
    try {
      final response = await request();
      return response.data ?? const {};
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }
}
