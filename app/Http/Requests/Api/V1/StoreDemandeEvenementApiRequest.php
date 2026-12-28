<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\ContactTelephoneOuEmail;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreDemandeEvenementApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nom_evenement' => 'required|string|max:255',
            'contact_organisateur' => ['required', 'string', 'max:255', new ContactTelephoneOuEmail],
            'description' => 'required|string|max:5000',
            'type_evenement' => 'required|string|max:255',
            'affiche' => ['nullable', new \App\Rules\FichierTeleverse('affiche')],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
