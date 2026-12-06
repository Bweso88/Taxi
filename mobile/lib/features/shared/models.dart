import '../../core/api/api_client.dart';
import '../../core/format/formatters.dart';

/// Référence courte vers un véhicule ou un chauffeur.
class Ref {
  const Ref(this.id, this.label);

  final int id;
  final String label;

  static Ref? fromJson(Object? json, String labelKey) =>
      json is Map ? Ref(asInt(json['id']), (json[labelKey] ?? '').toString()) : null;
}

class Vehicle {
  Vehicle({
    required this.id,
    required this.plateNumber,
    required this.brand,
    required this.model,
    required this.status,
    required this.statusLabel,
    required this.fuelType,
    required this.fuelTypeLabel,
    required this.mileage,
    this.color,
    this.year,
    this.vin,
    this.acquiredOn,
    this.purchasePrice,
    this.notes,
    this.currentDriver,
    this.stats = const {},
  });

  factory Vehicle.fromJson(Json j) => Vehicle(
    id: asInt(j['id']),
    plateNumber: j['plate_number'] as String,
    brand: j['brand'] as String,
    model: j['model'] as String,
    status: j['status'] as String,
    statusLabel: j['status_label'] as String,
    fuelType: j['fuel_type'] as String,
    fuelTypeLabel: j['fuel_type_label'] as String,
    mileage: asInt(j['mileage']),
    color: j['color'] as String?,
    year: j['year'] == null ? null : asInt(j['year']),
    vin: j['vin'] as String?,
    acquiredOn: j['acquired_on'] as String?,
    purchasePrice: j['purchase_price'] == null ? null : asInt(j['purchase_price']),
    notes: j['notes'] as String?,
    currentDriver: Ref.fromJson(j['current_driver'], 'name'),
    stats: {for (final e in ((j['stats'] as Map?) ?? {}).entries) e.key.toString(): asInt(e.value)},
  );

  final int id;
  final String plateNumber;
  final String brand;
  final String model;
  final String status;
  final String statusLabel;
  final String fuelType;
  final String fuelTypeLabel;
  final int mileage;
  final String? color;
  final int? year;
  final String? vin;
  final String? acquiredOn;
  final int? purchasePrice;
  final String? notes;
  final Ref? currentDriver;
  final Map<String, int> stats;

  String get label => '$brand $model';
  bool get isDown => const {'broken', 'maintenance', 'immobilized'}.contains(status);
}

class Driver {
  Driver({
    required this.id,
    required this.firstName,
    required this.lastName,
    required this.phone,
    required this.status,
    required this.statusLabel,
    required this.commissionRate,
    required this.hasCustomRate,
    required this.hasAccount,
    this.email,
    this.address,
    this.idNumber,
    this.licenseNumber,
    this.licenseExpiresOn,
    this.hiredOn,
    this.paymentMethod,
    this.paymentMethodLabel,
    this.paymentAccount,
    this.currentVehicle,
    this.stats = const {},
  });

  factory Driver.fromJson(Json j) {
    final v = j['current_vehicle'];
    return Driver(
      id: asInt(j['id']),
      firstName: j['first_name'] as String,
      lastName: j['last_name'] as String,
      phone: j['phone'] as String,
      status: j['status'] as String,
      statusLabel: j['status_label'] as String,
      commissionRate: asDouble(j['commission_rate']) ?? 25,
      hasCustomRate: j['has_custom_rate'] == true,
      hasAccount: j['has_account'] == true,
      email: j['email'] as String?,
      address: j['address'] as String?,
      idNumber: j['id_number'] as String?,
      licenseNumber: j['license_number'] as String?,
      licenseExpiresOn: j['license_expires_on'] as String?,
      hiredOn: j['hired_on'] as String?,
      paymentMethod: j['payment_method'] as String?,
      paymentMethodLabel: j['payment_method_label'] as String?,
      paymentAccount: j['payment_account'] as String?,
      currentVehicle: v is Map ? AssignedVehicle.fromJson(v.cast<String, dynamic>()) : null,
      stats: {for (final e in ((j['stats'] as Map?) ?? {}).entries) e.key.toString(): asInt(e.value)},
    );
  }

