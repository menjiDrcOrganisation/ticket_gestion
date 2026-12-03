<?php

namespace App\Http\Requests\Retrait;

use App\Enums\Devise;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** L'organisateur, le statut et la date ne viennent JAMAIS du formulaire. */
class StoreRetraitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOrganisateur() && $this->user()->organisateur !== null;
    }

    public function rules(): array
    {
        return [
            'nom_detenteur' => 'required|string|max:255',
            'montant' => 'required|numeric|min:1|max:1000000000',
            'devise' => ['required', Rule::in(Devise::values())],
            'motif' => 'nullable|string|max:500',
        ];
    }
}
