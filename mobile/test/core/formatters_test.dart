import 'package:flutter_test/flutter_test.dart';
import 'package:taxi_manager/core/format/formatters.dart';

import '../support/fake_api.dart';

void main() {
  setUpAll(initFrench);

  test('formate les montants en FCFA avec un espace comme séparateur', () {
    expect(fcfa(1240000), '1 240 000 FCFA');
    expect(fcfa(-35000), '-35 000 FCFA');
    expect(fcfa(20000, signed: true), '+20 000 FCFA');
    expect(fcfa(0), '0 FCFA');
    expect(amount(650000), '650 000');
  });

  test('manipule les périodes mensuelles', () {
    expect(periodLabel('2026-11'), 'Nov. 2026');
    expect(periodLongLabel('2026-11'), 'Novembre 2026');
    expect(shiftPeriod('2026-01', -1), '2025-12');
    expect(shiftPeriod('2026-12', 1), '2027-01');
    expect(periodKey(DateTime(2026, 3, 9)), '2026-03');
  });

  test('formate les dates en français', () {
    expect(fullDate('2026-11-28'), '28/11/2026');
    expect(shortDate('2026-11-28'), '28 nov.');
    expect(isoDate(DateTime(2026, 2, 5)), '2026-02-05');
  });

  test('lit les nombres JSON de façon tolérante', () {
    expect(asInt('25.00'), 25);
    expect(asInt(12.6), 13);
    expect(asInt(null), 0);
    expect(asDouble('22.5'), 22.5);
    expect(initials('Jean Mabiala'), 'JM');
  });
}
