import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';

/// Position reçue du téléphone.
class TrackedPosition {
  TrackedPosition({
    required this.latitude,
    required this.longitude,
    required this.recordedAt,
    this.accuracy,
    this.speed,
  });

  final double latitude;
  final double longitude;
  final double? accuracy;
  final double? speed;
  final DateTime recordedAt;

  Map<String, dynamic> toJson() => {
    'latitude': latitude,
    'longitude': longitude,
    'accuracy': accuracy,
    'speed': speed,
    'recorded_at': recordedAt.toUtc().toIso8601String(),
  };
}

final locationTrackerProvider = Provider<LocationTracker>((ref) => GeolocatorTracker());

/// Accès au GPS du téléphone (remplacé par un faux dans les tests).
abstract interface class LocationTracker {
  /// Demande l'autorisation de localisation. Renvoie un message d'erreur, ou null si accordée.
  Future<String?> requestPermission();

  Stream<TrackedPosition> positions(Duration interval);
}

class GeolocatorTracker implements LocationTracker {
  @override
  Future<String?> requestPermission() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      return 'Activez la localisation (GPS) du téléphone.';
    }
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) permission = await Geolocator.requestPermission();
    return switch (permission) {
      LocationPermission.denied => 'Autorisation de localisation refusée.',
      LocationPermission.deniedForever => 'Localisation refusée définitivement : autorisez-la dans les réglages du téléphone (Applications → TAXI MANAGER).',
      _ => null,
    };
  }

  /// Positions pendant le service. Sur Android, un service de premier plan garde le suivi actif
  /// app en arrière-plan, avec une notification visible en permanence (exigence d'Android).
  @override
  Stream<TrackedPosition> positions(Duration interval) {
    final settings = AndroidSettings(
      accuracy: LocationAccuracy.high,
      distanceFilter: 0,
      intervalDuration: interval,
      foregroundNotificationConfig: const ForegroundNotificationConfig(
        notificationTitle: 'TAXI MANAGER · en service',
        notificationText: 'Votre position est partagée avec le propriétaire jusqu\'à la fin du service.',
        notificationChannelName: 'Suivi pendant le service',
        enableWakeLock: true,
        setOngoing: true,
      ),
    );
    return Geolocator.getPositionStream(locationSettings: settings).map(
      (p) => TrackedPosition(
        latitude: p.latitude,
        longitude: p.longitude,
        accuracy: p.accuracy,
        speed: p.speed,
        recordedAt: p.timestamp,
      ),
    );
  }
}
