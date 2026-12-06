import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_client.dart';
import '../../core/format/formatters.dart';
import 'models.dart';

final staffRepositoryProvider = Provider<StaffRepository>((ref) => StaffRepository(ref.watch(apiClientProvider)));

/// Accès à l'API pour le propriétaire et les gestionnaires.
class StaffRepository {
  StaffRepository(this._api);

  final ApiClient _api;

  // Tableau de bord, alertes, rapports
  Future<Json> dashboard(String period) async =>
      asJson((await _api.get('/dashboard', query: {'period': period}))['data']);

  Future<List<Alert>> alerts() async => mapList((await _api.get('/alerts'))['data'], Alert.fromJson);

  /// Masque des alertes pour l'utilisateur connecté (les données ne sont pas modifiées).
  Future<void> dismissAlerts(List<String> keys) => _api.post('/alerts/dismiss', {'keys': keys});

  Future<void> restoreAlerts() => _api.post('/alerts/restore');

  Future<Json> report(String type, String period) async =>
      asJson((await _api.get('/reports/$type', query: {'period': period}))['data']);

  Future<String> reportLink(String type, String period, String format) async =>
      (await _api.get('/reports/$type/link', query: {'period': period, 'format': format}))['url'] as String;

  // Flotte
  Future<List<Vehicle>> vehicles(String period) async =>
      mapList((await _api.get('/vehicles', query: {'period': period}))['data'], Vehicle.fromJson);

  Future<Vehicle> vehicle(int id) async => Vehicle.fromJson(asJson((await _api.get('/vehicles/$id'))['data']));

  Future<Json> vehicleFinancials(int id, String period) async =>
      asJson((await _api.get('/vehicles/$id/financials', query: {'period': period}))['data']);

  Future<Json> vehicleHistory(int id) => _api.get('/vehicles/$id/history');

  Future<Vehicle> saveVehicle(Map<String, dynamic> data, {int? id, String? photoPath}) async {
    final path = id == null ? '/vehicles' : '/vehicles/$id';
    final json = photoPath != null
        ? await _api.postMultipart(path, data, {'photo': photoPath})
        : (id == null ? await _api.post(path, data) : await _api.patch(path, data));
    return Vehicle.fromJson(asJson(json['data']));
  }

  Future<void> changeVehicleStatus(int id, String status, {String? reason}) =>
      _api.post('/vehicles/$id/status', {'status': status, 'reason': reason});

  Future<void> assignDriver(int vehicleId, int driverId, String startsOn) =>
      _api.post('/vehicles/$vehicleId/assignments', {'driver_id': driverId, 'starts_on': startsOn});

  Future<List<Driver>> drivers(String period) async =>
      mapList((await _api.get('/drivers', query: {'period': period}))['data'], Driver.fromJson);

  Future<Driver> driver(int id) async => Driver.fromJson(asJson((await _api.get('/drivers/$id'))['data']));

  Future<Json> driverFinancials(int id) => _api.get('/drivers/$id/financials');

  Future<Driver> saveDriver(Map<String, dynamic> data, {int? id}) async {
    final json = id == null ? await _api.post('/drivers', data) : await _api.patch('/drivers/$id', data);
    return Driver.fromJson(asJson(json['data']));
  }

  // Recettes
  Future<PageResult<Revenue>> revenues({required String period, String? status, int? vehicleId, int? driverId}) async {
    final json = await _api.get(
      '/revenues',
      query: {'period': period, 'status': status, 'vehicle_id': vehicleId, 'driver_id': driverId, 'per_page': 100},
    );
    return PageResult(mapList(json['data'], Revenue.fromJson), asJson(json['summary']));
  }

  Future<Revenue> recordRevenue(Map<String, dynamic> data) async =>
      Revenue.fromJson(asJson((await _api.post('/revenues', data))['data']));

  Future<void> validateRevenue(int id, {int? remitted}) =>
      _api.post('/revenues/$id/validate', {'remitted_amount': ?remitted});

  Future<void> remitRevenue(int id, int amount) => _api.post('/revenues/$id/remit', {'amount': amount});

  Future<void> cancelRevenue(int id, String reason) => _api.post('/revenues/$id/cancel', {'reason': reason});

  // Dépenses
  Future<PageResult<Expense>> expenses({required String period, int? vehicleId}) async {
    final json = await _api.get('/expenses', query: {'period': period, 'vehicle_id': vehicleId, 'per_page': 100});
    return PageResult(mapList(json['data'], Expense.fromJson), asJson(json['summary']));
  }

  Future<List<ExpenseCategory>> expenseCategories() async =>
      mapList((await _api.get('/expense-categories'))['data'], ExpenseCategory.fromJson);

  Future<void> recordExpense(Map<String, dynamic> data, {String? receiptPath}) => receiptPath != null
      ? _api.postMultipart('/expenses', data, {'receipt': receiptPath})
      : _api.post('/expenses', data);

