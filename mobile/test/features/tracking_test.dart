import 'package:material_ui/material_ui.dart';

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/features/driver/driver_home_screen.dart';
import 'package:taxi_manager/features/tracking/location_tracker.dart';

import '../support/fake_api.dart';

class FakeTracker implements LocationTracker {
  final controller = StreamController<TrackedPosition>.broadcast();

  @override
  Future<String?> requestPermission() async => null;

  @override
  Stream<TrackedPosition> positions(Duration interval) => controller.stream;
}

Map<String, dynamic> status({bool consented = false, bool inShift = false}) => {
  'data': {
    'enabled': true,
    'consented': consented,
    'interval_minutes': 5,
    'shift': inShift ? {'id': 1, 'started_at': '2026-12-06T08:00:00Z'} : null,
  },
};

void main() {
  testWidgets('suivi désactivé : aucune carte « service » chez le chauffeur', (tester) async {
    await pumpWithApi(tester, const DriverHomeScreen(), FakeApiClient(driverRoutes()));
    await tester.pumpAndSettle();

    expect(find.text('Commencer mon service'), findsNothing);
    expect(find.text('Hors service'), findsNothing);
  });

  testWidgets('suivi activé : accord, début de service et envoi des positions', (tester) async {
    final tracker = FakeTracker();
    var current = status();
    final api = FakeApiClient({
      ...driverRoutes(),
      '/me/tracking': () => current,
      'POST /me/tracking/consent': () => current = status(consented: true),
      'POST /me/shifts/start': () => current = status(consented: true, inShift: true),
      'POST /me/locations': () => {'stored': 1},
    });
    await pumpWithApi(
      tester,
      const DriverHomeScreen(),
      api,
      overrides: [locationTrackerProvider.overrideWithValue(tracker)],
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(find.text('Commencer mon service'), 200, scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('Commencer mon service'));
    await tester.pumpAndSettle();
    expect(find.text('Partage de position'), findsOneWidget); // information du chauffeur
    await tester.tap(find.text('J\'accepte'));
    await tester.pumpAndSettle();

    expect(find.text('Terminer mon service'), findsOneWidget);
    tracker.controller.add(
      TrackedPosition(latitude: -4.26, longitude: 15.24, recordedAt: DateTime.utc(2026, 12, 6, 8, 5)),
    );
    await tester.pumpAndSettle();
    expect(api.calls.where((c) => c.startsWith('POST /me/locations')), hasLength(1));
    expect(api.calls.last, contains('"latitude":-4.26'));
  });
}
