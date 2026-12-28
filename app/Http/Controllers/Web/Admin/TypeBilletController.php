<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuditTrail;
use App\Http\Requests\TypeBillet\StoreTypeBilletRequest;
use App\Http\Requests\TypeBillet\UpdateTypeBilletRequest;
use App\Models\AuditLog;
use App\Models\TypeBillet;
use App\Services\TicketPdfService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TypeBilletController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'statut' => ['nullable', Rule::in(['actif', 'revoque'])],
        ]);
        $search = trim((string) $request->query('q', ''));
        $status = $validated['statut'] ?? '';
        $perPage = max(1, min(6, (int) $request->query('per_page', 6)));

        $typeBillets = TypeBillet::query()
            ->withCount('evenement_type_billet as evenements_count')
            ->when($search !== '', fn ($q) => $q->where('nom_type', 'like', "%{$search}%"))
            ->when($status !== '', fn ($q) => $q->where('actif', $status === 'actif'))
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        $creationHistory = AuditLog::with('user')
            ->where('route_name', 'type_billet.store')
            ->where('action', 'create')
            ->where('status_code', '<', 400)
            ->where(function ($query) {
                $query->where('entity_type', class_basename(TypeBillet::class))
                    ->orWhere(function ($legacyQuery) {
                        $legacyQuery->whereNull('entity_type')
                            ->whereNull('entity_id')
                            ->whereNotNull('after_values->nom_type')
                            ->where('after_values->nom_type', '!=', '');
                    });
            })
            ->latest()
            ->paginate(10, ['*'], 'historique_page')
            ->withQueryString();

        return view('type_billets.index', compact('typeBillets', 'creationHistory', 'search', 'status', 'perPage'));
    }

    /** Billet modèle (aperçu ou téléchargement) : rendu immédiat avec des données fictives, sans achat. */
    public function modele(Request $request, string $variante, TicketPdfService $pdf)
    {
        $nom = "modele_billet_{$variante}.pdf";

        return response($pdf->sample($variante), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.$nom.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function store(StoreTypeBilletRequest $request)
    {
        $typeBillet = TypeBillet::create($request->validated());
        $request->route()->setParameter(AuditTrail::ENTITY_ATTRIBUTE, $typeBillet);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Catégorie créée.', 'data' => $typeBillet->only(['id', 'nom_type'])], 201);
        }

        return back()->with('success', 'Catégorie de billet créée.');
    }

    public function update(UpdateTypeBilletRequest $request, TypeBillet $typeBillet)
    {
        $typeBillet->update($request->validated());

        return back()->with('success', 'Catégorie de billet mise à jour.');
    }

    public function updateStatus(Request $request, TypeBillet $typeBillet)
    {
        $validated = $request->validate(['actif' => ['required', 'boolean']]);
        $actif = (bool) $validated['actif'];

        $typeBillet->update(['actif' => $actif]);

        return back()->with('success', $actif ? 'Catégorie réactivée.' : 'Catégorie révoquée. Les transactions et billets existants sont conservés.');
    }
}
