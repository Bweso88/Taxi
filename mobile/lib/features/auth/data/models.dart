import '../../../core/api/api_client.dart';
import '../../shared/models.dart';

enum AppRole {
  admin('Administrateur'),
  manager('Gestionnaire'),
  viewer('Lecteur'),
  driver('Chauffeur');

  const AppRole(this.label);

  final String label;

  static AppRole parse(String value) => AppRole.values.firstWhere((r) => r.name == value, orElse: () => AppRole.driver);
}

/// Utilisateur connecté et paramètres utiles à l'app.
class AppUser {
  AppUser({
    required this.id,
    required this.name,
    required this.role,
    this.email,
    this.phone,
    this.driver,
    this.managerPhone,
    this.trackingEnabled = false,
  });

  factory AppUser.fromProfile(Json json) {
    final user = asJson(json['user']);
    final settings = asJson(json['settings']);
    return AppUser(
      id: user['id'] as int,
      name: user['name'] as String,
      role: AppRole.parse(user['role'] as String),
      email: user['email'] as String?,
      phone: user['phone'] as String?,
      driver: json['driver'] == null ? null : Driver.fromJson(asJson(json['driver'])),
      managerPhone: settings['manager_phone'] as String?,
      trackingEnabled: settings['tracking_enabled'] == true,
    );
  }

  final int id;
  final String name;
  final AppRole role;
  final String? email;
  final String? phone;
  final Driver? driver;
  final String? managerPhone;

  /// Suivi de position des chauffeurs activé par le propriétaire.
  final bool trackingEnabled;

  bool get isStaff => role != AppRole.driver;
  bool get isAdmin => role == AppRole.admin;

  /// Peut saisir des opérations (propriétaire, gestionnaire). Le lecteur consulte seulement.
  bool get canOperate => role == AppRole.admin || role == AppRole.manager;
}
