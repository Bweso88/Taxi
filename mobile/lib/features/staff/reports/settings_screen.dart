import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_client.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/staff_repository.dart';

final _settingsProvider = FutureProvider.autoDispose<Json>((ref) => ref.watch(staffRepositoryProvider).settings());

final _usersProvider = FutureProvider.autoDispose<List<Json>>((ref) => ref.watch(staffRepositoryProvider).users());

/// Paramètres (taux par défaut, coordonnées) et comptes du personnel.
class SettingsScreen extends ConsumerWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(sessionProvider).value;
    final isAdmin = user?.isAdmin ?? false;
    final settings = ref.watch(_settingsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Paramètres')),
      body: AsyncBody(
        value: settings,
        onRetry: () => ref.invalidate(_settingsProvider),
        builder: (s) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Panel(
              child: Column(
                children: [
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: InitialsAvatar(user?.name ?? ''),
                    title: Text(user?.name ?? ''),
                    subtitle: Text('${user?.role.label} · ${user?.email ?? user?.phone ?? ''}'),
                  ),
                  const Divider(),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.logout, color: TmColors.error),
                    title: const Text('Se déconnecter', style: TextStyle(color: TmColors.error)),
                    onTap: () => ref.read(sessionProvider.notifier).logout(),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            const SectionTitle("Paramètres de l'activité"),
            Panel(
              child: Column(
                children: [
                  InfoRow('Entreprise', '${s['company_name'] ?? '—'}'),
                  InfoRow('Taux de commission par défaut', '${s['default_commission_rate']} %'),
                  InfoRow('Téléphone du gestionnaire', '${s['manager_phone'] ?? '—'}'),
                  InfoRow('Devise', 'FCFA (XAF)'),
                  const Divider(height: 20),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    value: s['tracking_enabled'] == '1',
                    onChanged: isAdmin ? (v) => _toggleTracking(context, ref, v) : null,
                    title: const Text('Suivi de position des chauffeurs'),
                    subtitle: Text(
                      s['tracking_enabled'] == '1'
                          ? 'Activé : les chauffeurs partagent leur position pendant leur service (envoi toutes les ${s['tracking_interval_minutes']} min).'
                          : 'Désactivé : aucune position n\'est envoyée ni enregistrée.',
                    ),
                  ),
                  if (isAdmin) ...[
                    const SizedBox(height: 8),
                    SizedBox(
                      width: double.infinity,
                      child: OutlinedButton(
                        onPressed: () => _editSettings(context, ref, s),
                        child: const Text('Modifier'),
                      ),
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 8),
            const Text(
              'Un nouveau taux par défaut s\'applique aux recettes saisies ensuite ; les recettes passées gardent leur taux.',
              style: TextStyle(fontSize: 12, color: TmColors.textMuted),
            ),
            if (isAdmin) ...[const SizedBox(height: 16), const _StaffAccounts()],
          ],
        ),
      ),
    );
  }

  /// Active ou désactive le suivi. Désactiver termine les services en cours.
  Future<void> _toggleTracking(BuildContext context, WidgetRef ref, bool enable) async {
    final ok = await confirmAction(
      context,
      title: enable ? 'Activer le suivi de position' : 'Désactiver le suivi de position',
      message: enable
          ? 'Les chauffeurs verront « Commencer mon service » dans leur application. Ils devront accepter le partage de '
                'leur position, qui n\'a lieu que pendant le service. Informez-les avant d\'activer.'
          : 'Les services en cours seront terminés et plus aucune position ne sera enregistrée. Les positions déjà '
                'enregistrées restent consultables jusqu\'à leur effacement automatique (90 jours).',
      confirm: enable ? 'Activer' : 'Désactiver',
    );
    if (!ok || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).updateSettings({'tracking_enabled': enable});
      ref
        ..invalidate(_settingsProvider)
        ..invalidate(sessionProvider);
      if (context.mounted) showSuccess(context, enable ? 'Suivi activé' : 'Suivi désactivé');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }

  Future<void> _editSettings(BuildContext context, WidgetRef ref, Json s) async {
    final company = TextEditingController(text: '${s['company_name'] ?? ''}');
    final rate = TextEditingController(text: '${s['default_commission_rate'] ?? 25}');
    final phone = TextEditingController(text: '${s['manager_phone'] ?? ''}');
    final save = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Paramètres'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: company,
              decoration: const InputDecoration(labelText: 'Entreprise'),
            ),
            const SizedBox(height: 12),
            NumberField(controller: rate, label: 'Taux de commission par défaut', suffix: '%', decimal: true),
            const SizedBox(height: 12),
            TextField(
              controller: phone,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Téléphone du gestionnaire'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Annuler')),
          FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Enregistrer')),
        ],
      ),
    );
    if (save != true || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).updateSettings({
        'company_name': company.text.trim(),
        'default_commission_rate': parseDoubleOrNull(rate.text),
        'manager_phone': phone.text.trim().isEmpty ? null : phone.text.trim(),
      });
      ref.invalidate(_settingsProvider);
      if (context.mounted) showSuccess(context, 'Paramètres enregistrés');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}

