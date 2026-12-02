<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDemandeEvenementApiRequest;
use App\Mail\DemandeEvent;
use App\Models\DemandeEvenement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

class DemandeEvenementController extends Controller
{
    public function storeDemande(StoreDemandeEvenementApiRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $demande = DemandeEvenement::create([
            'nom_evenement' => $validated['nom_evenement'],
            'contact_organisateur' => $validated['contact_organisateur'],
            'description' => $validated['description'],
            'type_evenement' => $validated['type_evenement'],
            'affiche' => $request->hasFile('affiche') ? $request->file('affiche')->store('affiches', 'public') : null,
            // Une demande publique entre toujours « en attente » : le statut n'est jamais fixé par le client.
            'statut' => 'en_attente',
        ]);

        $admins = User::where('role', User::ROLE_ADMIN)->where('actif', true)->pluck('email')->all();
        if ($admins !== []) {
            try {
                Mail::to($admins)->send(new DemandeEvent($demande));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande envoyée. L\'équipe Kimia Ticket vous recontacte rapidement.',
            'data' => $demande->only(['id', 'nom_evenement', 'statut', 'created_at']),
        ], 201);
    }
}
