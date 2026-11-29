import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../api/api_exception.dart';
import '../format/formatters.dart';
import '../theme/tm_colors.dart';

const tabular = [FontFeature.tabularFigures()];

/// En-tête des écrans principaux : pictogramme taxi, nom de l'app, contexte et action.
class TmHeader extends StatelessWidget implements PreferredSizeWidget {
  const TmHeader({super.key, required this.subtitle, this.action, this.trailing});

  final String subtitle;
  final Widget? action;
  final Widget? trailing;

  @override
  Size get preferredSize => const Size.fromHeight(64);

  @override
  Widget build(BuildContext context) {
    return AppBar(
      toolbarHeight: 64,
      automaticallyImplyLeading: false,
      titleSpacing: 16,
      title: Row(
        children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(color: TmColors.primary, borderRadius: BorderRadius.circular(8)),
            child: const Icon(Icons.local_taxi, color: Colors.white, size: 22),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                const Text('TAXI MANAGER', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                Text(
                  subtitle,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: TmColors.primary),
                ),
              ],
            ),
          ),
          ?trailing,
        ],
      ),
      actions: [if (action != null) Padding(padding: const EdgeInsets.only(right: 12), child: action)],
    );
  }
}

/// Bouton compact de l'en-tête (« + Opération », « + Ajouter »).
class HeaderButton extends StatelessWidget {
  const HeaderButton({super.key, required this.label, required this.onPressed, this.icon = Icons.add});

  final String label;
  final IconData icon;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return FilledButton.icon(
      onPressed: onPressed,
      icon: Icon(icon, size: 18),
      label: Text(label),
      style: FilledButton.styleFrom(
        minimumSize: const Size(0, 38),
        padding: const EdgeInsets.symmetric(horizontal: 12),
        textStyle: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
      ),
    );
  }
}

/// Carte verte principale (résultat net, net à recevoir…).
class HeroCard extends StatelessWidget {
  const HeroCard({super.key, required this.label, required this.value, this.badge, this.stats = const []});

  final String label;
  final String value;
  final String? badge;
  final List<(String, String)> stats;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: TmColors.primary,
        borderRadius: BorderRadius.circular(10),
        boxShadow: const [BoxShadow(color: Color(0x14000000), blurRadius: 4, offset: Offset(0, 1))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      label,
                      style: const TextStyle(color: TmColors.tint, fontSize: 12, fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 4),
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: Alignment.centerLeft,
                      child: Text(
                        value,
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 28,
                          fontWeight: FontWeight.w700,
                          letterSpacing: -0.25,
                          fontFeatures: tabular,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              if (badge != null)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(color: TmColors.primaryDark, borderRadius: BorderRadius.circular(999)),
                  child: Text(
                    badge!,
                    style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
                  ),
                ),
            ],
          ),
          if (stats.isNotEmpty) ...[
            const SizedBox(height: 16),
            Container(height: 1, color: TmColors.primaryDark),
            const SizedBox(height: 12),
            Row(
              children: [
                for (final (label, value) in stats)
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          label,
                          style: const TextStyle(color: TmColors.tint, fontSize: 12, fontWeight: FontWeight.w600),
                        ),
                        const SizedBox(height: 2),
                        FittedBox(
                          fit: BoxFit.scaleDown,
                          alignment: Alignment.centerLeft,
                          child: Text(
                            value,
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 16,
                              fontWeight: FontWeight.w600,
                              fontFeatures: tabular,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Indicateur en grille 2×2.
class KpiCard extends StatelessWidget {
  const KpiCard({
    super.key,
    required this.label,
    required this.value,
    required this.icon,
    this.color = TmColors.text,
    this.onTap,
  });

  final String label;
  final String value;
  final IconData icon;
  final Color color;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      label,
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: TmColors.textMuted),
                    ),
                  ),
                  Icon(icon, size: 20, color: color == TmColors.text ? TmColors.primary : color),
                ],
              ),
              const SizedBox(height: 8),
              FittedBox(
                fit: BoxFit.scaleDown,
                alignment: Alignment.centerLeft,
                child: Text(
                  value,
                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: color, fontFeatures: tabular),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Grille de cartes d'indicateurs, deux par ligne.
class KpiGrid extends StatelessWidget {
  const KpiGrid({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < children.length; i += 2) {
      rows.add(
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(child: children[i]),
              const SizedBox(width: 12),
              Expanded(child: i + 1 < children.length ? children[i + 1] : const SizedBox()),
            ],
          ),
        ),
      );
      if (i + 2 < children.length) rows.add(const SizedBox(height: 12));
    }
    return Column(children: rows);
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.title, {super.key, this.trailing});

  final String title;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        children: [
          Expanded(child: Text(title, style: Theme.of(context).textTheme.titleMedium)),
          ?trailing,
        ],
      ),
    );
  }
}

