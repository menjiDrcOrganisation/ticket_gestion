<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreEvenementApiRequest;
use App\Http\Resources\EvenementPublicResource;
use App\Models\Evenement;
use App\Services\EvenementCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EvenementController extends Controller
{
    /** Réservé aux administrateurs authentifiés (auth:sanctum + role:admin). */
    public function store(StoreEvenementApiRequest $request, EvenementCreationService $service): JsonResponse
    {
        $creation = $service->create($request->validated(), true);

        return response()->json([
            'success' => true,
            'message' => 'Événement créé avec succès',
            'data' => new EvenementPublicResource($creation['evenement']->load(['tarifs.typeBillet', 'ressource', 'typeEvenement', 'organisateur.user'])),
            'credentials' => [
                'organisateur_code' => $creation['organisateur_code'],
                'scanneur_code' => $creation['scanneur_code'],
                'scanneur_email' => $creation['scanneur_email'],
            ],
        ], 201);
    }

    public function getEvenement(string $short_url): JsonResponse
    {
        $evenement = Evenement::with(['tarifs.typeBillet', 'ressource', 'typeEvenement', 'organisateur.user'])
            ->visiblePublic()
            ->where('url_evenement', $short_url)
            ->first();

        if (! $evenement) {
            return response()->json(['success' => false, 'message' => 'Événement non trouvé'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Événement récupéré avec succès',
            'data' => new EvenementPublicResource($evenement),
        ]);
    }

    public function getAll(Request $request): JsonResponse
    {
        $evenements = Evenement::with(['tarifs.typeBillet', 'ressource', 'typeEvenement', 'organisateur.user'])
            ->visiblePublic()
            ->when($request->boolean('a_venir', true), fn ($q) => $q->where('date_fin', '>=', now()->subDay()))
            ->when($request->filled('type'), fn ($q) => $q->where('type_evenement_id', (int) $request->input('type')))
            ->orderBy('date_debut')
            ->paginate(min(50, max(1, (int) $request->input('per_page', 24))));

        return response()->json([
            'success' => true,
            'message' => 'Événements récupérés avec succès',
            'data' => EvenementPublicResource::collection($evenements->getCollection()),
            'meta' => [
                'page' => $evenements->currentPage(),
                'last_page' => $evenements->lastPage(),
                'total' => $evenements->total(),
            ],
        ]);
    }
}
