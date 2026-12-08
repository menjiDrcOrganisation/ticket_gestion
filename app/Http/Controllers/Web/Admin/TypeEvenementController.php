<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TypeEvenement\StoreTypeEvenementRequest;
use App\Http\Requests\TypeEvenement\UpdateTypeEvenementRequest;
use App\Models\Evenement;
use App\Models\TypeEvenement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TypeEvenementController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['q'] ?? '');

        $typeEvenements = TypeEvenement::query()
            ->when($search !== '', fn ($query) => $query->where('nom_type', 'like', "%{$search}%"))
            ->orderBy('nom_type')
            ->paginate(12)
            ->withQueryString();

        $typeEvenements->getCollection()->transform(
            fn ($t) => $t->setAttribute('evenements_count', Evenement::withTrashed()->where('type_evenement_id', $t->id)->count())
        );

        return view('typeEvenement.index', compact('typeEvenements', 'search'));
    }

    public function store(StoreTypeEvenementRequest $request): RedirectResponse
    {
        TypeEvenement::create(['nom_type' => $request->validated('nom_type')]);

        return back()->with('success', 'Type d\'événement créé.');
    }

    public function update(UpdateTypeEvenementRequest $request, TypeEvenement $typeEvenement): RedirectResponse
    {
        $typeEvenement->update($request->validated());

        return back()->with('success', 'Type d\'événement mis à jour.');
    }

    public function destroy(TypeEvenement $typeEvenement): RedirectResponse
    {
        if (Evenement::withTrashed()->where('type_evenement_id', $typeEvenement->id)->exists()) {
            return back()->with('error', 'Ce type est utilisé par des événements : renommez-le plutôt que de le supprimer.');
        }

        $typeEvenement->delete();

        return back()->with('success', 'Type d\'événement supprimé.');
    }
}
