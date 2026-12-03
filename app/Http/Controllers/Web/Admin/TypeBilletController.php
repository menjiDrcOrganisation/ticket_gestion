<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TypeBillet\StoreTypeBilletRequest;
use App\Http\Requests\TypeBillet\UpdateTypeBilletRequest;
use App\Models\EvenementTypeBillet;
use App\Models\TypeBillet;
use App\Services\TicketPdfService;
use Illuminate\Http\Request;

class TypeBilletController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $perPage = max(1, min(6, (int) $request->query('per_page', 6)));

        $typeBillets = TypeBillet::query()
            ->withCount('evenement_type_billet as evenements_count')
            ->when($search !== '', fn ($q) => $q->where('nom_type', 'like', "%{$search}%"))
            ->orderBy('nom_type')
            ->paginate($perPage)
            ->withQueryString();

        return view('type_billets.index', compact('typeBillets', 'search', 'perPage'));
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

    public function destroy(TypeBillet $typeBillet)
    {
        if (EvenementTypeBillet::where('type_billet_id', $typeBillet->id)->exists() || $typeBillet->evenements()->exists()) {
            return back()->with('error', 'Cette catégorie est utilisée par des événements : suppression impossible.');
        }

        $typeBillet->delete();

        return back()->with('success', 'Catégorie supprimée.');
    }
}