  final int id;
  final String firstName;
  final String lastName;
  final String phone;
  final String status;
  final String statusLabel;
  final double commissionRate;
  final bool hasCustomRate;
  final bool hasAccount;
  final String? email;
  final String? address;
  final String? idNumber;
  final String? licenseNumber;
  final String? licenseExpiresOn;
  final String? hiredOn;
  final String? paymentMethod;
  final String? paymentMethodLabel;
  final String? paymentAccount;
  final AssignedVehicle? currentVehicle;
  final Map<String, int> stats;

  String get fullName => '$firstName $lastName'.trim();
  String get rateLabel => '${commissionRate.toStringAsFixed(commissionRate % 1 == 0 ? 0 : 1)} %';
}

class AssignedVehicle {
  AssignedVehicle({
    required this.id,
    required this.plateNumber,
    required this.brand,
    required this.model,
    required this.mileage,
  });

  factory AssignedVehicle.fromJson(Json j) => AssignedVehicle(
    id: asInt(j['id']),
    plateNumber: j['plate_number'] as String,
    brand: j['brand'] as String,
    model: j['model'] as String,
    mileage: asInt(j['mileage']),
  );

  final int id;
  final String plateNumber;
  final String brand;
  final String model;
  final int mileage;
}

class Revenue {
  Revenue({
    required this.id,
    required this.date,
    required this.vehicle,
    required this.driver,
    required this.amount,
    required this.remitted,
    required this.outstanding,
    required this.driverShare,
    required this.ownerShare,
    required this.commissionRate,
    required this.status,
    required this.statusLabel,
    this.periodStart,
    this.envelopes = 1,
    this.distance,
    this.comment,
    this.startMileage,
    this.endMileage,
  });

  factory Revenue.fromJson(Json j) => Revenue(
    id: asInt(j['id']),
    date: j['date'] as String,
    vehicle: Ref.fromJson(j['vehicle'], 'plate_number')!,
    driver: Ref.fromJson(j['driver'], 'name')!,
    amount: asInt(j['amount']),
    remitted: asInt(j['remitted_amount']),
    outstanding: asInt(j['outstanding']),
    driverShare: asInt(j['driver_share']),
    ownerShare: asInt(j['owner_share']),
    commissionRate: asDouble(j['commission_rate']) ?? 25,
    status: j['status'] as String,
    statusLabel: j['status_label'] as String,
    periodStart: j['period_start'] as String?,
    envelopes: j['envelopes'] == null ? 1 : asInt(j['envelopes']),
    distance: j['distance'] == null ? null : asInt(j['distance']),
    comment: j['comment'] as String?,
    startMileage: j['start_mileage'] == null ? null : asInt(j['start_mileage']),
    endMileage: j['end_mileage'] == null ? null : asInt(j['end_mileage']),
  );

  final int id;
  final String date;
  final Ref vehicle;
  final Ref driver;
  final int amount;
  final int remitted;
  final int outstanding;
  final int driverShare;
  final int ownerShare;
  final double commissionRate;
  final String status;
  final String statusLabel;
  final int? distance;
  final String? comment;
  final int? startMileage;
  final int? endMileage;

  /// Premier jour couvert par une remise d'enveloppes (null = une seule journée).
  final String? periodStart;
  final int envelopes;

  bool get isPeriod => periodStart != null && periodStart != date;

  /// « Sem. du 7 au 13 déc. · 6 enveloppes » ou « 28 nov. ».
  String get periodLabel => isPeriod
      ? 'Du ${shortDate(periodStart)} au ${shortDate(date)} · $envelopes enveloppe${envelopes > 1 ? 's' : ''}'
      : shortDate(date);

