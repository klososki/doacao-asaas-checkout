<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Cpf implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('Informe um CPF válido.');
        }
    }

    public static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value);
    }

    public static function isValid(string $value): bool
    {
        $cpf = self::digits($value);
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        foreach ([9, 10] as $size) {
            $sum = 0;
            for ($i = 0; $i < $size; $i++) {
                $sum += (int) $cpf[$i] * ($size + 1 - $i);
            }
            if ((($sum * 10) % 11) % 10 !== (int) $cpf[$size]) {
                return false;
            }
        }

        return true;
    }
}
