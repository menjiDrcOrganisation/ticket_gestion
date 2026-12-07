<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\EvenementStatut;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evenement\UpdateEvenementRequest;
use App\Http\Requests\StoreEvenementRequest;
use App\Models\Evenement;
use App\Models\EvenementTypeBillet;
use App\Models\Organisateur;
use App\Models\Ressource;
use App\Models\Scan;
use App\Models\TypeBillet;
use App\Models\TypeEvenement;
use App\Rules\TelephoneValide;
use App\Services\DashboardMetricsService;
use App\Services\EvenementCreationService;
use App\Services\EvenementMailService;
use App\Services\NotificationDispatchService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EvenementController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');
        $typeEvenementId = $request->query('type_evenement_id');
        $archives = $request->boolean('archives');

        $evenements = $this->filteredEvenements($request, $search, $status, $typeEvenementId, $archives)
            ->orderByDesc('date_debut')
            ->paginate(12)
            ->withQueryString();

        $compteurs = Evenement::query()->groupBy('statut')->selectRaw('statut, COUNT(*) as n')->pluck('n', 'statut');

        return view('evenements.index', [
            'evenements' => $evenements,
            'compteurs' => $compteurs,
            'typeEvenements' => TypeEvenement::orderBy('nom_type')->get(['id', 'nom_type']),
            'search' => $search,
            'status' => $status,
            'typeEvenementId' => $typeEvenementId,
            'archives' => $archives,
            'nonAttribues' => Evenement::whereNull('organisateur_id')->count(),
            'dateDebut' => $request->query('date_debut', ''),
            'dateFin' => $request->query('date_fin', ''),
        ]);
    }

    public function report(Request $request): View
    {
        $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');
        $typeEvenementId = $request->query('type_evenement_id');
        $archives = $request->boolean('archives');
        $evenements = $this->filteredEvenements($request, $search, $status, $typeEvenementId, $archives)
            ->orderByDesc('date_debut')
            ->get();

        $rows = $evenements->map(function (Evenement $evenement): array {
            $initial = (int) $evenement->places_initiales;
            $vendus = max(0, $initial - (int) $evenement->places_restantes);

            return [
                $evenement->nom,
                $evenement->typeEvenement?->nom_type ?? 'Sans type',
                $evenement->date_debut?->format('d/m/Y'),
                $evenement->organisateur?->user?->name ?? 'Non attribué',
                $vendus.' / '.$initial,
                $evenement->statut?->label(),
            ];
        })->all();

        return view('reports.printable', [
            'title' => 'Rapport des événements',
            'subtitle' => 'Événements par date de début'.($search !== '' ? ' · recherche : '.$search : ''),
            'generatedAt' => now(),
            'backUrl' => route('evenements.index', $request->query()),
            'summary' => [
                'Événements' => $evenements->count(),
                'Ouverts' => $evenements->where('statut', EvenementStatut::OUVERT)->count(),
                'Archivés' => $evenements->whereNotNull('deleted_at')->count(),
            ],
            'sections' => [[
                'title' => null,
                'columns' => ['Événement', 'Type', 'Date', 'Organisateur', 'Billets vendus / capacité', 'Statut'],
                'rows' => $rows,
            ]],
        ]);
    }

    private function filteredEvenements(Request $request, string $search, string $status, mixed $typeEvenementId, bool $archives): Builder
    {
        $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ]);

        return Evenement::with(['organisateur.user', 'typeEvenement', 'ressource'])
            ->withSum('tarifs as places_initiales', 'quantite_initiale')
            ->withSum('tarifs as places_restantes', 'nombre_billet')
            ->when($archives, fn ($q) => $q->onlyTrashed())
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('nom', 'like', "%{$search}%")
                        ->orWhere('url_evenement', 'like', "%{$search}%")
                        ->orWhere('adresse', 'like', "%{$search}%")
                        ->orWhere('salle', 'like', "%{$search}%")
                        ->orWhereHas('organisateur.user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '' && EvenementStatut::tryFrom($status), fn ($q) => $q->where('statut', $status))
            ->when(! empty($typeEvenementId), fn ($q) => $q->where('type_evenement_id', (int) $typeEvenementId))
            ->when($request->boolean('non_attribues'), fn ($q) => $q->whereNull('organisateur_id'))
            ->when($request->filled('date_debut'), fn ($q) => $q->whereDate('date_debut', '>=', $request->query('date_debut')))
            ->when($request->filled('date_fin'), fn ($q) => $q->whereDate('date_debut', '<=', $request->query('date_fin')));
    }

    public function create(Request $request): View
    {
        $typeEvenements = TypeEvenement::orderBy('nom_type')->get();
        $typeEvenementName = trim((string) $request->query('type_evenement', ''));
        $typeEvenement = $typeEvenements->first(fn (TypeEvenement $type) => mb_strtolower(trim($type->nom_type)) === mb_strtolower($typeEvenementName));

        return view('evenements.create', [
            'typeBillets' => TypeBillet::where('actif', true)->orderBy('nom_type')->get(),
            'typeEvenements' => $typeEvenements,
            'organisateurs' => Organisateur::with('user:id,name,email')->get()->sortBy('user.name'),
            'typeEvenementId' => $typeEvenement?->id,
            'typeEvenementNom' => $typeEvenement ? '' : $typeEvenementName,
        ]);
    }

    public function store(StoreEvenementRequest $request, EvenementCreationService $service, EvenementMailService $mails, NotificationDispatchService $notifications): RedirectResponse
    {
        $validated = $request->validated();
        $saveAsDraft = ($validated['enregistrer_comme'] ?? null) === 'brouillon';
        if ($saveAsDraft) {
            $validated['publier'] = false;
        }

        $creation = $service->create($validated, true);
        $evenement = $creation['evenement']->load('organisateur.user');

        $identifiantsScanneur = ['email' => $creation['scanneur_email'], 'mot_de_passe' => $creation['scanneur_code']];

        if (! $evenement->estAttribue()) {
            return redirect()->route('evenements.show', $evenement)
                ->with('scanneur_credentials', $identifiantsScanneur)
                ->with('warning', 'Événement créé en brouillon, sans organisateur. Attribuez-le à un organisateur pour pouvoir ouvrir la vente.');
        }

        $sent = $mails->envoyerApresCreation($creation);
        $this->notifierOrganisateur($notifications, $evenement, 'Nouvel événement créé',
            sprintf("Bonjour %s,\n\nL’événement « %s » vient d’être créé sur la plateforme.", $evenement->organisateur?->user?->name ?? '', $evenement->nom),
            'event_created', 'event-created-'.$evenement->id);

        $message = $saveAsDraft
            ? 'Événement enregistré comme brouillon. Il reste invisible sur le site jusqu’à sa publication.'
            : ($creation['organisateur_existant']
                ? 'Événement créé et rattaché au compte organisateur existant.'
                : 'Événement créé avec un nouveau compte organisateur.');

        return redirect()->route('evenements.show', $evenement)
            ->with('scanneur_credentials', $identifiantsScanneur)
            ->with($sent ? 'success' : 'warning', $message.($sent ? ' Les accès ont été envoyés à l\'organisateur.' : ' L\'email d\'accès n\'a pas pu partir : utilisez « Renvoyer les accès ».'));
    }

    /** Recherche d'un organisateur par e-mail (formulaire de création : nom et téléphone non redemandés). */
    public function lookupOrganisateur(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = EvenementCreationService::findUserByEmail((string) $request->query('email', ''));

        if (! $user) {
            return response()->json(['exists' => false]);
        }

        if ($user->role !== 'organisateur') {
            return response()->json([
                'exists' => false,
                'conflict' => true,
                'message' => 'Cette adresse e-mail est déjà utilisée par un compte qui n\'est pas un organisateur.',
            ]);
        }

        return response()->json([
            'exists' => true,
            'name' => $user->name,
            'telephone' => $user->organisateur?->telephone,
            'evenements_count' => $user->organisateur ? $user->organisateur->evenements()->count() : 0,
        ]);
    }

    /** Attribution (ou changement) de l'organisateur après la création. */
    public function attribuer(Request $request, Evenement $evenement, EvenementCreationService $service, EvenementMailService $mails, NotificationDispatchService $notifications): RedirectResponse
    {
        $this->authorize('assign', $evenement);

        $mode = $request->input('organisateur_mode', 'existant');
        $v = $request->validate([
            'organisateur_mode' => 'required|in:existant,nouveau',
            'organisateur_id' => [$mode === 'existant' ? 'required' : 'nullable', 'integer', 'exists:organisateurs,id'],
            'nom_organisateur' => ['nullable', 'string', 'max:255'],
            'email_organisateur' => [$mode === 'nouveau' ? 'required' : 'nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30', new TelephoneValide],
        ]);

        $ancien = $evenement->organisateur?->user?->name;
        $result = $service->attribuer($evenement, $v);
        $evenement = $result['evenement'];
        $nouveau = $evenement->organisateur->user->name;

        $sent = $mails->envoyerApresCreation($result);
        $this->notifierOrganisateur($notifications, $evenement, 'Événement attribué',
            sprintf("Bonjour %s,\n\nL’événement « %s » vous a été attribué sur Kimia Ticket.", $nouveau, $evenement->nom),
            'event_assigned', 'event-assigned-'.$evenement->id.'-'.$evenement->organisateur_id);

        return back()->with($sent ? 'success' : 'warning',
            ($ancien ? "Organisateur changé : {$ancien} → {$nouveau}." : "Événement attribué à {$nouveau}.")
            .($sent ? ' Les accès lui ont été envoyés.' : ' L\'email d\'accès n\'a pas pu partir.'));
    }

    public function show(Evenement $evenement, DashboardMetricsService $metrics): View
    {
        $evenement->load(['organisateur.user', 'scanneur.user', 'typeEvenement', 'ressource', 'tarifs.typeBillet']);

        return view('evenements.show', [
            'evenement' => $evenement,
            'stats' => $metrics->organisateurData([$evenement->id]),
            'transactions' => $evenement->transactions()->with('typeBillet')->latest()->limit(8)->get(),
            'scans' => Scan::with(['billet:id,nom_auteur,code_billet', 'user:id,name'])->where('evenement_id', $evenement->id)->latest('id')->limit(10)->get(),
            'scansRefuses' => Scan::where('evenement_id', $evenement->id)->where('resultat', Scan::REFUSE)->count(),
            'typeBillets' => TypeBillet::where('actif', true)->orderBy('nom_type')->get(),
            'typeEvenements' => TypeEvenement::orderBy('nom_type')->get(),
            'organisateurs' => Organisateur::with('user:id,name,email')->get()->sortBy('user.name'),
        ]);
    }

    public function edit(Evenement $evenement): RedirectResponse
    {
        return redirect()->route('evenements.show', [$evenement, 'edit' => 1]);
    }

    public function update(UpdateEvenementRequest $request, Evenement $evenement): RedirectResponse
    {
        $v = $request->validated();

        DB::transaction(function () use ($v, $request, $evenement) {
            $evenement->update([
                'nom' => $v['nom'],
                'type_evenement_id' => $v['type_evenement_id'] ?? $evenement->type_evenement_id,
                'date_debut' => Carbon::parse($v['date_debut'].' '.$v['heure_debut']),
                'date_fin' => Carbon::parse($v['date_fin'].' '.$v['heure_fin']),
                'heure_debut' => $v['heure_debut'],
                'heure_fin' => $v['heure_fin'],
                'adresse' => $v['adresse'],
                'salle' => $v['salle'],
            ]);

            $ressource = $evenement->ressource()->latest('id')->first();
            $data = array_filter([
                'nom_artiste' => $v['nom_artiste'] ?? null,
                'phrase_accroche' => $v['acroche'] ?? null,
                'a_propos' => $v['a_propos'] ?? null,
            ], fn ($x) => $x !== null);

            if ($request->hasFile('photo_affiche')) {
                if ($ressource?->photo_affiche) {
                    Storage::disk('public')->delete($ressource->photo_affiche);
                }
                $data['photo_affiche'] = $request->file('photo_affiche')->store('affiches', 'public');
            }

            if ($ressource) {
                $ressource->update($data);
            } elseif ($data !== []) {
                Ressource::create($data + ['nom_artiste' => 'Artiste', 'evenement_id' => $evenement->id]);
            }
        });

        if ($evenement->wasChanged(['nom', 'date_debut', 'date_fin', 'heure_debut', 'heure_fin', 'adresse', 'salle'])) {
            try {
                app(NotificationDispatchService::class)->notifyEventBuyers($evenement, 'Mise à jour de votre événement',
                    sprintf("Bonjour,\n\nLes informations de l’événement « %s » ont été mises à jour : %s, %s à %s. Ton billet reste valable.",
                        $evenement->nom, $evenement->salle, $evenement->date_debut?->format('d/m/Y'), substr((string) $evenement->heure_debut, 0, 5)),
                    'event_updated', 'event-updated-'.$evenement->id.'-'.Str::uuid());
            } catch (\Throwable $e) {
                Log::error('Échec de la notification de mise à jour d’événement', ['evenement_id' => $evenement->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('evenements.show', $evenement)->with('success', 'Événement mis à jour.');
    }

    /**
     * Ajustement des catégories : le prix ne change plus une fois des billets vendus dans la catégorie,
     * le stock ne peut pas descendre sous le nombre de places déjà vendues.
     */
    public function updateTarifs(Request $request, Evenement $evenement): RedirectResponse
    {
        $this->authorize('update', $evenement);

        $v = $request->validate([
            'tarifs' => 'array',
            'tarifs.*.quantite_initiale' => 'required|integer|min:0|max:100000',
            'tarifs.*.prix_unitaire' => 'required|numeric|min:1',
            'nouveau.type_billet_id' => ['nullable', 'integer', Rule::exists('type_billets', 'id')->where('actif', true),
                Rule::unique('evenement_type_billets', 'type_billet_id')->where('evenement_id', $evenement->id)],
            'nouveau.quantite' => 'nullable|required_with:nouveau.type_billet_id|integer|min:1',
            'nouveau.prix_unitaire' => 'nullable|required_with:nouveau.type_billet_id|numeric|min:1',
            'nouveau.devise' => 'nullable|required_with:nouveau.type_billet_id|in:CDF,USD',
        ]);

        DB::transaction(function () use ($v, $evenement) {
            foreach ($v['tarifs'] ?? [] as $id => $row) {
                $tarif = EvenementTypeBillet::where('evenement_id', $evenement->id)->lockForUpdate()->findOrFail($id);
                $vendus = $tarif->vendus();

                if ((int) $row['quantite_initiale'] < $vendus) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "tarifs.$id.quantite_initiale" => "{$tarif->typeBillet?->nom_type} : {$vendus} places déjà vendues ou réservées.",
                    ]);
                }
                if ($vendus > 0 && (float) $row['prix_unitaire'] !== (float) $tarif->prix_unitaire) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "tarifs.$id.prix_unitaire" => "{$tarif->typeBillet?->nom_type} : prix verrouillé, des billets ont déjà été vendus.",
                    ]);
                }

                $tarif->update([
                    'quantite_initiale' => (int) $row['quantite_initiale'],
                    'nombre_billet' => (int) $row['quantite_initiale'] - $vendus,
                    'prix_unitaire' => $row['prix_unitaire'],
                ]);
            }

            if (! empty($v['nouveau']['type_billet_id'])) {
                EvenementTypeBillet::create([
                    'evenement_id' => $evenement->id,
                    'type_billet_id' => $v['nouveau']['type_billet_id'],
                    'quantite_initiale' => $v['nouveau']['quantite'],
                    'nombre_billet' => $v['nouveau']['quantite'],
                    'prix_unitaire' => $v['nouveau']['prix_unitaire'],
                    'devise' => $v['nouveau']['devise'],
                ]);
            }
        });

        return back()->with('success', 'Catégories de billets mises à jour.');
    }

    /** Suppression réservée aux événements sans aucune vente ; sinon on archive. */
    public function destroy(Evenement $evenement): RedirectResponse
    {
        if ($evenement->hasSales()) {
            return back()->with('error', 'Cet événement a enregistré des ventes : il ne peut pas être supprimé. Fermez-le puis archivez-le.');
        }

        $evenement->delete();

        return redirect()->route('evenements.index')->with('success', 'Événement supprimé (récupérable dans les archives).');
    }

    public function resendMail(Evenement $evenement, EvenementMailService $mails): RedirectResponse
    {
        if (! $evenement->estAttribue()) {
            return back()->with('error', 'Aucun organisateur attribué : attribuez d\'abord l\'événement.');
        }

        try {
            $mails->renvoyer($evenement);
        } catch (\Throwable $e) {
            Log::error('Échec du renvoi des accès', ['evenement_id' => $evenement->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'Le renvoi a échoué. Vérifiez la configuration mail.');
        }

        return back()->with('success', 'Accès renvoyés à '.$evenement->organisateur->user->email.'.');
    }

    private function notifierOrganisateur(NotificationDispatchService $notifications, Evenement $evenement, string $titre, string $message, string $declencheur, string $cle): void
    {
        try {
            $notifications->notifyOrganizer($evenement, $titre, $message, $declencheur, $cle);
        } catch (\Throwable $e) {
            Log::error('Échec de notification organisateur', ['evenement_id' => $evenement->id, 'error' => $e->getMessage()]);
        }
    }
}
