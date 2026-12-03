<?php

namespace App\Http\Requests\Evenement;

use App\Enums\EvenementStatut;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEvenementStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('evenement'));
    }

    public function rules(): array
    {
        return [
            'statut' => ['required', Rule::enum(EvenementStatut::class)],
            'motif' => 'nullable|string|max:500',
        ];
    }
}
