import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../schedules/insurances_tab.dart';
import '../schedules/notifications_screen.dart';
import '../schedules/oil_changes_tab.dart';
import '../shell/staff_providers.dart';

/// Flotte : véhicules (recettes, dépenses, net propriétaire du mois) et chauffeurs.
class FleetScreen extends ConsumerStatefulWidget {
  const FleetScreen({super.key});

  @override
  ConsumerState<FleetScreen> createState() => _FleetScreenState();
}

class _FleetScreenState extends ConsumerState<FleetScreen> with SingleTickerProviderStateMixin {
  late final _tabs = TabController(length: 4, vsync: this);
  String _search = '';

  @override
  void initState() {
    super.initState();
    _tabs.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isAdmin = ref.watch(sessionProvider).value?.isAdmin ?? false;
    final vehicles = ref.watch(vehiclesProvider);
    final drivers = ref.watch(driversProvider);

    return Scaffold(
      appBar: TmHeader(
        subtitle: '${ref.watch(sessionProvider).value?.role.label ?? ''} · Flotte',
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (isAdmin && (ref.watch(sessionProvider).value?.trackingEnabled ?? false))
              IconButton(
                tooltip: 'Taxis en service (positions)',
                onPressed: () => context.push('/staff/tracking'),
                icon: const Icon(Icons.location_on_outlined),
              ),
            const NotificationBell(),
          ],
        ),
        action: isAdmin && _tabs.index < 2
            ? HeaderButton(
                label: 'Ajouter',
                onPressed: () => context.push(_tabs.index == 0 ? '/staff/vehicles/new' : '/staff/drivers/new'),
              )
            : null,
      ),
      body: Column(
        children: [
          Material(
            color: TmColors.surface,
            child: TabBar(
              controller: _tabs,
              isScrollable: true,
              tabAlignment: TabAlignment.start,
              tabs: [
                Tab(text: 'Véhicules (${vehicles.value?.length ?? '…'})'),
                Tab(text: 'Chauffeurs (${drivers.value?.length ?? '…'})'),
                const Tab(text: 'Vidanges'),
                const Tab(text: 'Assurances'),
              ],
            ),
          ),
          if (_tabs.index < 2)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: TextField(
                onChanged: (v) => setState(() => _search = v.trim().toLowerCase()),
                decoration: InputDecoration(
                  hintText: _tabs.index == 0
                      ? 'Rechercher une immatriculation, un modèle…'
                      : 'Rechercher un chauffeur…',
                  prefixIcon: const Icon(Icons.search),
                ),
              ),
            ),
          Expanded(
            child: TabBarView(
              controller: _tabs,
              children: [
                AsyncBody(
                  value: vehicles,
                  onRetry: () => ref.invalidate(vehiclesProvider),
                  builder: (list) => _vehicles(list),
                ),
                AsyncBody(
                  value: drivers,
                  onRetry: () => ref.invalidate(driversProvider),
                  builder: (list) => _drivers(list),
                ),
                const OilChangesTab(),
                const InsurancesTab(),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _vehicles(List<Vehicle> all) {
    final list = all.where((v) {
      final matches =
          _search.isEmpty ||
          '${v.plateNumber} ${v.brand} ${v.model} ${v.currentDriver?.label ?? ''}'.toLowerCase().contains(_search);
      final status = switch (ref.watch(fleetFilterProvider)) {
        'active' => v.status == 'active',
        'late' => (v.stats['outstanding'] ?? 0) > 0,
        'down' => v.isDown,
        _ => true,
      };
      return matches && status;
    }).toList();

    return RefreshIndicator(
      onRefresh: () => ref.refresh(vehiclesProvider.future),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                for (final (key, label) in [
                  ('all', 'Tous'),
                  ('active', 'Actifs'),
                  ('late', 'Retard'),
                  ('down', 'Immobilisés'),
                ])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(label),
                      selected: ref.watch(fleetFilterProvider) == key,
                      onSelected: (_) => ref.read(fleetFilterProvider.notifier).set(key),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          if (list.isEmpty) const EmptyState('Aucun véhicule.', icon: Icons.local_taxi_outlined),
          for (final v in list)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: _VehicleCard(vehicle: v),
            ),
        ],
      ),
    );
  }

  Widget _drivers(List<Driver> all) {
    final list = all
        .where(
          (d) =>
              _search.isEmpty ||
              '${d.fullName} ${d.phone} ${d.currentVehicle?.plateNumber ?? ''}'.toLowerCase().contains(_search),
        )
        .toList();

    return RefreshIndicator(
      onRefresh: () => ref.refresh(driversProvider.future),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        children: [
          if (list.isEmpty) const EmptyState('Aucun chauffeur.', icon: Icons.person_outline),
          for (final d in list)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: _DriverCard(driver: d),
            ),
        ],
      ),
    );
  }
}

