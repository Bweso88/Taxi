import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/core/config/env.dart';
import 'package:taxi_manager/core/push/push_service.dart';

void main() {
  test('sans valeurs Firebase à la compilation, le push est désactivé sans erreur', () async {
    expect(Env.firebaseConfigured, isFalse);
    final container = ProviderContainer();
    addTearDown(container.dispose);

    final push = container.read(pushServiceProvider);
    expect(push, isA<NoopPushService>());
    await push.register();
    await push.unregister();
  });
}
