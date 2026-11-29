import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../format/formatters.dart';
import '../theme/tm_colors.dart';

/// Courbe simple avec aire dégradée (recettes des 7 derniers jours).
class AreaLineChart extends StatelessWidget {
  const AreaLineChart({super.key, required this.values, required this.labels, this.height = 120});

  final List<int> values;
  final List<String> labels;
  final double height;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: 'Graphique : ${[for (var i = 0; i < values.length; i++) '${labels[i]} ${fcfa(values[i])}'].join(', ')}',
      child: Column(
        children: [
          SizedBox(
            height: height,
            width: double.infinity,
            child: CustomPaint(painter: _AreaPainter(values)),
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              for (final l in labels)
                Expanded(
                  child: Text(
                    l,
                    textAlign: TextAlign.center,
                    style: const TextStyle(fontSize: 11, color: TmColors.textMuted),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _AreaPainter extends CustomPainter {
  _AreaPainter(this.values);

  final List<int> values;

  @override
  void paint(Canvas canvas, Size size) {
    if (values.isEmpty) return;
    final maxV = math.max(1, values.reduce(math.max)).toDouble();
    final step = size.width / values.length;
    final points = [
      for (var i = 0; i < values.length; i++)
        Offset(step * i + step / 2, size.height - 8 - (values[i] / maxV) * (size.height - 16)),
    ];

    final grid = Paint()
      ..color = TmColors.outline
      ..strokeWidth = 1;
    for (final y in [size.height * 0.25, size.height * 0.6]) {
      for (double x = 0; x < size.width; x += 8) {
        canvas.drawLine(Offset(x, y), Offset(x + 4, y), grid);
      }
    }

    final line = Path()..moveTo(points.first.dx, points.first.dy);
    for (final p in points.skip(1)) {
      line.lineTo(p.dx, p.dy);
    }
    final area = Path.from(line)
      ..lineTo(points.last.dx, size.height)
      ..lineTo(points.first.dx, size.height)
      ..close();
    canvas.drawPath(
      area,
      Paint()
        ..shader = const LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0x5519B96B), Color(0x0019B96B)],
        ).createShader(Offset.zero & size),
    );
    canvas.drawPath(
      line,
      Paint()
        ..color = TmColors.primary
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2.5
        ..strokeJoin = StrokeJoin.round,
    );
    canvas.drawCircle(points.last, 4, Paint()..color = TmColors.primary);
  }

  @override
  bool shouldRepaint(_AreaPainter old) => old.values != values;
}

/// Barres groupées : recettes (vert) et dépenses (rouge) par période.
class GroupedBarChart extends StatelessWidget {
  const GroupedBarChart({
    super.key,
    required this.labels,
    required this.first,
    required this.second,
    this.height = 150,
  });

  final List<String> labels;
  final List<int> first;
  final List<int> second;
  final double height;

  @override
  Widget build(BuildContext context) {
    final maxV = math.max(1, [...first, ...second].fold<int>(0, math.max));
    return Column(
      children: [
        SizedBox(
          height: height,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              for (var i = 0; i < labels.length; i++)
                Expanded(
                  child: Semantics(
                    label: '${labels[i]} : recettes ${fcfa(first[i])}, dépenses ${fcfa(second[i])}',
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        _bar(first[i] / maxV, TmColors.primary),
                        const SizedBox(width: 4),
                        _bar(second[i] / maxV, TmColors.error),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 6),
        Row(
          children: [
            for (final l in labels)
              Expanded(
                child: Text(
                  l,
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 11, color: TmColors.textMuted),
                ),
              ),
          ],
        ),
      ],
    );
  }

  Widget _bar(double ratio, Color color) => Container(
    width: 14,
    height: math.max(2, ratio * height),
    decoration: BoxDecoration(
      color: color,
      borderRadius: const BorderRadius.vertical(top: Radius.circular(4)),
    ),
  );
}

/// Légende d'un graphique.
class ChartLegend extends StatelessWidget {
  const ChartLegend({super.key, required this.items});

  final List<(String, Color)> items;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 14,
      children: [
        for (final (label, color) in items)
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(3)),
              ),
              const SizedBox(width: 6),
              Text(label, style: const TextStyle(fontSize: 12, color: TmColors.textMuted)),
            ],
          ),
      ],
    );
  }
}

/// Barre de répartition horizontale (part d'une catégorie de dépense).
class ShareBar extends StatelessWidget {
  const ShareBar({
    super.key,
    required this.label,
    required this.value,
    required this.total,
    this.color = TmColors.primary,
  });

  final String label;
  final int value;
  final int total;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final ratio = total == 0 ? 0.0 : value / total;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(label, style: const TextStyle(fontSize: 13))),
              Text(
                fcfa(value),
                style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: [FontFeature.tabularFigures()]),
              ),
            ],
          ),
          const SizedBox(height: 6),
          ClipRRect(
            borderRadius: BorderRadius.circular(999),
            child: LinearProgressIndicator(
              value: ratio,
              minHeight: 6,
              color: color,
              backgroundColor: TmColors.background,
            ),
          ),
        ],
      ),
    );
  }
}