  bool get isDeclared => status == 'declared';
  bool get isCancelled => status == 'cancelled';
}

class Expense {
  Expense({
    required this.id,
    required this.date,
    required this.label,
    required this.amount,
    required this.categoryName,
    required this.groupLabel,
    required this.group,
    required this.status,
    this.vehicle,
    this.supplier,
    this.liters,
    this.hasReceipt = false,
  });

  factory Expense.fromJson(Json j) {
    final c = (j['category'] as Map).cast<String, dynamic>();
    return Expense(
      id: asInt(j['id']),
      date: j['date'] as String,
      label: j['label'] as String,
      amount: asInt(j['amount']),
      categoryName: (c['name'] ?? '') as String,
      groupLabel: (c['group_label'] ?? '') as String,
      group: (c['group'] ?? '') as String,
      status: j['status'] as String,
      vehicle: Ref.fromJson(j['vehicle'], 'plate_number'),
      supplier: j['supplier'] as String?,
      liters: asDouble(j['liters']),
      hasReceipt: j['has_receipt'] == true,
    );
  }

  final int id;
  final String date;
  final String label;
  final int amount;
  final String categoryName;
  final String groupLabel;
  final String group;
  final String status;
  final Ref? vehicle;
  final String? supplier;
  final double? liters;
  final bool hasReceipt;
}

class ExpenseCategory {
  ExpenseCategory(this.id, this.name, this.group, this.groupLabel);

  factory ExpenseCategory.fromJson(Json j) =>
      ExpenseCategory(asInt(j['id']), j['name'] as String, j['group'] as String, j['group_label'] as String);

  final int id;
  final String name;
  final String group;
  final String groupLabel;
}

class DriverTransaction {
  DriverTransaction({
    required this.id,
    required this.date,
    required this.type,
    required this.typeLabel,
    required this.isDebit,
    required this.isSystem,
    required this.amount,
    required this.status,
    required this.statusLabel,
    this.driver,
    this.reason,
    this.dueOn,
    this.repaid,
    this.remaining,
  });

  factory DriverTransaction.fromJson(Json j) => DriverTransaction(
    id: asInt(j['id']),
    date: j['date'] as String,
    type: j['type'] as String,
    typeLabel: j['type_label'] as String,
    isDebit: j['is_debit'] == true,
    isSystem: j['is_system'] == true,
    amount: asInt(j['amount']),
    status: j['status'] as String,
    statusLabel: j['status_label'] as String,
    driver: Ref.fromJson(j['driver'], 'name'),
    reason: j['reason'] as String?,
    dueOn: j['due_on'] as String?,
    repaid: j['repaid'] == null ? null : asInt(j['repaid']),
    remaining: j['remaining'] == null ? null : asInt(j['remaining']),
  );

  final int id;
  final String date;
  final String type;
  final String typeLabel;
  final bool isDebit;
  final bool isSystem;
  final int amount;
  final String status;
  final String statusLabel;
  final Ref? driver;
  final String? reason;
  final String? dueOn;
  final int? repaid;
  final int? remaining;

  bool get isPending => status == 'requested';
}

/// Créance encore ouverte d'un chauffeur (avec part remboursée).
class DebtItem {
  DebtItem({
    required this.id,
    required this.date,
    required this.typeLabel,
    required this.amount,
    required this.repaid,
    required this.remaining,
    this.reason,
    this.dueOn,
  });

  factory DebtItem.fromJson(Json j) => DebtItem(
    id: asInt(j['id']),
    date: j['date'] as String,
    typeLabel: j['type_label'] as String,
    amount: asInt(j['amount']),
    repaid: asInt(j['repaid']),
    remaining: asInt(j['remaining']),
    reason: j['reason'] as String?,
    dueOn: j['due_on'] as String?,
  );

