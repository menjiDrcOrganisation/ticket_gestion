@extends('layouts.backoffice')
@section('title', 'Mes contrôleurs')
@section('breadcrumb', 'Jour J · Mes contrôleurs')
@php($libelle = fn ($e) => $e->nom.' · '.$e->date_debut?->format('d/m/Y'))
@section('content')
<x-bo.page-header title="Mes contrôleurs" subtitle="Créez d'autres contrôleurs pour scanner plus vite à l'entrée. Ils s'ajoutent au contrôleur principal de chaque événement, et chacun ne voit que les événements que vous lui confiez.">
    <x-slot:actions><button class="btn-primary" @click="$dispatch('open-modal', 'create')"><x-heroicon-o-plus class="h-4 w-4"/> Ajouter un contrôleur</button></x-slot:actions>
</x-bo.page-header>

@if(session('controleur_code'))
    @php($c = session('controleur_code'))
    <div class="card mb-5 border-warning/40 bg-warning-soft p-5">
        <div class="font-semibold">Nouveau mot de passe provisoire de {{ $c['nom'] }}</div>
        <p class="mt-1 text-sm text-ink-muted">Il ne sera plus affiché. Transmettez-le à votre contrôleur : il devra le changer à sa prochaine connexion.</p>
        <div class="mt-3 flex flex-wrap gap-6 font-mono text-sm">
            <span>Email : <strong>{{ $c['email'] }}</strong></span>
            <span>Mot de passe : <strong>{{ $c['code'] }}</strong></span>
        </div>
    </div>
@endif

<div class="card">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom ou e-mail"></div>
        <x-bo.select name="event_id" label="Événement confié" :options="$evenements->pluck('nom', 'id')" :value="$selectedEventId" placeholder="Tous" class="w-52"/>
        <x-bo.select name="statut" label="État" :options="['actif' => 'Actif', 'a_changer' => 'Mot de passe à changer', 'desactive' => 'Désactivé']" :value="$status" placeholder="Tous" class="w-48"/>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Contrôleur</th><th>Événements confiés</th><th>Scans</th><th>État</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
            @forelse($controleurs as $s)
                @php($u = $s->user)
                <tr x-data>
                    <td class="text-ink-muted">{{ $loop->iteration }}</td>
                    <td><div class="font-medium">{{ $u->name }}</div><div class="text-xs text-ink-muted">{{ $u->email }}</div></td>
                    <td>
                        @forelse($s->evenementsConfies as $e)
                            <span class="badge-neutral mb-1 mr-1">{{ $e->nom }}</span>
                        @empty
                            <span class="text-sm text-ink-muted">Aucun : il ne peut rien scanner</span>
                        @endforelse
                    </td>
                    <td class="tabular-nums">{{ $scans[$u->id] ?? 0 }}</td>
                    <td>
                        @if(! $u->actif)<span class="badge-muted">Désactivé</span>
                        @elseif($u->must_change_password)<span class="badge-warning">Mot de passe à changer</span>
                        @else<span class="badge-success">Actif</span>@endif
                    </td>
                    <td class="text-right">
                        <div class="inline-flex gap-1">
                            <button class="btn-icon" title="Modifier et affecter" @click="$dispatch('open-modal', 'edit-{{ $s->id }}')"><x-heroicon-o-pencil-square class="h-4 w-4"/></button>
                            <form method="POST" action="{{ route('controleurs.reinitialiser', $s) }}" data-confirm="Générer un nouveau mot de passe provisoire pour {{ $u->name }} ?">@csrf<button class="btn-icon" title="Réinitialiser le mot de passe"><x-heroicon-o-key class="h-4 w-4"/></button></form>
                            <form method="POST" action="{{ route('controleurs.destroy', $s) }}" data-confirm="Retirer {{ $u->name }} ? S'il a déjà scanné des billets, son compte est désactivé (historique conservé).">@csrf @method('DELETE')<button class="btn-icon hover:text-kimia-text" title="Retirer"><x-heroicon-o-trash class="h-4 w-4"/></button></form>
                        </div>
                        <x-bo.modal name="edit-{{ $s->id }}" title="Modifier le contrôleur">
                            <form method="POST" action="{{ route('controleurs.update', $s) }}" class="space-y-4 text-left">@csrf @method('PUT')
                                <x-bo.field name="name" label="Nom" :value="$u->name" required/>
                                <x-bo.field name="email" type="email" label="Email" :value="$u->email" required/>
                                <div>
                                    <span class="label">Événements confiés</span>
                                    <div class="max-h-56 space-y-2 overflow-y-auto rounded-xl border border-line p-3">
                                        @forelse($evenements as $e)
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="evenements[]" value="{{ $e->id }}" @checked($s->evenementsConfies->contains($e->id)) class="rounded border-line text-kimia-action"> {{ $libelle($e) }}</label>
                                        @empty
                                            <p class="text-sm text-ink-muted">Aucun événement ne vous est encore attribué.</p>
                                        @endforelse
                                    </div>
                                </div>
                                <input type="hidden" name="actif" value="0">
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="actif" value="1" @checked($u->actif) class="rounded border-line text-kimia-action"> Compte actif</label>
                                <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
                            </form>
                        </x-bo.modal>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-bo.empty title="Aucun contrôleur" icon="identification">Ajoutez les personnes qui scanneront les billets à l'entrée, puis confiez-leur vos événements. Vous pouvez aussi scanner vous-même.</x-bo.empty></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-bo.modal name="create" title="Ajouter un contrôleur" :show="$errors->any()">
    <form method="POST" action="{{ route('controleurs.store') }}" class="space-y-4">@csrf
        <x-bo.field name="name" label="Nom" required/>
        <x-bo.field name="email" type="email" label="Email" help="Il se connectera avec cette adresse." required/>
        <x-bo.field name="password" type="password" label="Mot de passe provisoire" help="8 caractères minimum, lettres et chiffres. Il devra le changer à sa première connexion." required autocomplete="new-password"/>
        <div>
            <span class="label">Événements confiés</span>
            <div class="max-h-56 space-y-2 overflow-y-auto rounded-xl border border-line p-3">
                @forelse($evenements as $e)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="evenements[]" value="{{ $e->id }}" @checked(in_array($e->id, old('evenements', []))) class="rounded border-line text-kimia-action"> {{ $libelle($e) }}</label>
                @empty
                    <p class="text-sm text-ink-muted">Aucun événement ne vous est encore attribué.</p>
                @endforelse
            </div>
            @error('evenements.*')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="flex justify-end"><button class="btn-primary">Ajouter</button></div>
    </form>
</x-bo.modal>
@endsection
