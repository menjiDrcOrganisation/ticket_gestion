<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organisateur\StoreAdminOrganisateurRequest;
use App\Http\Requests\Organisateur\UpdateAdminOrganisateurRequest;
use App\Models\Organisateur;
use App\Models\User;
use App\Services\OrganisateurBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrganisateurController extends Controller
{
    public function index(Request $request, OrganisateurBalanceService $balances)
    {
        $validated = $request->validate(['statut' => ['nullable', Rule::in(['actif', 'desactive'])]]);
        $search = trim((string) $request->query('q', ''));
        $status = $validated['statut'] ?? '';

        $organisateurs = Organisateur::with('user')
            ->withCount('evenements')
            ->when($search !== '', fn ($q) => $q->where(fn ($organisateurs) => $organisateurs
                ->where('telephone', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->when($status !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('actif', $status === 'actif')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $soldes = $organisateurs->getCollection()->mapWithKeys(fn ($o) => [$o->id => $balances->forOrganisateur($o)]);

        return view('admin.organisateurs.index', compact('organisateurs', 'soldes', 'search', 'status'));
    }

    public function store(StoreAdminOrganisateurRequest $request)
    {
        $v = $request->validated();

        DB::transaction(function () use ($v): void {
            $user = User::create([
                'name' => $v['name'],
                'email' => $v['email'],
                'password' => $v['password'],
                'role' => User::ROLE_ORGANISATEUR,
                'must_change_password' => true,
            ]);
            Organisateur::create(['user_id' => $user->id, 'telephone' => $v['telephone']]);
        });

        return back()->with('success', 'Organisateur créé.');
    }

    public function update(UpdateAdminOrganisateurRequest $request, Organisateur $organisateur)
    {
        $v = $request->validated();

        DB::transaction(function () use ($v, $organisateur): void {
            $organisateur->user->fill(['name' => $v['name'], 'email' => $v['email']]);
            if (! empty($v['password'])) {
                $organisateur->user->password = $v['password'];
            }
            $organisateur->user->save();
            $organisateur->update(['telephone' => $v['telephone']]);
        });

        return back()->with('success', 'Organisateur mis à jour.');
    }

    public function destroy(Organisateur $organisateur)
    {
        if ($organisateur->evenements()->withTrashed()->exists() || $organisateur->retraits()->exists()) {
            $organisateur->user?->update(['actif' => false]);
            // Ses contrôleurs supplémentaires perdent l'accès avec lui
            \App\Models\User::whereIn('id', $organisateur->scanneurs()->whereDoesntHave('evenements')->pluck('user_id'))->update(['actif' => false]);

            return back()->with('success', 'Organisateur lié à des événements : compte désactivé, historique conservé.');
        }

        DB::transaction(function () use ($organisateur): void {
            $user = $organisateur->user;
            foreach ($organisateur->scanneurs()->with('user')->get() as $scanneur) {
                $compte = $scanneur->user;
                $scanneur->delete();
                $compte?->delete();
            }
            $organisateur->delete();
            $user?->delete();
        });

        return back()->with('success', 'Organisateur supprimé.');
    }
}
