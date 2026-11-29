import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../api/api_exception.dart';
import '../format/formatters.dart';
import '../theme/tm_colors.dart';

/// Bandeau d'erreur en haut d'un formulaire.
class ErrorBanner extends StatelessWidget {
  const ErrorBanner(this.message, {super.key});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: TmColors.errorContainer, borderRadius: BorderRadius.circular(8)),
        child: Row(
          children: [
            const Icon(Icons.error_outline, color: TmColors.error),
            const SizedBox(width: 10),
            Expanded(
              child: Text(message, style: const TextStyle(color: TmColors.onErrorContainer)),
            ),
          ],
        ),
      ),
    );
  }
}

/// Bouton principal avec indicateur de chargement.
class PrimaryButton extends StatelessWidget {
  const PrimaryButton({super.key, required this.label, required this.onPressed, this.loading = false, this.icon});

  final String label;
  final VoidCallback? onPressed;
  final bool loading;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final child = loading
        ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
        : Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[Icon(icon, size: 20), const SizedBox(width: 8)],
              Flexible(child: Text(label, overflow: TextOverflow.ellipsis)),
            ],
          );
    return SizedBox(
      width: double.infinity,
      child: FilledButton(onPressed: loading ? null : onPressed, child: child),
    );
  }
}

/// Gestion commune des formulaires qui appellent l'API : chargement, erreurs de champs.
mixin ApiFormState<T extends StatefulWidget> on State<T> {
  final formKey = GlobalKey<FormState>();
  bool loading = false;
  ApiException? error;

  String? fieldError(String field) => error?.firstErrorFor(field);

  /// Valide le formulaire puis exécute [action]. Renvoie true en cas de succès.
  Future<bool> submit(Future<void> Function() action) async {
    if (!(formKey.currentState?.validate() ?? true)) return false;
    setState(() {
      loading = true;
      error = null;
    });
    try {
      await action();
      return true;
    } on ApiException catch (e) {
      if (mounted) setState(() => error = e);
      return false;
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Message général affiché en haut (si aucune erreur de champ ne l'explique).
  Widget? errorBanner() {
    final e = error;
    if (e == null) return null;
    return Padding(padding: const EdgeInsets.only(bottom: 16), child: ErrorBanner(e.message));
  }
}

/// Saisie d'un montant en FCFA (chiffres uniquement).
class AmountField extends StatelessWidget {
  const AmountField({
    super.key,
    required this.controller,
    required this.label,
    this.required = true,
    this.errorText,
    this.onChanged,
    this.helper,
  });

  final TextEditingController controller;
  final String label;
  final bool required;
  final String? errorText;
  final String? helper;
  final ValueChanged<String>? onChanged;

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      keyboardType: TextInputType.number,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
      onChanged: onChanged,
      style: const TextStyle(fontFeatures: [FontFeature.tabularFigures()], fontWeight: FontWeight.w600),
      decoration: InputDecoration(labelText: label, suffixText: 'FCFA', errorText: errorText, helperText: helper),
      validator: (v) => required && (v == null || v.isEmpty) ? 'Montant obligatoire' : null,
    );
  }
}

/// Champ numérique simple (kilométrage, litres…).
class NumberField extends StatelessWidget {
  const NumberField({
    super.key,
    required this.controller,
    required this.label,
    this.errorText,
    this.decimal = false,
    this.suffix,
  });

  final TextEditingController controller;
  final String label;
  final String? errorText;
  final bool decimal;
  final String? suffix;

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      keyboardType: TextInputType.numberWithOptions(decimal: decimal),
      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(decimal ? r'[0-9.,]' : r'[0-9]'))],
      decoration: InputDecoration(labelText: label, errorText: errorText, suffixText: suffix),
    );
  }
}

/// Sélecteur de date (affichage JJ/MM/AAAA, valeur AAAA-MM-JJ).
class DateField extends StatelessWidget {
  const DateField({
    super.key,
    required this.label,
    required this.value,
    required this.onChanged,
    this.errorText,
    this.lastDate,
    this.firstDate,
  });

  final String label;
  final DateTime? value;
  final ValueChanged<DateTime> onChanged;
  final String? errorText;
  final DateTime? lastDate;
  final DateTime? firstDate;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: BorderRadius.circular(8),
      onTap: () async {
        final picked = await showDatePicker(
          context: context,
          initialDate: value ?? DateTime.now(),
          firstDate: firstDate ?? DateTime(2015),
          lastDate: lastDate ?? DateTime.now(),
        );
        if (picked != null) onChanged(picked);
      },
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          errorText: errorText,
          suffixIcon: const Icon(Icons.calendar_today, size: 18),
        ),
        child: Text(value == null ? 'Choisir une date' : fullDate(isoDate(value!))),
      ),
    );
  }
}

/// Feuille de formulaire plein écran (titre + contenu défilant).
class FormPage extends StatelessWidget {
  const FormPage({super.key, required this.title, required this.children, this.formKey});

  final String title;
  final List<Widget> children;
  final GlobalKey<FormState>? formKey;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: SafeArea(
        child: Form(
          key: formKey,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [for (final child in children) Padding(padding: const EdgeInsets.only(bottom: 14), child: child)],
          ),
        ),
      ),
    );
  }
}

int? parseIntOrNull(String text) => text.trim().isEmpty ? null : int.tryParse(text.trim());

double? parseDoubleOrNull(String text) =>
    text.trim().isEmpty ? null : double.tryParse(text.trim().replaceAll(',', '.'));
