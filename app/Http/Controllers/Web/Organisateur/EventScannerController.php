<?php

namespace App\Http\Controllers\Web\Organisateur;

use App\Enums\EvenementStatut;
use App\Http\Controllers\Controller;
use App\Models\Evenement;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** « Mes événements » : statut, stock, contrôleur attribué, et suspension / réouverture (issue #40). */
class EventScannerController extends Controller
{
    public function index(Request $request): View
    {
        $organisateur = $request->user()->organisateur;
        abort_unless($organisateur, 403);

        $status = (string) $request->query('statut', '');

        $evenements = Evenement::with(['typeEvenement', 'scanneur.user', 'tarifs.typeBillet', 'ressource'])
            ->where('organisateur_id', $organisateur->id)
            ->when(EvenementStatut::tryFrom($status), fn ($q) => $q->where('statut', $status))
            ->when($request->filled('q'), fn ($q) => $q->where('nom', 'like', '%'.$request->query('q').'%'))
            ->orderByDesc('date_debut')
            ->paginate(10)
            ->withQueryString();

        return view('organisateurs.evenements', [
            'evenements' => $evenements,
            'status' => $status,
            'compteurs' => Evenement::where('organisateur_id', $organisateur->id)->groupBy('statut')->selectRaw('statut, COUNT(*) as n')->pluck('n', 'statut'),
        ]);
    }
}
