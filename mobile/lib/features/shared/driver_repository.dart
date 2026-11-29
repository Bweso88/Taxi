import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_client.dart';
import 'models.dart';

final driverRepositoryProvider = Provider<DriverRepository>((ref) => DriverRepository(ref.watch(apiClientProvider)));

/// Espace chauffeur : l'API déduit le chauffeur du jeton.
class DriverRepository {
  DriverRepository(this._api);

  final ApiClient _api;

  Future<Json> dashboard() async => asJson((await _api.get('/me/dashboard'))['data']);

  Future<PageResult<Revenue>> revenues(String period) async {
    final json = await _api.get('/me/revenues', query: {'period': period});
    return PageResult(mapList(json['data'], Revenue.fromJson), asJson(json['summary']));
  }

  Future<void> declareRevenue(Map<String, dynamic> data) => _api.post('/me/revenues', data);

  Future<Json> finances(String period) async =>
      asJson((await _api.get('/me/finances', query: {'period': period}))['data']);

  Future<void> requestAdvance(Map<String, dynamic> data) => _api.post('/me/advance-requests', data);

  Future<Json?> vehicle() async {
    final data = (await _api.get('/me/vehicle'))['data'];
    return data == null ? null : asJson(data);
  }

  Future<String> receiptLink(int paymentId) async =>
      (await _api.get('/payments/$paymentId/receipt-link'))['url'] as String;
}
