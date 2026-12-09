<?php

namespace App\Http\Requests\User;

use App\Rules\TelephoneValide;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Super admin : crée uniquement des comptes administrateurs.
 * Administrateur : crée des organisateurs et des contrôleurs.
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->input('role'), $this->user()->rolesGerables(), true);
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'role' => ['required', Rule::in($this->user()->rolesGerables())],
            'telephone' => ['nullable', 'string', 'max:30', new TelephoneValide],
        ];
    }
}
