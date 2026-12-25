@extends('layouts.backoffice')
@section('title', 'Comptes')
@section('breadcrumb', 'Administration · Comptes')
@php($roles = ['super_admin' => 'Super administrateur', 'admin' => 'Administrateur', 'organisateur' => 'Organisateur', 'scanneur' => 'Contrôleur'])
@php($gerables = array_intersect_key($roles, array_flip(auth()->user()->rolesGerables())))
@section('content')
<x-bo.page-header title="Comptes" :subtitle="auth()->user()->isSuperAdmin() ? 'Vous gérez les comptes administrateurs. Les admins gèrent organisateurs et contrôleurs.' : 'Vous gérez les organisateurs et les contrôleurs. Un compte lié à de l\'activité est désactivé, jamais supprimé.'">
    @if($gerables)
        <x-slot:actions><button class="btn-primary" @click="$dispatch('open-modal', 'create')"><x-heroicon-o-plus class="h-4 w-4"/> Créer un compte</button></x-slot:actions>
    @endif
</x-bo.page-header>
<div class="mb-5 flex flex-wrap gap-2">
    <a href="{{ route('user.index') }}" @class(['btn-sm rounded-full', 'btn-dark' => ! request('role'), 'btn-outline' => request('role')])>Tous · {{ $compteurs->sum() }}</a>
    @foreach($gerables as $k => $l)<a href="{{ route('user.index', ['role' => $k]) }}" @class(['btn-sm rounded-full', 'btn-dark' => request('role') === $k, 'btn-outline' => request('role') !== $k])>{{ $l }} · {{ $compteurs[$k] ?? 0 }}</a>@endforeach
</div>
<div class="card">
    <x-bo.filters>@if(request('role'))<input type="hidden" name="role" value="{{ request('role') }}">@endif
        <div class="min-w-[240px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom ou email"></div>
        <x-bo.select name="actif" label="État" :options="['actif' => 'Actif', 'desactive' => 'Désactivé']" :value="$status" placeholder="Tous" class="w-40"/>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Compte</th><th>Rôle</th><th>État</th><th>Créé le</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @forelse($users as $u)
                @php($editable = auth()->user()->peutGererCompte($u))
                <tr x-data>
                    <td class="text-ink-muted">{{ $users->firstItem() + $loop->index }}</td>
                    <td><div class="font-medium">{{ $u->name }}</div><div class="text-xs text-ink-muted">{{ $u->email }}</div></td>
                    <td><span class="{{ $u->canSupervise() ? 'badge-dark' : 'badge-neutral' }}">{{ $u->roleLabel() }}</span></td>
                    <td>@if($u->actif)<span class="badge-success">Actif</span>@else<span class="badge-muted">Désactivé</span>@endif</td>
                    <td class="text-ink-muted">{{ $u->created_at?->format('d/m/Y') }}</td>
                    <td class="text-right">
                        @if($editable)
                            <div class="inline-flex gap-1">
                                <button class="btn-icon" @click="$dispatch('open-modal', 'edit-{{ $u->id }}')"><x-heroicon-o-pencil-square class="h-4 w-4"/></button>
                                @unless($u->is(auth()->user()) || $u->isSuperAdmin())
                                    <form method="POST" action="{{ route('users.destroy', $u) }}" data-confirm="Supprimer ou désactiver ce compte ?">@csrf @method('DELETE')<button class="btn-icon hover:text-kimia-text"><x-heroicon-o-trash class="h-4 w-4"/></button></form>
                                @endunless
                            </div>
                            <x-bo.modal name="edit-{{ $u->id }}" title="Modifier le compte">
                                <form method="POST" action="{{ route('users.update', $u) }}" class="space-y-4 text-left">@csrf @method('PUT')
                                    <x-bo.field name="name" label="Nom" :value="$u->name" required/>
                                    <x-bo.field name="email" type="email" label="Email" :value="$u->email" required/>
                                    @unless($u->is(auth()->user()))
                                        <x-bo.select name="role" label="Rôle" :options="$gerables" :value="$u->role" required/>
                                    @endunless
                                    <x-bo.field name="password" type="password" label="Nouveau mot de passe" help="Laisser vide pour ne pas changer." autocomplete="new-password"/>
                                    @unless($u->is(auth()->user()))
                                        <input type="hidden" name="actif" value="0">
                                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="actif" value="1" @checked($u->actif) class="rounded border-line text-kimia-action"> Compte actif</label>
                                    @endunless
                                    <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
                                </form>
                            </x-bo.modal>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-bo.empty title="Aucun compte" icon="users"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
</div>
<x-bo.modal name="create" title="Créer un compte">
    <form method="POST" action="{{ route('users.store') }}" class="space-y-4">@csrf
        <x-bo.field name="name" label="Nom" required/>
        <x-bo.field name="email" type="email" label="Email" required/>
        <x-bo.select name="role" label="Rôle" :options="$gerables" required/>
        <x-bo.field name="telephone" label="Téléphone"/>
        <x-bo.field name="password" type="password" label="Mot de passe provisoire" help="8 caractères minimum, lettres et chiffres." required autocomplete="new-password"/>
        <div class="flex justify-end"><button class="btn-primary">Créer</button></div>
    </form>
</x-bo.modal>
@endsection
