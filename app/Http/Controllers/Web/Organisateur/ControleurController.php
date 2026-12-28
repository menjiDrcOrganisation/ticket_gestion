<?php

namespace App\Http\Controllers\Web\Organisateur;

use App\Http\Controllers\Controller;
use App\Models\Scan;
use App\Models\Scanneur;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Contrôleurs supplémentaires : l'organisateur crée d'autres comptes scanneurs pour aller plus vite
 * à l'entrée, les affecte à ses événements, réinitialise leur mot de passe et les retire.
 * Le contrôleur principal créé avec chaque événement reste inchangé. Il ne voit que les siens.
 */
class ControleurController extends Controller
{
    public function index(Request $request): View
    {
        $organisateur = $request->user()->organisateur;
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'event_id' => ['nullable', 'integer'],
            'statut' => ['nullable', Rule::in(['actif', 'a_changer', 'desactive'])],
        ]);
        $search = trim($validated['q'] ?? '');
        $status = $validated['statut'] ?? '';
        $evenements = $organisateur->evenements()->orderByDesc('date_debut')->get(['id', 'nom', 'date_debut', 'statut']);
        $eventId = (int) ($validated['event_id'] ?? 0);
        $eventId = $evenements->contains('id', $eventId) ? $eventId : null;

        return view('organisateurs.controleurs', [
            'controleurs' => $organisateur->scanneurs()->whereDoesntHave('evenements')
                ->when($search !== '', fn ($query) => $query->whereHas('user', fn ($user) => $user
                    ->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
                ->when($eventId !== null, fn ($query) => $query->whereHas('evenementsConfies', fn ($events) => $events->whereKey($eventId)))
                ->when($status === 'actif', fn ($query) => $query->whereHas('user', fn ($user) => $user->where('actif', true)->where('must_change_password', false)))
                ->when($status === 'a_changer', fn ($query) => $query->whereHas('user', fn ($user) => $user->where('actif', true)->where('must_change_password', true)))
                ->when($status === 'desactive', fn ($query) => $query->whereHas('user', fn ($user) => $user->where('actif', false)))
                ->with(['user', 'evenementsConfies' => fn ($q) => $q->orderBy('date_debut')])
                ->get()
                ->sortBy(fn (Scanneur $s) => $s->user?->name),
            'evenements' => $evenements,
            'scans' => Scan::whereIn('user_id', $organisateur->scanneurs()->whereDoesntHave('evenements')->pluck('user_id'))
                ->selectRaw('user_id, COUNT(*) as n')->groupBy('user_id')->pluck('n', 'user_id'),
            'search' => $search,
            'selectedEventId' => $eventId,
            'status' => $status,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organisateur = $request->user()->organisateur;
        $v = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'evenements' => ['array'],
            'evenements.*' => ['integer', Rule::exists('evenements', 'id')->where('organisateur_id', $organisateur->id)],
        ], [], ['name' => 'nom', 'password' => 'mot de passe']);

        DB::transaction(function () use ($v, $organisateur) {
            $user = User::create([
                'name' => $v['name'],
                'email' => Str::lower(trim($v['email'])),
                'password' => $v['password'],
                'role' => User::ROLE_SCANNEUR,
                'must_change_password' => true,
            ]);
            $scanneur = Scanneur::create(['user_id' => $user->id, 'organisateur_id' => $organisateur->id]);
            $scanneur->evenementsConfies()->sync($v['evenements'] ?? []);
        });

        return back()->with('success', 'Contrôleur ajouté. Transmettez-lui son email et son mot de passe provisoire : il devra le changer à sa première connexion.');
    }

    public function update(Request $request, Scanneur $scanneur): RedirectResponse
    {
        $this->autoriser($request, $scanneur);
        $organisateur = $request->user()->organisateur;

        $v = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($scanneur->user_id)],
            'actif' => ['nullable', 'boolean'],
            'evenements' => ['array'],
            'evenements.*' => ['integer', Rule::exists('evenements', 'id')->where('organisateur_id', $organisateur->id)],
        ], [], ['name' => 'nom']);

        DB::transaction(function () use ($v, $scanneur, $request) {
            $scanneur->user->update([
                'name' => $v['name'],
                'email' => Str::lower(trim($v['email'])),
                'actif' => $request->has('actif') ? $request->boolean('actif') : $scanneur->user->actif,
            ]);
            $scanneur->evenementsConfies()->sync($v['evenements'] ?? []);
        });

        return back()->with('success', 'Contrôleur mis à jour.');
    }

    /** Nouveau mot de passe provisoire, affiché une seule fois à l'organisateur. */
    public function reinitialiser(Request $request, Scanneur $scanneur): RedirectResponse
    {
        $this->autoriser($request, $scanneur);

        $code = Str::password(10, symbols: false);
        $scanneur->user->forceFill(['password' => $code, 'must_change_password' => true])->save();

        return back()
            ->with('success', 'Mot de passe réinitialisé pour '.$scanneur->user->name.'.')
            ->with('controleur_code', ['nom' => $scanneur->user->name, 'email' => $scanneur->user->email, 'code' => $code]);
    }

    /** Un contrôleur qui a déjà scanné est désactivé (historique conservé), sinon supprimé. */
    public function destroy(Request $request, Scanneur $scanneur): RedirectResponse
    {
        $this->autoriser($request, $scanneur);
        $user = $scanneur->user;

        if (Scan::where('user_id', $user->id)->exists()) {
            DB::transaction(function () use ($scanneur, $user) {
                $scanneur->evenementsConfies()->detach();
                $user->update(['actif' => false]);
            });

            return back()->with('success', 'Contrôleur désactivé : il a déjà scanné des billets, son historique est conservé.');
        }

        DB::transaction(function () use ($scanneur, $user) {
            $scanneur->evenementsConfies()->detach();
            $scanneur->delete();
            $user->delete();
        });

        return back()->with('success', 'Contrôleur supprimé.');
    }

    private function autoriser(Request $request, Scanneur $scanneur): void
    {
        // Uniquement ses contrôleurs supplémentaires, jamais le contrôleur principal d'un événement
        abort_unless(
            $scanneur->organisateur_id !== null
            && $scanneur->organisateur_id === $request->user()->organisateur?->id
            && ! $scanneur->evenements()->exists(),
            403
        );
    }
}
