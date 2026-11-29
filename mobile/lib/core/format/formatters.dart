import 'package:intl/intl.dart';

final _money = NumberFormat.decimalPattern('fr_FR');

/// « 1 240 000 FCFA » (séparateur de milliers : espace).
String fcfa(num amount, {bool signed = false, bool unit = true}) {
  final value = _money.format(amount.abs()).replaceAll(' ', ' ').replaceAll(' ', ' ');
  final sign = amount < 0 ? '-' : (signed && amount > 0 ? '+' : '');
  return '$sign$value${unit ? ' FCFA' : ''}';
}

/// Montant sans unité, pour les colonnes compactes.
String amount(num value) => fcfa(value, unit: false);

DateTime? parseDate(String? value) => value == null ? null : DateTime.tryParse(value);

/// « 28 nov. »
String shortDate(String? iso) {
  final d = parseDate(iso);
  return d == null ? '—' : DateFormat('d MMM', 'fr_FR').format(d);
}

/// « 28/11/2026 »
String fullDate(String? iso) {
  final d = parseDate(iso);
  return d == null ? '—' : DateFormat('dd/MM/yyyy', 'fr_FR').format(d);
}

/// « 2026-11-28 » (format de l'API).
String isoDate(DateTime d) => DateFormat('yyyy-MM-dd').format(d);

/// « 2026-11 » (période de l'API).
String periodKey(DateTime d) => DateFormat('yyyy-MM').format(d);

/// « Nov. 2026 »
String periodLabel(String key) {
  final d = DateTime.parse('$key-01');
  final label = DateFormat('MMM yyyy', 'fr_FR').format(d);
  return label[0].toUpperCase() + label.substring(1);
}

/// « Novembre 2026 »
String periodLongLabel(String key) {
  final label = DateFormat('MMMM yyyy', 'fr_FR').format(DateTime.parse('$key-01'));
  return label[0].toUpperCase() + label.substring(1);
}

String shiftPeriod(String key, int months) {
  final d = DateTime.parse('$key-01');
  return periodKey(DateTime(d.year, d.month + months));
}

/// Initiales pour les avatars : « Jean Mabiala » → « JM ».
String initials(String name) {
  final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
  if (parts.isEmpty) return '?';
  return (parts.first[0] + (parts.length > 1 ? parts.last[0] : '')).toUpperCase();
}

/// Lecture tolérante d'un entier JSON.
int asInt(Object? value) => switch (value) {
  final int v => v,
  final num v => v.round(),
  final String v => int.tryParse(v) ?? double.tryParse(v)?.round() ?? 0,
  _ => 0,
};

double? asDouble(Object? value) => switch (value) {
  final num v => v.toDouble(),
  final String v => double.tryParse(v),
  _ => null,
};