  Future<void> approveExpense(int id) => _api.post('/expenses/$id/approve');

  Future<void> cancelExpense(int id, String reason) => _api.post('/expenses/$id/cancel', {'reason': reason});

  // Avances, prêts, dettes
  Future<(List<DriverDebt>, Json)> debts() async {
    final json = await _api.get('/driver-debts');
    return (mapList(json['data'], DriverDebt.fromJson), asJson(json['summary']));
  }

  Future<List<DriverTransaction>> transactions({String? status, int? driverId}) async => mapList(
    (await _api.get('/driver-transactions', query: {'status': status, 'driver_id': driverId, 'per_page': 100}))['data'],
    DriverTransaction.fromJson,
  );

  Future<DriverTransaction> recordTransaction(Map<String, dynamic> data) async =>
      DriverTransaction.fromJson(asJson((await _api.post('/driver-transactions', data))['data']));

  Future<void> approveTransaction(int id) => _api.post('/driver-transactions/$id/approve');

  Future<void> rejectTransaction(int id, String reason) =>
      _api.post('/driver-transactions/$id/reject', {'reason': reason});

  Future<void> cancelTransaction(int id, String reason) =>
      _api.post('/driver-transactions/$id/cancel', {'reason': reason});

  // Rémunérations
  Future<(List<PayrollLine>, Json)> payrolls(String period) async {
    final json = await _api.get('/payrolls', query: {'period': period});
    return (mapList(json['data'], PayrollLine.fromRow), asJson(json['summary']));
  }

  Future<void> validatePayroll(int driverId, String period) =>
      _api.post('/payrolls', {'driver_id': driverId, 'period': period});

  Future<Payment> pay(int payrollId, Map<String, dynamic> data) async =>
      Payment.fromJson(asJson((await _api.post('/payrolls/$payrollId/payments', data))['data']));

  Future<String> receiptLink(int paymentId) async =>
      (await _api.get('/payments/$paymentId/receipt-link'))['url'] as String;

  Future<void> closeMonth(String period) => _api.post('/closures', {'period': period});

  // Maintenance
  Future<List<MaintenanceRecord>> maintenance(int vehicleId) async =>
      mapList((await _api.get('/maintenance', query: {'vehicle_id': vehicleId}))['data'], MaintenanceRecord.fromJson);

  Future<Json> maintenanceSummary(String period) async =>
      asJson((await _api.get('/maintenance/summary', query: {'period': period}))['data']);

  Future<void> recordMaintenance(int vehicleId, Map<String, dynamic> data) =>
      _api.post('/vehicles/$vehicleId/maintenance', data);

  // Vidanges, assurances, notifications
  Future<List<Json>> oilChanges() async => [
    for (final r in unwrapList((await _api.get('/oil-changes'))['data'])) asJson(r),
  ];

  Future<void> setOilDay(int vehicleId, int? day) =>
      _api.patch('/vehicles/$vehicleId/oil-schedule', {'oil_change_day': day});

  Future<List<Json>> insurances() async => [
    for (final r in unwrapList((await _api.get('/insurances'))['data'])) asJson(r),
  ];

  Future<List<Json>> vehicleInsurances(int vehicleId) async => [
    for (final r in unwrapList((await _api.get('/vehicles/$vehicleId/insurances'))['data'])) asJson(r),
  ];

  Future<void> recordInsurance(int vehicleId, Map<String, dynamic> data) =>
      _api.post('/vehicles/$vehicleId/insurances', data);

  Future<Json> notifications() => _api.get('/notifications');

  Future<int> unreadNotifications() async => asInt((await _api.get('/notifications/unread'))['unread']);

  Future<void> markNotificationsRead() => _api.post('/notifications/read-all');

  // Dettes de l'entreprise (créanciers)
  Future<Json> businessDebts() => _api.get('/business-debts');

  Future<Json> businessDebt(int id) async => asJson((await _api.get('/business-debts/$id'))['data']);

  Future<Json> recordBusinessDebt(Map<String, dynamic> data) async =>
      asJson((await _api.post('/business-debts', data))['data']);

  Future<void> payBusinessDebt(int id, Map<String, dynamic> data) => _api.post('/business-debts/$id/payments', data);

  Future<void> cancelBusinessDebtPayment(int paymentId, String reason) =>
      _api.post('/business-debt-payments/$paymentId/cancel', {'reason': reason});

  // Paramètres
  Future<Json> settings() async => asJson((await _api.get('/settings'))['data']);

  Future<void> updateSettings(Map<String, dynamic> data) => _api.patch('/settings', data);
}

/// Comptes du personnel (propriétaire uniquement).
extension StaffUsers on StaffRepository {
  Future<List<Json>> users() async => [for (final u in ((await _api.get('/users'))['data'] as List)) asJson(u)];

  Future<void> createUser(Map<String, dynamic> data) => _api.post('/users', data);

  Future<void> updateUser(int id, Map<String, dynamic> data) => _api.patch('/users/$id', data);
}
