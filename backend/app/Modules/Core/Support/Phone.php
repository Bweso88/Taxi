<?php

namespace App\Modules\Core\Support;

/**
 * Normalise les numéros de téléphone congolais au format international (+242…), pour que
 * « 06 600 00 01 », « 00242066000001 » et « +242 06 600 00 01 » désignent le même compte.
 */
final class Phone
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $digits = preg_replace('/[^\d+]/', '', trim($phone));
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }
        // Numéro local congolais (9 chiffres commençant par 0, ex. 06 600 00 01).
        if (preg_match('/^0\d{8}$/', $digits)) {
            $digits = '+242'.$digits;
        }
        // Indicatif sans « + » (ex. 242066000001).
        if (preg_match('/^242\d{9}$/', $digits)) {
            $digits = '+'.$digits;
        }

        return $digits;
    }
}
