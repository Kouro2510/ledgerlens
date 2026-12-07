<?php

namespace App\Services\Invoices;

/**
 * Vietnamese enterprise tax code (mã số thuế): 10 digits, optionally followed by "-NNN" for a branch.
 * The 10th digit is a mod-11 check digit over the first nine.
 */
final class TaxCode
{
    private const WEIGHTS = [31, 29, 23, 19, 17, 13, 7, 5, 3];

    public static function hasValidFormat(?string $code): bool
    {
        return $code !== null && preg_match('/^\d{10}(-\d{3})?$/', $code) === 1;
    }

    public static function isValid(?string $code): bool
    {
        if (! self::hasValidFormat($code)) {
            return false;
        }

        return self::checkDigit(substr($code, 0, 9)) === (int) $code[9];
    }

    /** Returns the check digit for nine leading digits, or null when no valid digit exists. */
    public static function checkDigit(string $firstNine): ?int
    {
        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += $weight * (int) $firstNine[$i];
        }
        $digit = 10 - ($sum % 11);

        return $digit === 10 ? null : $digit;
    }
}
