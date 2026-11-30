import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'core/config/env.dart';
import 'core/push/push_service.dart';
import 'core/router/router.dart';
import 'features/staff/schedules/schedule_providers.dart';
import 'core/theme/tm_theme.dart';

class TaxiManagerApp extends ConsumerStatefulWidget {
  const TaxiManagerApp({super.key});

  @override
  ConsumerState<TaxiManagerApp> createState() => _TaxiManagerAppState();
}

class _TaxiManagerAppState extends ConsumerState<TaxiManagerApp> {
  @override
  void initState() {
    super.initState();
    // Toucher une notification push ouvre l'écran des notifications ; un rappel reçu app ouverte
    // met à jour le compteur de la cloche.
    final push = ref.read(pushServiceProvider);
    push.onOpenRoute = (route) => ref.read(routerProvider).push(route);
    push.onForegroundMessage = () => ref.invalidate(unreadNotificationsProvider);
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp.router(
      scaffoldMessengerKey: scaffoldMessengerKey,
      title: Env.appName,
      debugShowCheckedModeBanner: false,
      theme: TmTheme.light(),
      locale: const Locale('fr', 'FR'),
      supportedLocales: const [Locale('fr', 'FR')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      routerConfig: ref.watch(routerProvider),
    );
  }
}
