import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_client.dart';
import '../../core/api/api_exception.dart';
import '../../core/format/formatters.dart';
import '../shared/models.dart';
import 'location_tracker.dart';

/// État du suivi côté chauffeur.
class TrackingState {
  const TrackingState({
    this.enabled = false,
    this.consented = false,
    this.shiftStartedAt,
    this.intervalMinutes = 5,
    this.lastSentAt,
    this.pending = 0,
  });

  factory TrackingState.fromJson(Json j) => TrackingState(
    enabled: j['enabled'] == true,
    consented: j['consented'] == true,
    shiftStartedAt: parseDate(asJson(j['shift'])['started_at'] as String?),
    intervalMinutes: asInt(j['interval_minutes']) == 0 ? 5 : asInt(j['interval_minutes']),
  );

  final bool enabled;
  final bool consented;
  final DateTime? shiftStartedAt;
  final int intervalMinutes;
  final DateTime? lastSentAt;
  final int pending;

  bool get inShift => shiftStartedAt != null;

  TrackingState copyWith({DateTime? lastSentAt, int? pending}) => TrackingState(
    enabled: enabled,
    consented: consented,
    shiftStartedAt: shiftStartedAt,
    intervalMinutes: intervalMinutes,
    lastSentAt: lastSentAt ?? this.lastSentAt,
    pending: pending ?? this.pending,
  );
}

final trackingProvider = AsyncNotifierProvider<TrackingController, TrackingState>(TrackingController.new);

/// Service du chauffeur : accord, début / fin de service, envoi des positions. Les positions sont
/// gardées en mémoire si le réseau manque, puis renvoyées à l'envoi suivant.
class TrackingController extends AsyncNotifier<TrackingState> {
  StreamSubscription<TrackedPosition>? _subscription;
  final _queue = <TrackedPosition>[];

  ApiClient get _api => ref.read(apiClientProvider);

  @override
  Future<TrackingState> build() async {
    ref.onDispose(() => _subscription?.cancel());
    final status = TrackingState.fromJson(asJson((await _api.get('/me/tracking'))['data']));
    // Service déjà en cours (app relancée) : on reprend l'envoi des positions.
    if (status.enabled && status.inShift) unawaited(_listen(status.intervalMinutes));
    return status;
  }

  Future<void> consent() async {
    state = AsyncData(TrackingState.fromJson(asJson((await _api.post('/me/tracking/consent'))['data'])));
  }

  /// Commence le service ; renvoie un message si la localisation n'est pas autorisée.
  Future<String?> startShift() async {
    final error = await ref.read(locationTrackerProvider).requestPermission();
    if (error != null) return error;
    final status = TrackingState.fromJson(asJson((await _api.post('/me/shifts/start'))['data']));
    state = AsyncData(status);
    await _listen(status.intervalMinutes);
    return null;
  }

  Future<void> endShift() async {
    await _subscription?.cancel();
    _subscription = null;
    await _flush();
    _queue.clear();
    state = AsyncData(TrackingState.fromJson(asJson((await _api.post('/me/shifts/end'))['data'])));
  }

  Future<void> _listen(int minutes) async {
    await _subscription?.cancel();
    _subscription = ref.read(locationTrackerProvider).positions(Duration(minutes: minutes)).listen((p) {
      _queue.add(p);
      unawaited(_flush());
    });
  }

  Future<void> _flush() async {
    if (_queue.isEmpty) return;
    final batch = List.of(_queue.take(200));
    try {
      await _api.post('/me/locations', {
        'points': [for (final p in batch) p.toJson()],
      });
      _queue.removeRange(0, batch.length);
      final current = state.value;
      if (current != null) state = AsyncData(current.copyWith(lastSentAt: DateTime.now(), pending: _queue.length));
    } on ApiException catch (e) {
      // Suivi désactivé ou service terminé côté serveur : on arrête l'envoi.
      if (e.statusCode == 403 || e.statusCode == 409) {
        await _subscription?.cancel();
        _subscription = null;
        _queue.clear();
        ref.invalidateSelf();
        return;
      }
      final current = state.value;
      if (current != null) state = AsyncData(current.copyWith(pending: _queue.length));
    }
  }
}
