@extends('layouts.backoffice')
@section('title', 'Demandes d\'événement')
@section('breadcrumb', 'Opérations · Demandes d\'événement')
@php($statuts = ['en_attente' => 'En attente', 'valide' => 'Validée', 'ferme' => 'Clôturée'])
@php($tones = ['en_attente' => 'warning', 'valide' => 'success', 'ferme' => 'muted'])
@section('content')
<x-bo.page-header title="Demandes d'événement" subtitle="Demandes reçues depuis le site public : à qualifier puis transformer en événement.">
    <x-slot:actions>@can('gerer')<button class="btn-outline" @click="$dispatch('open-modal', 'create')"><x-heroicon-o-plus class="h-4 w-4"/> Saisir une demande</button>@endcan</x-slot:actions>
</x-bo.page-header>
<div class="card">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom, contact, description"></div>
        <x-bo.select name="statut" label="Statut" :options="$statuts" :value="$status" placeholder="Tous" class="w-40"/>
        <x-bo.select name="type_evenement" label="Type" :options="$typeEvenements->combine($typeEvenements)" :value="$typeEvenement" placeholder="Tous" class="w-44"/>
        <div><label class="label">Reçues du</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
        <button type="submit" formaction="{{ route('demandeEvenement.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4"><x-heroicon-o-printer class="h-4 w-4"/> Rapport</button>
    </x-bo.filters>
    <div class="divide-y divide-line">
        @forelse($demandeEvenements as $dm)
            <div class="flex flex-col gap-4 px-5 py-4 md:flex-row md:items-center" x-data>
                @if($dm->affiche)<img src="{{ Storage::disk('public')->url($dm->affiche) }}" class="h-16 w-16 shrink-0 rounded-xl object-cover" alt="">@endif
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-display font-semibold">{{ $dm->nom_evenement }}</span><span class="badge-{{ $tones[$dm->statut] ?? 'neutral' }}">{{ $statuts[$dm->statut] ?? $dm->statut }}</span></div>
                    <div class="text-sm text-ink-muted">{{ $dm->type_evenement }} · {{ $dm->contact_organisateur }} · reçue {{ $dm->created_at->diffForHumans() }}</div>
                    <p class="mt-1 line-clamp-2 text-sm">{{ $dm->description }}</p>
                </div>
                @can('gerer')
                <div class="flex shrink-0 flex-wrap gap-2">
                    @if($dm->statut === 'en_attente')
                        <a href="{{ route('evenements.create', ['nom' => $dm->nom_evenement]) }}" class="btn-primary btn-sm">Créer l'événement</a>
                        <form method="POST" action="{{ route('demandeEvenement.changeStatus', $dm) }}">@csrf<input type="hidden" name="statut" value="valide"><button class="btn-outline btn-sm">Marquer validée</button></form>
                    @endif
                    @if($dm->statut !== 'ferme')
                        <form method="POST" action="{{ route('demandeEvenement.changeStatus', $dm) }}">@csrf<input type="hidden" name="statut" value="ferme"><button class="btn-ghost btn-sm">Clôturer</button></form>
                    @endif
                    <button class="btn-icon" @click="$dispatch('open-modal', 'edit-{{ $dm->id }}')"><x-heroicon-o-pencil-square class="h-4 w-4"/></button>
                    <form method="POST" action="{{ route('demandeEvenement.destroy', $dm) }}" data-confirm="Supprimer cette demande ?">@csrf @method('DELETE')<button class="btn-icon hover:text-kimia-text"><x-heroicon-o-trash class="h-4 w-4"/></button></form>
                </div>
                <x-bo.modal name="edit-{{ $dm->id }}" title="Modifier la demande">
                    @include('dmdEvent._form', ['dm' => $dm, 'action' => route('demandeEvenement.update', $dm), 'method' => 'PUT'])
                </x-bo.modal>
                @endcan
            </div>
        @empty
            <x-bo.empty title="Aucune demande" icon="inbox-arrow-down"/>
        @endforelse
    </div>
    {{ $demandeEvenements->links() }}
</div>
@can('gerer')
<x-bo.modal name="create" title="Nouvelle demande">
    @include('dmdEvent._form', ['dm' => null, 'action' => route('demandeEvenement.store'), 'method' => 'POST'])
</x-bo.modal>
@endcan
@endsection
