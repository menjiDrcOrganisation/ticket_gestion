<?php

namespace App\Http\Requests\Evenement;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEvenementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('evenement'));
    }

    public function rules(): array
    {
        return [
            'nom' => 'required|string|max:255',
            'type_evenement_id' => 'nullable|integer|exists:type_evenements,id',
            'date_debut' => 'required|date',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i',
            'adresse' => 'required|string|max:255',
            'salle' => 'required|string|max:255',
            'nom_artiste' => 'nullable|string|max:255',
            'acroche' => 'nullable|string|max:255',
            'a_propos' => 'nullable|string|max:5000',
            'photo_affiche' => ['nullable', new \App\Rules\FichierTeleverse('affiche')],
        ];
    }
}
