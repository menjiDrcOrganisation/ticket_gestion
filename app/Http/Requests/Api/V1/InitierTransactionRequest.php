<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Devise;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class InitierTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'service' => strtoupper((string) $this->input('service')),
            'devise' => strtoupper((string) $this->input('devise')),
            'numero_client' => preg_replace('/[\s.\-()]/', '', (string) $this->input('numero_client')),
            'email_client' => $this->input('email_client') ? strtolower(trim((string) $this->input('email_client'))) : null,
            // Clé d'idempotence générée par le client (UUID conseillé), envoyée de préférence en en-tête.
            'idempotency_key' => $this->header('Idempotency-Key') ?? $this->input('idempotency_key'),
        ]);
    }

    public function rules(): array
    {
        return [
            'id_evenement' => 'required|integer',
            'type_billet' => 'required|integer',
            'nombre_reel' => 'required|integer|min:1|max:'.(int) config('kimia.max_billets_par_achat', 20),
            'nom_complet_client' => 'required|string|min:2|max:120',
            'numero_client' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
            'email_client' => 'nullable|email:rfc|max:190',
            'service' => ['required', Rule::in(config('kimia.payments.services'))],
            'devise' => ['required', Rule::in(Devise::values())],
            'passerelle' => ['nullable', Rule::in(PaymentGatewayManager::available())],
            'idempotency_key' => ['nullable', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'numero_client.regex' => 'Numéro de téléphone invalide.',
            'nombre_reel.max' => 'Maximum :max billets par achat.',
            'service.in' => 'Opérateur Mobile Money non pris en charge.',
            'idempotency_key.*' => 'Clé d\'idempotence invalide (8 à 64 caractères : lettres, chiffres, - ou _).',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
