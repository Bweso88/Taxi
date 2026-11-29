<?php

use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\Phone;

it('applique un pourcentage en FCFA entiers, arrondi au franc', function () {
    expect(Money::percent(1_200_000, 25))->toBe(300_000)
        ->and(Money::percent(45_000, '25.00'))->toBe(11_250)
        ->and(Money::percent(1_001, 25))->toBe(250)   // 250,25 → 250
        ->and(Money::percent(1_002, 25))->toBe(251)   // 250,50 → 251
        ->and(Money::percent(100_000, 22.5))->toBe(22_500)
        ->and(Money::percent(0, 25))->toBe(0);
});

it('formate les montants avec un espace comme séparateur de milliers', function () {
    expect(Money::format(1_240_000))->toBe('1 240 000 FCFA');
});

it('manipule les mois comptables', function () {
    $p = Period::fromString('2026-11');

    expect($p->startDate())->toBe('2026-11-01')
        ->and($p->endDate())->toBe('2026-11-30')
        ->and($p->previous()->key())->toBe('2026-10')
        ->and($p->label())->toBe('novembre 2026')
        ->and($p->hasEnded())->toBeTrue()
        ->and(Period::current()->key())->toBe('2026-12')
        ->and(Period::current()->hasEnded())->toBeFalse();
});

it('refuse une période mal formée', function () {
    Period::fromString('2026-13');
})->throws(InvalidArgumentException::class);

it('normalise les numéros de téléphone congolais', function (string $input) {
    expect(Phone::normalize($input))->toBe('+242066000001');
})->with(['06 600 00 01', '+242 06 600 00 01', '00242066000001', '242066000001', '+242-06-600-00-01']);
