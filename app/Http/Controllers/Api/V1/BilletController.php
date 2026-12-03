<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * L'ancien achat direct (paiement + billet dans la même requête, sans callback ni vérification)
 * est retiré : il contournait les contrôles du processus officiel. Réponse 410 explicite.
 */
class BilletController extends Controller
{
    public function achatbillet(): JsonResponse
    {
        return response()->json([
            'status' => false,
            'message' => 'Point d\'achat retiré. Utiliser POST /api/v1/transactions/initier puis /valider-paiement.',
        ], 410);
    }
}
