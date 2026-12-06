@extends('layouts.backoffice')
@section('title', 'Organisateurs')
@section('breadcrumb', 'Administration · Organisateurs')
@php use App\Enums\Devise; @endphp
@section('content')
<x-bo.page-header title="Organisateurs" subtitle="Partenaires qui vendent leurs événements sur Kimia Ticket">
    <x-slot:actions>@can('gerer')<button class="btn-primary" @click="$dispatch('open-modal', 'create')"><x-heroicon-o-plus class="h-4 w-4"/> Ajouter un organisateur</button>@endcan</x-slot:actions>
</x-bo.page-header>
<div class="card">
    <x-bo.filters>
        <div class="min-w-[240px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom, email, téléphone"></div>
        <x-bo.select name="statut" label="État" :options="['actif' => 'Actif', 'desactive' => 'Désactivé']" :value="$status" placeholder="Tous" class="w-40"/>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Organisateur</th><th>Téléphone</th><th>Événements</th><th class="text-right">Solde CDF</th><th class="text-right">Solde USD</th><th class="text-right"></th></tr></thead>
            <tbody>
            @forelse($organisateurs as $o)
                <tr x-data>
                    <td class="text-ink-muted">{{ $organisateurs->firstItem() + $loop->index }}</td>
                    <td><div class="font-medium">{{ $o->user?->name }} @unless($o->user?->actif)<span class="badge-muted ml-1">Désactivé</span>@endunless</div><div class="text-xs text-ink-muted">{{ $o->user?->email }}</div></td>
                    <td>{{ $o->telephone }}</td>
                    <td>{{ $o->evenements_count }}</td>
                    <td class="text-right font-semibold">{{ Devise::CDF->format($soldes[$o->id]['CDF']['disponible'] ?? 0) }}</td>
                    <td class="text-right font-semibold">{{ Devise::USD->format($soldes[$o->id]['USD']['disponible'] ?? 0) }}</td>
                    <td class="text-right">
                        <div class="inline-flex gap-1">
                            <a href="{{ route('evenements.index', ['q' => $o->user?->email]) }}" class="btn-icon" title="Événements"><x-heroicon-o-calendar-days class="h-4 w-4"/></a>
                            @can('gerer')
                            <button class="btn-icon" @click="$dispatch('open-modal', 'edit-{{ $o->id }}')"><x-heroicon-o-pencil-square class="h-4 w-4"/></button>
                            <form method="POST" action="{{ route('admin.organisateurs.destroy', $o) }}" data-confirm="Supprimer cet organisateur ? (désactivation s'il a des événements)">@csrf @method('DELETE')<button class="btn-icon hover:text-kimia-text"><x-heroicon-o-trash class="h-4 w-4"/></button></form>
                            @endcan
                        </div>
                        <x-bo.modal name="edit-{{ $o->id }}" title="Modifier l'organisateur">
                            <form method="POST" action="{{ route('admin.organisateurs.update', $o) }}" class="space-y-4 text-left">@csrf @method('PUT')
                                <x-bo.field name="name" label="Nom" :value="$o->user?->name" required/>
                                <x-bo.field name="email" type="email" label="Email" :value="$o->user?->email" required/>
                                <x-bo.field name="telephone" label="Téléphone" :value="$o->telephone" required/>
                                <x-bo.field name="password" type="password" label="Nouveau mot de passe" help="Laisser vide pour ne pas changer." autocomplete="new-password"/>
                                <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
                            </form>
                        </x-bo.modal>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-bo.empty title="Aucun organisateur" icon="user-group"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $organisateurs->links() }}
</div>
@can('gerer')
<x-bo.modal name="create" title="Nouvel organisateur">
    <form method="POST" action="{{ route('admin.organisateurs.store') }}" class="space-y-4">@csrf
        <x-bo.field name="name" label="Nom" required/>
        <x-bo.field name="email" type="email" label="Email" required/>
        <x-bo.field name="telephone" label="Téléphone" required/>
        <x-bo.field name="password" type="password" label="Mot de passe provisoire" required autocomplete="new-password"/>
        <div class="flex justify-end"><button class="btn-primary">Créer</button></div>
    </form>
</x-bo.modal>
@endcan
@endsection
