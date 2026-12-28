<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DemandeEvenement\ChangeDemandeEvenementStatusRequest;
use App\Http\Requests\DemandeEvenement\StoreDemandeEvenementRequest;
use App\Http\Requests\DemandeEvenement\UpdateDemandeEvenementRequest;
use App\Models\DemandeEvenement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DemandeEvenementController extends Controller
{
    // Afficher toutes les demandes
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');
        $typeEvenement = trim((string) $request->query('type_evenement', ''));

        $demandeEvenements = $this->filteredDemandes($request, $search, $status, $typeEvenement)
            ->when($status === '', fn (Builder $query) => $query->where('statut', 'en_attente'))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $typeEvenements = DemandeEvenement::query()
            ->whereNotNull('type_evenement')
            ->where('type_evenement', '!=', '')
            ->distinct()
            ->orderBy('type_evenement')
            ->pluck('type_evenement');
        $dateDebut = $request->query('date_debut', '');
        $dateFin = $request->query('date_fin', '');

        return view('dmdEvent.index', compact(
            'demandeEvenements',
            'typeEvenements',
            'search',
            'status',
            'typeEvenement',
            'dateDebut',
            'dateFin'
        ));
    }

    public function report(Request $request)
    {
        $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');
        $typeEvenement = trim((string) $request->query('type_evenement', ''));
        $demandes = $this->filteredDemandes($request, $search, $status, $typeEvenement)->latest()->get();
        $statuts = ['en_attente' => 'En attente', 'valide' => 'Validée', 'ferme' => 'Clôturée'];

        return view('reports.printable', [
            'title' => 'Rapport des demandes d’événement',
            'subtitle' => 'Demandes reçues'.($search !== '' ? ' · recherche : '.$search : ''),
            'generatedAt' => now(),
            'backUrl' => route('demandeEvenement.index', $request->query()),
            'summary' => [
                'Demandes' => $demandes->count(),
                'En attente' => $demandes->where('statut', 'en_attente')->count(),
                'Validées' => $demandes->where('statut', 'valide')->count(),
                'Clôturées' => $demandes->where('statut', 'ferme')->count(),
            ],
            'sections' => [[
                'title' => null,
                'columns' => ['Événement', 'Type', 'Contact organisateur', 'Statut', 'Reçue le', 'Description'],
                'rows' => $demandes->map(fn (DemandeEvenement $demande) => [
                    $demande->nom_evenement,
                    $demande->type_evenement,
                    $demande->contact_organisateur,
                    $statuts[$demande->statut] ?? $demande->statut,
                    $demande->created_at?->format('d/m/Y H:i'),
                    $demande->description,
                ])->all(),
            ]],
        ]);
    }

    private function filteredDemandes(Request $request, string $search, string $status, string $typeEvenement): Builder
    {
        $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);

        return DemandeEvenement::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('nom_evenement', 'like', '%'.$search.'%')
                        ->orWhere('contact_organisateur', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%');
                });
            })
            ->when($status !== '', fn ($query) => $query->where('statut', $status))
            ->when($typeEvenement !== '', fn ($query) => $query->where('type_evenement', $typeEvenement))
            ->when($request->filled('date_debut'), fn ($query) => $query->whereDate('created_at', '>=', $request->query('date_debut')))
            ->when($request->filled('date_fin'), fn ($query) => $query->whereDate('created_at', '<=', $request->query('date_fin')));
    }

    // Ajouter une demande
    public function store(StoreDemandeEvenementRequest $request)
    {
        $validated = $request->validated();

        $affichePath = null;
        if ($request->hasFile('affiche')) {
            $affichePath = $request->file('affiche')->store('affiches', 'public');
        }

        DemandeEvenement::create([
            'nom_evenement' => $validated['nom_evenement'],
            'contact_organisateur' => $validated['contact_organisateur'],
            'description' => $validated['description'],
            'type_evenement' => $validated['type_evenement'],
            'statut' => $validated['statut'],
            'affiche' => $affichePath,
        ]);

        return redirect()->back()->with('success', 'Demande ajoutée avec succès.');
    }

    // Modifier une demande
    public function update(UpdateDemandeEvenementRequest $request, DemandeEvenement $demandeEvenement)
    {
        $validated = $request->validated();

        if ($request->hasFile('affiche')) {
            // Supprimer l'ancienne affiche si elle existe
            if ($demandeEvenement->affiche) {
                Storage::disk('public')->delete($demandeEvenement->affiche);
            }
            $demandeEvenement->affiche = $request->file('affiche')->store('affiches', 'public');
        }

        $demandeEvenement->update([
            'nom_evenement' => $validated['nom_evenement'],
            'contact_organisateur' => $validated['contact_organisateur'],
            'description' => $validated['description'],
            'type_evenement' => $validated['type_evenement'],
            'statut' => $validated['statut'],
        ]);

        return redirect()->back()->with('success', 'Demande modifiée avec succès.');
    }

    // Supprimer une demande
    public function destroy(DemandeEvenement $demandeEvenement)
    {
        if ($demandeEvenement->affiche) {
            Storage::disk('public')->delete($demandeEvenement->affiche);
        }
        $demandeEvenement->delete();

        return redirect()->back()->with('success', 'Demande supprimée avec succès.');
    }

    // Changer le statut rapidement
    public function changeStatus(ChangeDemandeEvenementStatusRequest $request, DemandeEvenement $demandeEvenement)
    {
        $validated = $request->validated();

        $demandeEvenement->update([
            'statut' => $validated['statut'],
        ]);

        return redirect()->back()->with('success', 'Statut mis à jour avec succès.');
    }
}
