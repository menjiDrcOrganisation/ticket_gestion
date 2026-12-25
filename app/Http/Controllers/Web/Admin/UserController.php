<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Mail\EnvoiMotDePasseMail;
use App\Models\Admin;
use App\Models\Organisateur;
use App\Models\Scanneur;
use App\Models\User;
use App\Services\EmailDeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate(['actif' => ['nullable', Rule::in(['actif', 'desactive'])]]);
        $search = trim((string) $request->query('q', ''));
        $status = $validated['actif'] ?? '';
        $gerables = $request->user()->rolesGerables();

        $users = User::query()
            ->whereIn('role', $gerables)
            ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when(in_array($request->query('role'), $gerables, true), fn ($q) => $q->where('role', $request->query('role')))
            ->when($status !== '', fn ($q) => $q->where('actif', $status === 'actif'))
            ->orderBy('role')->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $compteurs = User::query()->whereIn('role', $gerables)
            ->groupBy('role')->selectRaw('role, COUNT(*) as n')->pluck('n', 'role');

        return view('users.index', [
            'users' => $users,
            'search' => $search,
            'status' => $status,
            'compteurs' => $compteurs,
        ]);
    }

    public function store(StoreUserRequest $request, EmailDeliveryService $emailDelivery): RedirectResponse
    {
        $v = $request->validated();
        $motDePasseTemporaire = $v['password'];
        $userCree = null;

        DB::transaction(function () use ($v, &$userCree) {
            $user = User::create([
                'name' => $v['name'],
                'email' => $v['email'],
                'password' => $v['password'],
                'role' => $v['role'],
                'must_change_password' => true,
            ]);

            // Profil métier associé : sans lui, le compte serait inutilisable.
            match ($v['role']) {
                User::ROLE_ADMIN => Admin::create(['user_id' => $user->id, 'telephone' => $v['telephone'] ?? '']),
                User::ROLE_ORGANISATEUR => Organisateur::create(['user_id' => $user->id, 'telephone' => $v['telephone'] ?? '']),
                User::ROLE_SCANNEUR => Scanneur::create(['user_id' => $user->id]),
            };
            $userCree = $user;
        });

        if ($userCree) {
            $emailDelivery->send(
                new EnvoiMotDePasseMail(
                    $userCree->name,
                    $userCree->email,
                    $motDePasseTemporaire,
                    route('login'),
                    '',
                    '',
                    null
                ),
                $userCree->email,
                true
            );
        }

        return back()->with('success', 'Compte créé.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $v = $request->validated();

        $v['role'] ??= $user->role;

        if ($user->is($request->user()) && ($v['role'] !== $user->role || $request->has('actif') && ! $request->boolean('actif'))) {
            return back()->with('error', 'Vous ne pouvez pas modifier votre propre rôle ni désactiver votre compte.');
        }
        if ($v['role'] !== $user->role && ($user->organisateur?->evenements()->exists() || $user->scanneur?->evenements()->exists())) {
            return back()->with('error', 'Ce compte est rattaché à des événements : son rôle ne peut pas changer.');
        }

        DB::transaction(function () use ($v, $user, $request) {
            $user->fill([
                'name' => $v['name'],
                'email' => $v['email'],
                'role' => $v['role'],
                'actif' => $request->has('actif') ? $request->boolean('actif') : $user->actif,
            ]);
            if (! empty($v['password'])) {
                $user->password = $v['password'];
            }
            $user->save();

            match ($user->role) {
                User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN => $user->admin ?? Admin::create(['user_id' => $user->id, 'telephone' => '']),
                User::ROLE_ORGANISATEUR => $user->organisateur ?? Organisateur::create(['user_id' => $user->id, 'telephone' => '']),
                User::ROLE_SCANNEUR => $user->scanneur ?? Scanneur::create(['user_id' => $user->id]),
            };
        });

        return back()->with('success', 'Compte mis à jour.');
    }

    /** On ne supprime pas un compte lié à de l'activité : on le désactive. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user()) || $user->isSuperAdmin()) {
            return back()->with('error', 'Ce compte ne peut pas être supprimé.');
        }
        abort_unless($request->user()->peutGererCompte($user), 403);

        $hasActivity = $user->organisateur?->evenements()->withTrashed()->exists()
            || $user->scanneur?->evenements()->withTrashed()->exists()
            || \App\Models\AuditLog::where('user_id', $user->id)->exists()
            || \App\Models\Scan::where('user_id', $user->id)->exists();

        if ($hasActivity) {
            $user->update(['actif' => false]);

            return back()->with('success', 'Compte désactivé (historique conservé).');
        }

        $user->delete();

        return back()->with('success', 'Compte supprimé.');
    }
}
