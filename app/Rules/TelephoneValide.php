<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TelephoneValide implements ValidationRule
{
    public static function estValide(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $numero = preg_replace('/[\s().-]/u', '', trim($value));

        return is_string($numero) && preg_match('/^\+?[0-9]{9,15}$/D', $numero) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::estValide($value)) {
            $fail('Le numéro de téléphone doit contenir entre 9 et 15 chiffres. Le préfixe + et les séparateurs usuels sont acceptés.');
        }
    }
}
