<?php

namespace App\Modules\Core\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Mois comptable (ex. « 2026-11 »). Toutes les clôtures et rémunérations sont mensuelles.
 */
final readonly class Period
{
    private function __construct(public CarbonImmutable $start) {}

    public static function fromString(string $value): self
    {
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
            throw new InvalidArgumentException("Période invalide : {$value} (format attendu AAAA-MM).");
        }

        return new self(CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->startOfDay());
    }

    public static function containing(\DateTimeInterface|string $date): self
    {
        return new self(CarbonImmutable::parse($date)->startOfMonth()->startOfDay());
    }

    public static function current(): self
    {
        return self::containing(Carbon::today());
    }

    public function end(): CarbonImmutable
    {
        return $this->start->endOfMonth()->startOfDay();
    }

    public function previous(): self
    {
        return new self($this->start->subMonthNoOverflow());
    }

    public function key(): string
    {
        return $this->start->format('Y-m');
    }

    public function startDate(): string
    {
        return $this->start->toDateString();
    }

    public function endDate(): string
    {
        return $this->end()->toDateString();
    }

    /** Ex. « novembre 2026 ». */
    public function label(): string
    {
        return $this->start->locale('fr')->translatedFormat('F Y');
    }

    public function hasEnded(): bool
    {
        return $this->end()->lt(CarbonImmutable::today());
    }

    public function isFuture(): bool
    {
        return $this->start->gt(CarbonImmutable::today());
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }
}
