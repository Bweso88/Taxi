import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/widgets/ui.dart';
import '../auth/application/session_controller.dart';

/// En-tête chauffeur : « Nom · plaque » et état du service.
class DriverHeader extends ConsumerWidget implements PreferredSizeWidget {
  const DriverHeader({super.key});

  @override
  Size get preferredSize => const Size.fromHeight(64);

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).value;
    final driver = user?.driver;
    final plate = driver?.currentVehicle?.plateNumber;
    return TmHeader(
      subtitle: '${driver?.fullName ?? user?.name ?? ''}${plate != null ? ' · $plate' : ''}',
      action: StatusBadge(
        plate != null ? 'En service' : 'Sans véhicule',
        tone: plate != null ? Tone.success : Tone.neutral,
      ),
    );
  }
}