Tone vehicleTone(Vehicle v) => switch (v.status) {
  'active' => (v.stats['outstanding'] ?? 0) > 0 ? Tone.warning : Tone.success,
  'sold' => Tone.neutral,
  _ => Tone.error,
};

class _VehicleCard extends StatelessWidget {
  const _VehicleCard({required this.vehicle});

  final Vehicle vehicle;

  @override
  Widget build(BuildContext context) {
    final v = vehicle;
    final late = v.status == 'active' && (v.stats['outstanding'] ?? 0) > 0;
    return Panel(
      onTap: () => context.push('/staff/vehicles/${v.id}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    PlateText(v.plateNumber, size: 15),
                    Text(v.label, style: const TextStyle(color: TmColors.textMuted, fontSize: 13)),
                  ],
                ),
              ),
              StatusBadge(late ? 'Retard' : v.statusLabel, tone: vehicleTone(v)),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            'Chauffeur : ${v.currentDriver?.label ?? 'non affecté'}',
            style: const TextStyle(fontSize: 13, color: TmColors.textMuted),
          ),
          const Divider(height: 20),
          Row(
            children: [
              _stat('Recettes', v.stats['revenue'] ?? 0, TmColors.text),
              _stat('Dépenses', v.stats['expenses'] ?? 0, TmColors.error),
              _stat(
                'Net prop.',
                v.stats['owner_result'] ?? 0,
                (v.stats['owner_result'] ?? 0) >= 0 ? TmColors.primary : TmColors.error,
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _stat(String label, int value, Color color) => Expanded(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: const TextStyle(fontSize: 12, color: TmColors.textMuted)),
        FittedBox(
          fit: BoxFit.scaleDown,
          child: Text(
            amount(value),
            style: TextStyle(fontWeight: FontWeight.w600, color: color, fontFeatures: tabular),
          ),
        ),
      ],
    ),
  );
}

class _DriverCard extends StatelessWidget {
  const _DriverCard({required this.driver});

  final Driver driver;

  @override
  Widget build(BuildContext context) {
    final d = driver;
    final debt = d.stats['debt'] ?? 0;
    return Panel(
      onTap: () => context.push('/staff/drivers/${d.id}'),
      child: Column(
        children: [
          Row(
            children: [
              InitialsAvatar(d.fullName),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(d.fullName, style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text(
                      '${d.currentVehicle?.plateNumber ?? 'Sans véhicule'} · ${d.phone}',
                      style: const TextStyle(fontSize: 13, color: TmColors.textMuted),
                    ),
                  ],
                ),
              ),
              StatusBadge(d.statusLabel, tone: d.status == 'active' ? Tone.success : Tone.neutral),
            ],
          ),
          const Divider(height: 20),
          Row(
            children: [
              Expanded(child: _kv('Commission du mois', fcfa(d.stats['commission'] ?? 0), TmColors.text)),
              Expanded(child: _kv('Dette restante', fcfa(debt), debt > 0 ? TmColors.error : TmColors.text)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _kv(String label, String value, Color color) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: const TextStyle(fontSize: 12, color: TmColors.textMuted)),
      Text(
        value,
        style: TextStyle(fontWeight: FontWeight.w600, color: color, fontFeatures: tabular),
      ),
    ],
  );
}
