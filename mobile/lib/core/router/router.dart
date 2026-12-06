import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../features/auth/application/session_controller.dart';
import '../../features/auth/data/models.dart';
import '../../features/auth/presentation/login_screen.dart';
import '../../features/driver/advance_request_screen.dart';
import '../../features/driver/declare_revenue_screen.dart';
import '../../features/driver/driver_shell.dart';
import '../../features/driver/driver_home_screen.dart';
import '../../features/driver/my_finances_screen.dart';
import '../../features/driver/my_profile_screen.dart';
import '../../features/driver/my_revenues_screen.dart';
import '../../features/staff/dashboard/dashboard_screen.dart';
import '../../features/staff/finances/finances_screen.dart';
import '../../features/staff/finances/revenues_screen.dart';
import '../../features/staff/fleet/driver_detail_screen.dart';
import '../../features/staff/fleet/driver_form_screen.dart';
import '../../features/staff/fleet/fleet_screen.dart';
import '../../features/staff/fleet/vehicle_detail_screen.dart';
import '../../features/staff/fleet/vehicle_form_screen.dart';
import '../../features/staff/operations/expense_form_screen.dart';
import '../../features/staff/operations/maintenance_form_screen.dart';
import '../../features/staff/operations/revenue_form_screen.dart';
import '../../features/staff/operations/transaction_form_screen.dart';
import '../../features/staff/reports/repairs_screen.dart';
import '../../features/staff/reports/reports_screen.dart';
import '../../features/staff/reports/settings_screen.dart';
import '../../features/staff/creditors/debt_detail_screen.dart';
import '../../features/staff/creditors/debt_form_screen.dart';
import '../../features/staff/schedules/insurance_form_screen.dart';
import '../../features/staff/schedules/notifications_screen.dart';
import '../../features/staff/shell/staff_shell.dart';
import '../../features/tracking/tracking_screen.dart';

/// Redirection pure (testable) selon l'état de session et le rôle.
String? redirectFor(AsyncValue<AppUser?> session, String location) {
  if (session.isLoading && !session.hasValue) return location == '/splash' ? null : '/splash';

  final user = session.value;
  if (user == null) return location == '/login' ? null : '/login';

  final home = user.isStaff ? '/staff' : '/driver';
  return location.startsWith(home) ? null : home;
}

int? _id(GoRouterState state, [String name = 'id']) => int.tryParse(state.pathParameters[name] ?? '');

final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier(0);
  ref.listen(sessionProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: refresh,
    redirect: (context, state) => redirectFor(ref.read(sessionProvider), state.matchedLocation),
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const _SplashScreen()),
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),

      // Propriétaire et gestionnaires : 4 onglets + écrans de détail et de saisie.
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => StaffShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [GoRoute(path: '/staff', builder: (_, _) => const DashboardScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/staff/fleet', builder: (_, _) => const FleetScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/staff/finances', builder: (_, _) => const FinancesScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/staff/reports', builder: (_, _) => const ReportsScreen())],
          ),
        ],
      ),
      GoRoute(path: '/staff/vehicles/new', builder: (_, _) => const VehicleFormScreen()),
      GoRoute(
        path: '/staff/vehicles/:id',
        builder: (_, s) => VehicleDetailScreen(vehicleId: _id(s)!),
      ),
      GoRoute(
        path: '/staff/vehicles/:id/edit',
        builder: (_, s) => VehicleFormScreen(vehicleId: _id(s)),
      ),
      GoRoute(path: '/staff/drivers/new', builder: (_, _) => const DriverFormScreen()),
      GoRoute(
        path: '/staff/drivers/:id',
        builder: (_, s) => DriverDetailScreen(driverId: _id(s)!),
      ),
      GoRoute(
        path: '/staff/drivers/:id/edit',
        builder: (_, s) => DriverFormScreen(driverId: _id(s)),
      ),
      GoRoute(
        path: '/staff/revenues',
        builder: (_, s) => RevenuesScreen(initialStatus: s.uri.queryParameters['status']),
      ),
      GoRoute(
        path: '/staff/revenues/new',
        builder: (_, s) => RevenueFormScreen(vehicleId: int.tryParse(s.uri.queryParameters['vehicle'] ?? '')),
      ),
      GoRoute(
        path: '/staff/expenses/new',
        builder: (_, s) => ExpenseFormScreen(vehicleId: int.tryParse(s.uri.queryParameters['vehicle'] ?? '')),
      ),
      GoRoute(
        path: '/staff/transactions/new',
        builder: (_, s) => TransactionFormScreen(
          type: s.uri.queryParameters['type'] ?? 'advance',
          driverId: int.tryParse(s.uri.queryParameters['driver'] ?? ''),
        ),
      ),
      GoRoute(
        path: '/staff/maintenance/new',
        builder: (_, s) => MaintenanceFormScreen(
          vehicleId: int.tryParse(s.uri.queryParameters['vehicle'] ?? ''),
          type: s.uri.queryParameters['type'],
        ),
      ),
      GoRoute(path: '/staff/settings', builder: (_, _) => const SettingsScreen()),
      GoRoute(path: '/staff/repairs', builder: (_, _) => const RepairsScreen()),
      GoRoute(path: '/staff/notifications', builder: (_, _) => const NotificationsScreen()),
      GoRoute(path: '/staff/tracking', builder: (_, _) => const TrackingScreen()),
      GoRoute(
        path: '/staff/vehicles/:id/insurance',
        builder: (_, s) => InsuranceFormScreen(vehicleId: _id(s)!),
      ),
      GoRoute(path: '/staff/business-debts/new', builder: (_, _) => const DebtFormScreen()),
      GoRoute(
        path: '/staff/business-debts/:id',
        builder: (_, s) => DebtDetailScreen(debtId: _id(s)!),
      ),

      // Chauffeurs : 4 onglets.
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => DriverShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [GoRoute(path: '/driver', builder: (_, _) => const DriverHomeScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/driver/revenues', builder: (_, _) => const MyRevenuesScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/driver/finances', builder: (_, _) => const MyFinancesScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/driver/profile', builder: (_, _) => const MyProfileScreen())],
          ),
        ],
      ),
      GoRoute(path: '/driver/declare', builder: (_, _) => const DeclareRevenueScreen()),
      GoRoute(path: '/driver/advance', builder: (_, _) => const AdvanceRequestScreen()),
    ],
  );
});

class _SplashScreen extends ConsumerWidget {
  const _SplashScreen();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    return Scaffold(
      body: Center(
        child: session.hasError
            ? Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text(
                      'Impossible de joindre le serveur. Vérifiez votre connexion.',
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 16),
                    FilledButton(onPressed: () => ref.invalidate(sessionProvider), child: const Text('Réessayer')),
                  ],
                ),
              )
            : ClipOval(child: Image.asset('assets/images/logo.png', width: 160)),
      ),
    );
  }
}
