<?php

namespace App\Http\Requests\User;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $cible */
        $cible = $this->route('user');
        $actor = $this->user();

        if (! $actor->peutGererCompte($cible)) {
            return false;
        }

        // Le rôle, s'il change, doit rester dans le périmètre de l'acteur.
        return ! $this->filled('role') || $this->input('role') === $cible->role
            || in_array($this->input('role'), $actor->rolesGerables(), true);
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['nullable', Rule::in([$user->role, ...$this->user()->rolesGerables()])],
            'password' => ['nullable', Password::min(8)->letters()->numbers()],
            'actif' => 'nullable|boolean',
        ];
    }
}