  final int id;
  final String date;
  final String typeLabel;
  final int amount;
  final int repaid;
  final int remaining;
  final String? reason;
  final String? dueOn;
}

class DriverDebt {
  DriverDebt({required this.driver, required this.balance, required this.items});

  factory DriverDebt.fromJson(Json j) => DriverDebt(
    driver: Ref.fromJson(j['driver'], 'name')!,
    balance: asInt(j['balance']),
    items: [for (final i in (j['items'] as List)) DebtItem.fromJson((i as Map).cast<String, dynamic>())],
  );

  final Ref driver;
  final int balance;
  final List<DebtItem> items;
}

class Payment {
  Payment({
    required this.id,
    required this.paidOn,
    required this.amount,
    required this.methodLabel,
    required this.receiptNumber,
    required this.status,
    this.reference,
    this.period,
    this.driver,
  });

  factory Payment.fromJson(Json j) => Payment(
    id: asInt(j['id']),
    paidOn: j['paid_on'] as String,
    amount: asInt(j['amount']),
    methodLabel: j['method_label'] as String,
    receiptNumber: j['receipt_number'] as String,
    status: j['status'] as String,
    reference: j['reference'] as String?,
    period: j['period'] as String?,
    driver: Ref.fromJson(j['driver'], 'name'),
  );

  final int id;
  final String paidOn;
  final int amount;
  final String methodLabel;
  final String receiptNumber;
  final String status;
  final String? reference;
  final String? period;
  final Ref? driver;
}

/// Rémunération d'un mois : validée (payroll) ou prévisionnelle (preview).
class PayrollLine {
  PayrollLine({
    required this.driver,
    required this.validated,
    required this.grossRevenue,
    required this.commission,
    required this.deductions,
    required this.net,
    required this.paid,
    required this.remaining,
    required this.carriedDebt,
    required this.unremitted,
    required this.eligibleDebt,
    required this.pendingDeclarations,
    this.payrollId,
    this.statusLabel,
    this.status,
    this.payments = const [],
  });

  /// Ligne de GET /payrolls (validée ou non).
  factory PayrollLine.fromRow(Json row) {
    final driver = Ref.fromJson(row['driver'], 'name')!;
    if (row['validated'] == true) {
      return PayrollLine.fromPayroll((row['payroll'] as Map).cast<String, dynamic>(), driver: driver);
    }
    return PayrollLine.fromPreview((row['preview'] as Map).cast<String, dynamic>(), driver: driver);
  }

  factory PayrollLine.fromPayroll(Json p, {Ref? driver}) {
    final details = (p['details'] as Map?)?.cast<String, dynamic>() ?? const {};
    return PayrollLine(
      driver: driver ?? Ref.fromJson(p['driver'], 'name')!,
      validated: true,
      payrollId: asInt(p['id']),
      grossRevenue: asInt(p['gross_revenue']),
      commission: asInt(p['commission']),
      deductions: asInt(p['deductions']),
      net: asInt(p['net']),
      paid: asInt(p['paid']),
      remaining: asInt(p['remaining']),
      carriedDebt: asInt(p['carried_debt']),
      unremitted: asInt(details['unremitted']),
      eligibleDebt: asInt(details['eligible_debt']),
      pendingDeclarations: 0,
      status: p['status'] as String?,
      statusLabel: p['status_label'] as String?,
      payments: [
        for (final x in (p['payments'] as List? ?? const [])) Payment.fromJson((x as Map).cast<String, dynamic>()),
      ],
    );
  }

  factory PayrollLine.fromPreview(Json b, {required Ref driver}) => PayrollLine(
    driver: driver,
    validated: false,
    grossRevenue: asInt(b['gross_revenue']),
    commission: asInt(b['commission']),
    deductions: asInt(b['deductions']),
    net: asInt(b['net']),
    paid: 0,
    remaining: asInt(b['net']),
    carriedDebt: asInt(b['carried_debt']),
    unremitted: asInt(b['unremitted']),
    eligibleDebt: asInt(b['eligible_debt']),
    pendingDeclarations: asInt(b['pending_declarations']),
    statusLabel: 'Prévisionnel',
  );

