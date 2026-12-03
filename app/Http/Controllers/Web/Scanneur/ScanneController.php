<?php

namespace App\Http\Controllers\Web\Scanneur;

use App\Http\Controllers\Controller;
use App\Models\Evenement;
use App\Models\Scan;
use App\Services\ScanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScanneController extends Controller
{
    public function __construct(private readonly ScanService $scans) {}

    public function showScanner(Request $request): View
    {
        $user = $request->user();
        $evenements = Evenement::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->ownedBy($user))
            ->orderByDesc('date_debut')
            ->get(['id', 'nom', 'date_debut', 'statut']);

        $selected = (int) $request->query('event_id', 0);
        if (! $evenements->contains('id', $selected)) {
            $selected = (int) ($evenements->first(fn ($e) => $e->statut->canScan())?->id ?? $evenements->first()?->id ?? 0);
        }

        $stats = $selected ? [
            'entrees' => (int) Scan::where('evenement_id', $selected)->where('resultat', Scan::ACCEPTE)->sum('quantite'),
            'refus' => Scan::where('evenement_id', $selected)->where('resultat', Scan::REFUSE)->count(),
            'mes_scans' => Scan::where('evenement_id', $selected)->where('user_id', $user->id)->where('resultat', Scan::ACCEPTE)->sum('quantite'),
        ] : null;

        return view('scanneur.scanner', [
            'evenements' => $evenements,
            'selectedEventId' => $selected,
            'evenement' => $evenements->firstWhere('id', $selected),
            'stats' => $stats,
        ]);
    }

    public function previewScanne(Request $request): JsonResponse
    {
        $v = $request->validate([
            'code' => 'required|string|max:100',
            'event_id' => 'nullable|integer',
        ]);

        $result = $this->scans->preview($request->user(), $v['code'], $v['event_id'] ?? null);

        return response()->json($result, $this->httpStatus($result));
    }

    public function processScan(Request $request): JsonResponse
    {
        $v = $request->validate([
            'code' => 'required|string|max:100',
            'quantite' => 'required|integer|min:1|max:100',
            'event_id' => 'nullable|integer',
        ]);

        $result = $this->scans->consume(
            $request->user(),
            $v['code'],
            (int) $v['quantite'],
            $v['event_id'] ?? null,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json($result, $this->httpStatus($result));
    }

    public function historique(Request $request): View
    {
        $user = $request->user();
        $eventIds = $this->scans->allowedEventIds($user);

        $scans = $this->filteredScans($request, $eventIds)
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('scanneur.historique', [
            'scans' => $scans,
            'evenements' => Evenement::whereIn('id', $eventIds)->orderByDesc('date_debut')->get(['id', 'nom']),
            'dateDebut' => $request->query('date_debut', ''),
            'dateFin' => $request->query('date_fin', ''),
        ]);
    }

    public function rapportHistorique(Request $request): View
    {
        $eventIds = $this->scans->allowedEventIds($request->user());
        $scans = $this->filteredScans($request, $eventIds)->latest('id')->get();

        return view('reports.printable', [
            'title' => 'Rapport des contrôles d’accès',
            'subtitle' => 'Historique des scans filtré',
            'generatedAt' => now(),
            'backUrl' => route('scanneur.historique', $request->query()),
            'summary' => [
                'Passages' => $scans->count(),
                'Acceptés' => $scans->where('resultat', Scan::ACCEPTE)->count(),
                'Entrées acceptées' => $scans->where('resultat', Scan::ACCEPTE)->sum('quantite'),
                'Refusés' => $scans->where('resultat', Scan::REFUSE)->count(),
            ],
            'sections' => [[
                'title' => null,
                'columns' => ['Date', 'Billet / code scanné', 'Événement', 'Résultat', 'Entrées', 'Contrôleur', 'Motif'],
                'rows' => $scans->map(fn (Scan $scan) => [
                    $scan->created_at?->format('d/m/Y H:i:s'),
                    ($scan->billet?->nom_auteur ?? 'Inconnu').' · '.$scan->code_scanne,
                    $scan->evenement?->nom,
                    $scan->resultat === Scan::ACCEPTE ? 'Accepté' : 'Refusé',
                    $scan->resultat === Scan::ACCEPTE ? $scan->quantite : '—',
                    $scan->user?->name,
                    $scan->motif ? str_replace('_', ' ', $scan->motif) : '—',
                ])->all(),
            ]],
        ]);
    }

    private function filteredScans(Request $request, $eventIds): Builder
    {
        $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'event_id' => ['nullable', 'integer'],
            'resultat' => ['nullable', 'in:'.Scan::ACCEPTE.','.Scan::REFUSE],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return Scan::with(['billet:id,code_billet,nom_auteur', 'evenement:id,nom', 'user:id,name'])
            ->whereIn('evenement_id', $eventIds)
            ->when($request->filled('event_id'), fn ($q) => $q->where('evenement_id', (int) $request->query('event_id')))
            ->when(in_array($request->query('resultat'), [Scan::ACCEPTE, Scan::REFUSE], true), fn ($q) => $q->where('resultat', $request->query('resultat')))
            ->when($request->filled('q'), fn ($q) => $q->where('code_scanne', 'like', '%'.strtoupper((string) $request->query('q')).'%'))
            ->when($request->filled('date_debut'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('date_debut')))
            ->when($request->filled('date_fin'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('date_fin')));
    }

    private function httpStatus(array $result): int
    {
        return match ($result['status'] ?? null) {
            'non_autorise' => 403,
            'inconnu' => 404,
            default => 200,
        };
    }
}