enum Tone { success, warning, error, neutral, info }

/// Pastille de statut (Actif, Partiel, En cours…).
class StatusBadge extends StatelessWidget {
  const StatusBadge(this.label, {super.key, this.tone = Tone.neutral});

  final String label;
  final Tone tone;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (tone) {
      Tone.success => (TmColors.tint, TmColors.primaryDark),
      Tone.warning => (TmColors.warningContainer, TmColors.onWarningContainer),
      Tone.error => (TmColors.errorContainer, TmColors.onErrorContainer),
      Tone.info => (const Color(0xFFE0F2FE), const Color(0xFF075985)),
      Tone.neutral => (const Color(0xFFF1F5F9), TmColors.textMuted),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
      child: Text(
        label,
        style: TextStyle(color: fg, fontSize: 12, fontWeight: FontWeight.w600),
      ),
    );
  }
}

/// Plaque d'immatriculation en police à chasse fixe.
class PlateText extends StatelessWidget {
  const PlateText(this.plate, {super.key, this.size = 14});

  final String plate;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Text(
      plate,
      style: TextStyle(fontFamily: 'monospace', fontSize: size, fontWeight: FontWeight.w700, letterSpacing: 0.3),
    );
  }
}

/// Montant coloré : vert (recette), rouge (dépense / dette).
class MoneyText extends StatelessWidget {
  const MoneyText(
    this.value, {
    super.key,
    this.color,
    this.size = 15,
    this.signed = false,
    this.weight = FontWeight.w600,
  });

  final num value;
  final Color? color;
  final double size;
  final bool signed;
  final FontWeight weight;

  @override
  Widget build(BuildContext context) {
    return Text(
      fcfa(value, signed: signed),
      style: TextStyle(fontSize: size, fontWeight: weight, color: color ?? TmColors.text, fontFeatures: tabular),
    );
  }
}

/// Ligne « libellé … valeur » dans une carte.
class InfoRow extends StatelessWidget {
  const InfoRow(this.label, this.value, {super.key, this.valueColor, this.bold = false});

  final String label;
  final String value;
  final Color? valueColor;
  final bool bold;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Text(
              label,
              style: TextStyle(color: TmColors.textMuted, fontWeight: bold ? FontWeight.w600 : null),
            ),
          ),
          const SizedBox(width: 12),
          // La valeur reste alignée à droite ; un texte long (nom, observation) passe à la ligne.
          ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.55),
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: TextStyle(
                fontWeight: bold ? FontWeight.w700 : FontWeight.w600,
                color: valueColor,
                fontSize: bold ? 16 : 14,
                fontFeatures: tabular,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Carte blanche avec marge intérieure.
class Panel extends StatelessWidget {
  const Panel({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.onTap});

  final Widget child;
  final EdgeInsets padding;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(padding: padding, child: child),
      ),
    );
  }
}

/// Bandeau d'alerte (orange / rouge / vert pâle).
class AlertBanner extends StatelessWidget {
  const AlertBanner({super.key, required this.title, this.detail, this.trailing, this.tone = Tone.warning, this.onTap});

  final String title;
  final String? detail;
  final String? trailing;
  final Tone tone;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (tone) {
      Tone.error => (TmColors.errorContainer, TmColors.onErrorContainer),
      Tone.success => (TmColors.tint, TmColors.primaryDark),
      Tone.info || Tone.neutral => (const Color(0xFFF1F5F9), TmColors.text),
      Tone.warning => (TmColors.warningContainer, TmColors.onWarningContainer),
    };
    return Material(
      color: bg,
      borderRadius: BorderRadius.circular(10),
      child: InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: TextStyle(color: fg, fontWeight: FontWeight.w600, fontSize: 13),
                    ),
                    if (detail != null && detail!.isNotEmpty)
                      Text(detail!, style: TextStyle(color: fg.withValues(alpha: 0.85), fontSize: 12)),
                  ],
                ),
              ),
              if (trailing != null)
                Text(
                  trailing!,
                  style: TextStyle(color: fg, fontWeight: FontWeight.w600, fontSize: 13, fontFeatures: tabular),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class EmptyState extends StatelessWidget {
  const EmptyState(this.message, {super.key, this.icon = Icons.inbox_outlined});

  final String message;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 32, horizontal: 16),
      child: Column(
        children: [
          Icon(icon, size: 40, color: TmColors.textMuted),
          const SizedBox(height: 8),
          Text(
            message,
            textAlign: TextAlign.center,
            style: const TextStyle(color: TmColors.textMuted),
          ),
        ],
      ),
    );
  }
}

