<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * NIT colombiano con dígito de verificación («900123456-7»). El dígito se
 * comprueba con el algoritmo de la DIAN (módulo 11 con pesos primos).
 */
class Nit implements ValidationRule
{
    /** Pesos de la DIAN, del dígito menos significativo al más significativo. */
    private const array WEIGHTS = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^(\d{6,15})-(\d)$/', $value, $matches) !== 1) {
            $fail('validation.nit_format')->translate();

            return;
        }

        if (self::checkDigit($matches[1]) !== (int) $matches[2]) {
            $fail('validation.nit_check_digit')->translate();
        }
    }

    public static function checkDigit(string $number): int
    {
        $sum = 0;

        foreach (array_reverse(str_split($number)) as $position => $digit) {
            $sum += (int) $digit * self::WEIGHTS[$position];
        }

        $remainder = $sum % 11;

        return $remainder > 1 ? 11 - $remainder : $remainder;
    }
}
