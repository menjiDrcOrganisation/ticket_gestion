<?php

namespace App\Http\Controllers\Web\Organisateur;

use App\Http\Controllers\Controller;
use App\Models\Evenement;
use App\Services\DashboardMetricsService;
use App\Services\OrganisateurBalanceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardMetricsService $metrics, OrganisateurBalanceService $balances): View
    {
        $organisateur = $request->user()->organisateur;
        abort_unless($organisateur, 403, 'Profil organisateur manquant. Contactez l\'administration.');

        $evenements = Evenement::where('organisateur_id', $organisateur->id)->orderByDesc('date_debut')->get(['id', 'nom', 'date_debut', 'statut']);
        $selectedEventId = (int) $request->query('event_id', 0);

        if (! $evenements->contains('id', $selectedEventId)) {
            $selectedEventId = 0;
        }

        $ids = $selectedEventId ? [$selectedEventId] : $evenements->pluck('id')->all();

        return view('organisateurs.dashboard', [
            'evenements' => $evenements,
            'selectedEventId' => $selectedEventId,
            'evenement' => $selectedEventId ? $evenements->firstWhere('id', $selectedEventId) : null,
            'stats' => $metrics->organisateurData($ids),
            'soldes' => $balances->forOrganisateur($organisateur),
        ]);
    }
}
