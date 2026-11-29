<?php

namespace App\Modules\Core\Support;

/**
 * Calculs monétaires en FCFA entiers. Le franc CFA n'utilise pas de centimes :
 * les montants sont stockés et calculés en entiers, arrondis à l'unité la plus proche.
 */
final class Money
{
    /** Applique un pourcentage (ex. 25.00) à un montant, arrondi au franc le plus proche. */
    public static function percent(int $amount, float|string $rate): int
    {
        // Calcul en centièmes de pourcent pour éviter les erreurs de virgule flottante.
        $basisPoints = (int) round(((float) $rate) * 100);

        return intdiv($amount * $basisPoints + 5000, 10000);
    }

    public static function format(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