class _StaffAccounts extends ConsumerWidget {
  const _StaffAccounts();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final users = ref.watch(_usersProvider);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          'Comptes du personnel',
          trailing: TextButton.icon(
            onPressed: () => _create(context, ref),
            icon: const Icon(Icons.add),
            label: const Text('Ajouter'),
          ),
        ),
        AsyncBody(
          value: users,
          onRetry: () => ref.invalidate(_usersProvider),
          builder: (list) => Panel(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
            child: Column(
              children: [
                for (final u in list.where((u) => u['role'] != 'driver'))
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: InitialsAvatar(u['name'] as String, size: 36),
                    title: Text(u['name'] as String),
                    subtitle: Text('${u['role_label']} · ${u['email'] ?? u['phone'] ?? ''}'),
                    trailing: u['is_active'] == true
                        ? const StatusBadge('Actif', tone: Tone.success)
                        : const StatusBadge('Désactivé', tone: Tone.neutral),
                    onTap: () => _toggle(context, ref, u),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Future<void> _toggle(BuildContext context, WidgetRef ref, Json u) async {
    final active = u['is_active'] == true;
    final ok = await confirmAction(
      context,
      title: active ? 'Désactiver ${u['name']}' : 'Réactiver ${u['name']}',
      message: active ? 'Le compte ne pourra plus se connecter.' : 'Le compte pourra de nouveau se connecter.',
    );
    if (!ok || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).updateUser(u['id'] as int, {'is_active': !active});
      ref.invalidate(_usersProvider);
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }

  Future<void> _create(BuildContext context, WidgetRef ref) async {
    final name = TextEditingController();
    final email = TextEditingController();
    final password = TextEditingController();
    var role = 'manager';
    final save = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (dialog, setDialog) => AlertDialog(
          title: const Text('Nouveau compte'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  isExpanded: true,
                  initialValue: role,
                  decoration: const InputDecoration(labelText: 'Rôle'),
                  items: const [
                    DropdownMenuItem(value: 'manager', child: Text('Gestionnaire')),
                    DropdownMenuItem(value: 'admin', child: Text('Administrateur')),
                    DropdownMenuItem(value: 'viewer', child: Text('Lecteur (consultation seule)')),
                  ],
                  onChanged: (v) => setDialog(() => role = v ?? 'manager'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: name,
                  decoration: const InputDecoration(labelText: 'Nom'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: email,
                  keyboardType: TextInputType.emailAddress,
                  decoration: const InputDecoration(labelText: 'E-mail'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: password,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'Mot de passe (8 caractères min.)'),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Annuler')),
            FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Créer')),
          ],
        ),
      ),
    );
    if (save != true || !context.mounted) return;
    try {
      await ref.read(staffRepositoryProvider).createUser({
        'name': name.text.trim(),
        'email': email.text.trim(),
        'password': password.text,
        'role': role,
      });
      ref.invalidate(_usersProvider);
      if (context.mounted) showSuccess(context, 'Compte créé');
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}