/// Affiche une donnée asynchrone : chargement, erreur avec « Réessayer », puis contenu.
class AsyncBody<T> extends StatelessWidget {
  const AsyncBody({super.key, required this.value, required this.builder, required this.onRetry});

  final AsyncValue<T> value;
  final Widget Function(T data) builder;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return switch (value) {
      AsyncData(:final value) => builder(value),
      AsyncError(:final error) when !value.hasValue => _ErrorView(error: error, onRetry: onRetry),
      _ when value.hasValue => builder(value.requireValue),
      _ => const Center(child: CircularProgressIndicator()),
    };
  }
}

class _ErrorView extends StatelessWidget {
  const _ErrorView({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final message = error is ApiException ? (error as ApiException).displayMessage : 'Une erreur est survenue.';
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.cloud_off, size: 40, color: TmColors.textMuted),
            const SizedBox(height: 12),
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            OutlinedButton(onPressed: onRetry, child: const Text('Réessayer')),
          ],
        ),
      ),
    );
  }
}

/// Sélecteur de mois : ‹ Nov. 2026 ›
class PeriodSwitcher extends StatelessWidget {
  const PeriodSwitcher({super.key, required this.period, required this.onChanged});

  final String period;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    final isCurrent = period == periodKey(DateTime.now());
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        IconButton(
          visualDensity: VisualDensity.compact,
          tooltip: 'Mois précédent',
          onPressed: () => onChanged(shiftPeriod(period, -1)),
          icon: const Icon(Icons.chevron_left),
        ),
        Text(periodLabel(period), style: const TextStyle(fontWeight: FontWeight.w600)),
        IconButton(
          visualDensity: VisualDensity.compact,
          tooltip: 'Mois suivant',
          onPressed: isCurrent ? null : () => onChanged(shiftPeriod(period, 1)),
          icon: const Icon(Icons.chevron_right),
        ),
      ],
    );
  }
}

/// Avatar à initiales.
class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar(this.name, {super.key, this.size = 40});

  final String name;
  final double size;

  @override
  Widget build(BuildContext context) {
    return CircleAvatar(
      radius: size / 2,
      backgroundColor: TmColors.tint,
      child: Text(
        initials(name),
        style: TextStyle(color: TmColors.primaryDark, fontWeight: FontWeight.w700, fontSize: size * 0.36),
      ),
    );
  }
}

void showSuccess(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Row(
          children: [
            const Icon(Icons.check_circle, color: Colors.white, size: 20),
            const SizedBox(width: 10),
            Expanded(child: Text(message)),
          ],
        ),
      ),
    );
}

void showError(BuildContext context, Object error) {
  final message = error is ApiException ? error.displayMessage : 'Une erreur est survenue.';
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(backgroundColor: TmColors.error, content: Text(message)));
}

/// Demande un motif (annulation, refus) ; renvoie null si l'utilisateur renonce.
Future<String?> askReason(BuildContext context, {required String title, String confirm = 'Confirmer'}) {
  final controller = TextEditingController();
  return showDialog<String>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title),
      content: TextField(
        controller: controller,
        autofocus: true,
        maxLength: 255,
        decoration: const InputDecoration(labelText: 'Motif (obligatoire)'),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Retour')),
        FilledButton(
          onPressed: () {
            if (controller.text.trim().length >= 3) Navigator.pop(context, controller.text.trim());
          },
          child: Text(confirm),
        ),
      ],
    ),
  );
}

Future<bool> confirmAction(
  BuildContext context, {
  required String title,
  required String message,
  String confirm = 'Confirmer',
}) async {
  final result = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title),
      content: Text(message),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Annuler')),
        FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(confirm)),
      ],
    ),
  );
  return result ?? false;
}
