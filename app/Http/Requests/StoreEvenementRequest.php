<?php

namespace App\Http\Requests;

use App\Rules\FichierTeleverse;
use App\Rules\TelephoneValide;
use App\Services\EvenementCreationService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEvenementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la route est déjà limitée aux administrateurs
    }

    public function rules(): array
    {
        // Organisateur : nouveau, existant, ou attribué plus tard (l'événement reste alors en brouillon)
        $mode = $this->input('organisateur_mode', $this->filled('organisateur_id') ? 'existant' : 'nouveau');
        $nouvelOrganisateur = $mode === 'nouveau';

        return [
            'nom_evenement' => 'required|string|max:255',
            'type_evenement_id' => 'nullable|integer|exists:type_evenements,id|required_without:type_evenement_nom',
            'type_evenement_nom' => 'nullable|string|max:255|required_without:type_evenement_id',

            // Organisateur : existant OU nouveau
            'organisateur_mode' => 'nullable|in:nouveau,existant,plus_tard',
            'organisateur_id' => [$mode === 'existant' ? 'required' : 'nullable', 'integer', 'exists:organisateurs,id'],
            // Nouvel organisateur identifié par son e-mail : nom et téléphone ne sont exigés que si le compte n'existe pas.
            'nom_organisateur' => [Rule::requiredIf(fn () => $nouvelOrganisateur && ! $this->organisateurExiste()), 'nullable', 'string', 'max:255'],
            'email_organisateur' => [$nouvelOrganisateur ? 'required' : 'nullable', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                $user = EvenementCreationService::findUserByEmail($value);
                if ($user && $user->role !== 'organisateur') {
                    $fail('Cette adresse e-mail est déjà utilisée par un compte qui n\'est pas un organisateur.');
                }
            }],
            'telephone' => [Rule::requiredIf(fn () => $nouvelOrganisateur && ! $this->organisateurExiste()), 'nullable', 'string', 'max:30', new TelephoneValide],

            'adresse' => 'required|string|max:255',
            'salle' => 'required|string|max:255',
            'date_debut' => 'required|date|after_or_equal:today',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i',

            'ticket_type_id' => 'required|array|min:1',
            'ticket_type_id.*' => ['required', 'integer', 'distinct', Rule::exists('type_billets', 'id')->where('actif', true)],
            'quantite' => 'required|array',
            'quantite.*' => 'nullable|integer|min:0|max:100000',
            'prix' => 'required|array',
            'prix.*' => 'nullable|numeric|min:0',
            'devise' => 'required|array',
            'devise.*' => 'required|in:USD,CDF',

            'nom_artiste' => 'required|string|max:255',
            'acroche' => 'required|string|max:255',
            'a_propos' => 'required|string|max:5000',
            'photo_affiche' => ['required', new FichierTeleverse('affiche')],
            'publier' => 'nullable|boolean',
            'enregistrer_comme' => ['nullable', Rule::in(['brouillon'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->input('date_debut') === $this->input('date_fin')
                && $this->input('heure_fin') && $this->input('heure_debut')
                && $this->input('heure_fin') <= $this->input('heure_debut')) {
                $v->errors()->add('heure_fin', 'L\'heure de fin doit suivre l\'heure de début pour un événement sur une journée.');
            }
        });
    }

    private ?bool $organisateurExiste = null;

    /** L'e-mail saisi correspond-il déjà à un compte organisateur ? */
    protected function organisateurExiste(): bool
    {
        return $this->organisateurExiste ??= EvenementCreationService::findUserByEmail($this->input('email_organisateur'))?->role === 'organisateur';
    }

    public function attributes(): array
    {
        return [
            'nom_evenement' => 'nom de l\'événement',
            'email_organisateur' => 'email de l\'organisateur',
            'photo_affiche' => 'affiche',
            'acroche' => 'phrase d\'accroche',
            'a_propos' => 'à propos',
        ];
    }
}
