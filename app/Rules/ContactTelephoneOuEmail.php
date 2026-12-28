<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ContactTelephoneOuEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || (! filter_var($value, FILTER_VALIDATE_EMAIL) && ! TelephoneValide::estValide($value))) {
            $fail('Le contact doit être une adresse e-mail ou un numéro de téléphone valide.');
        }
    }
}