  final Ref driver;
  final bool validated;
  final int? payrollId;
  final int grossRevenue;
  final int commission;
  final int deductions;
  final int net;
  final int paid;
  final int remaining;
  final int carriedDebt;
  final int unremitted;
  final int eligibleDebt;
  final int pendingDeclarations;
  final String? status;
  final String? statusLabel;
  final List<Payment> payments;
}

class Alert {
  Alert({
    required this.type,
    required this.severity,
    required this.title,
    this.key = '',
    this.detail,
    this.amount,
    this.vehicleId,
    this.driverId,
  });

  factory Alert.fromJson(Json j) => Alert(
    type: j['type'] as String,
    severity: j['severity'] as String,
    title: j['title'] as String,
    key: (j['key'] ?? '') as String,
    detail: j['detail'] as String?,
    amount: j['amount'] == null ? null : asInt(j['amount']),
    vehicleId: j['vehicle_id'] == null ? null : asInt(j['vehicle_id']),
    driverId: j['driver_id'] == null ? null : asInt(j['driver_id']),
  );

  final String type;
  final String severity;
  final String title;

  /// Clé stable de l'alerte (masquage par l'utilisateur).
  final String key;
  final String? detail;
  final int? amount;
  final int? vehicleId;
  final int? driverId;
}

class MaintenanceRecord {
  MaintenanceRecord({
    required this.id,
    required this.typeLabel,
    required this.performedOn,
    required this.description,
    this.systemLabel,
    this.partName,
    this.quantity = 1,
    this.mileage,
    this.cost,
    this.garage,
    this.nextDueOn,
    this.nextDueMileage,
  });

  factory MaintenanceRecord.fromJson(Json j) => MaintenanceRecord(
    id: asInt(j['id']),
    typeLabel: j['type_label'] as String,
    performedOn: j['performed_on'] as String,
    description: j['description'] as String,
    systemLabel: j['system_label'] as String?,
    partName: j['part_name'] as String?,
    quantity: j['quantity'] == null ? 1 : asInt(j['quantity']),
    mileage: j['mileage'] == null ? null : asInt(j['mileage']),
    cost: j['cost'] == null ? null : asInt(j['cost']),
    garage: j['garage'] as String?,
    nextDueOn: j['next_due_on'] as String?,
    nextDueMileage: j['next_due_mileage'] == null ? null : asInt(j['next_due_mileage']),
  );

  final int id;
  final String typeLabel;
  final String performedOn;
  final String description;
  final String? systemLabel;
  final String? partName;
  final int quantity;
  final int? mileage;
  final int? cost;
  final String? garage;
  final String? nextDueOn;
  final int? nextDueMileage;
}

/// Liste paginée + synthèse renvoyée par l'API.
class PageResult<T> {
  PageResult(this.items, this.summary);

  final List<T> items;
  final Json summary;
}

List<T> mapList<T>(Object? list, T Function(Json) fromJson) => [
  for (final item in (list as List? ?? const [])) fromJson((item as Map).cast<String, dynamic>()),
];

/// Objet JSON ; une liste vide (ex. « [] » renvoyé par PHP pour un tableau associatif vide) ou une
/// valeur absente donnent un objet vide au lieu de faire planter l'écran.
Json asJson(Object? value) => value is Map ? value.cast<String, dynamic>() : <String, dynamic>{};

/// Liste JSON, qu'elle soit renvoyée telle quelle ou enveloppée dans `{ "data": [...] }`.
List<Object?> unwrapList(Object? value) => switch (value) {
  final List<Object?> list => list,
  final Map<Object?, Object?> map when map['data'] is List => map['data']! as List<Object?>,
  _ => const [],
};
