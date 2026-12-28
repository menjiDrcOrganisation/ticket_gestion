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
    <div class="overflow-x-auto">
        <table class="table min-w-[1050px]">
            <thead>
                <tr><th>N°</th><th>Demande</th><th>Type</th><th>Contact</th><th>Aperçu</th><th>Statut</th><th class="text-right">Actions</th></tr>
            </thead>
            <tbody>
            @forelse($demandeEvenements as $dm)
                <tr x-data>
                    <td class="text-ink-muted">{{ $demandeEvenements->firstItem() + $loop->index }}</td>
                    <td>
                        <div class="flex min-w-[210px] items-center gap-3">
                            @if($dm->affiche)
                                <img src="{{ Storage::disk('public')->url($dm->affiche) }}" data-event-image class="h-12 w-12 shrink-0 rounded-lg object-cover" alt="Affiche de {{ $dm->nom_evenement }}">
                            @else
                                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-surface-raised text-ink-muted"><x-heroicon-o-calendar-days class="h-5 w-5"/></span>
                            @endif
                            <div class="min-w-0">
                                <div class="font-semibold">{{ $dm->nom_evenement }}</div>
                                <div class="text-xs text-ink-muted">{{ $dm->created_at->format('d/m/Y à H:i') }}</div>
                            </div>
                        </div>
                    </td>
                    <td>{{ $dm->type_evenement }}</td>
                    <td class="max-w-[200px] break-words">{{ $dm->contact_organisateur }}</td>
                    <td class="max-w-[260px]">
                        <p class="line-clamp-2 text-sm text-ink-muted">{{ $dm->description }}</p>
                        <button type="button" class="mt-1 text-xs font-semibold text-kimia-text hover:underline" @click="$dispatch('open-modal', 'details-{{ $dm->id }}')">
                            Voir la demande
                        </button>
                    </td>
                    <td><span class="badge-{{ $tones[$dm->statut] ?? 'neutral' }}">{{ $statuts[$dm->statut] ?? $dm->statut }}</span></td>
                    <td class="text-right">
                        <div class="flex min-w-[250px] flex-wrap justify-end gap-2">
                            @can('gerer')
                                @if($dm->statut === 'en_attente')
                                    <a href="{{ route('evenements.create', ['nom' => $dm->nom_evenement, 'type_evenement' => $dm->type_evenement]) }}" class="btn-primary btn-sm">Créer l'événement</a>
                                    <form method="POST" action="{{ route('demandeEvenement.changeStatus', $dm) }}">@csrf<input type="hidden" name="statut" value="valide"><button class="btn-outline btn-sm">Valider</button></form>
                                @endif
                                @if($dm->statut !== 'ferme')
                                    <form method="POST" action="{{ route('demandeEvenement.changeStatus', $dm) }}">@csrf<input type="hidden" name="statut" value="ferme"><button class="btn-ghost btn-sm">Clôturer</button></form>
                                @endif
                                <button type="button" class="btn-outline btn-sm" @click="$dispatch('open-modal', 'edit-{{ $dm->id }}')"><x-heroicon-o-pencil-square class="h-4 w-4"/> Modifier</button>
                                <form method="POST" action="{{ route('demandeEvenement.destroy', $dm) }}" data-confirm="Supprimer cette demande ?">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-kimia-text"><x-heroicon-o-trash class="h-4 w-4"/> Supprimer</button></form>
                            @else
                                <button type="button" class="btn-outline btn-sm" @click="$dispatch('open-modal', 'details-{{ $dm->id }}')">Consulter</button>
                            @endcan
                        </div>
                        <x-bo.modal name="details-{{ $dm->id }}" title="Détail de la demande" max-width="max-w-3xl">
                            <div class="grid gap-5 md:grid-cols-[minmax(0,1fr)_220px]">
                                <div class="space-y-4">
                                    <div>
                                        <h4 class="font-display text-xl font-semibold">{{ $dm->nom_evenement }}</h4>
                                        <p class="mt-1 text-sm text-ink-muted">Reçue le {{ $dm->created_at->format('d/m/Y à H:i') }}</p>
                                    </div>
                                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                                        <div><dt class="label">Type d'événement</dt><dd>{{ $dm->type_evenement }}</dd></div>
                                        <div><dt class="label">Contact organisateur</dt><dd class="break-words">{{ $dm->contact_organisateur }}</dd></div>
                                        <div><dt class="label">Statut</dt><dd><span class="badge-{{ $tones[$dm->statut] ?? 'neutral' }}">{{ $statuts[$dm->statut] ?? $dm->statut }}</span></dd></div>
                                    </dl>
                                    <div>
                                        <div class="label">Description</div>
                                        <p class="whitespace-pre-line break-words text-sm">{{ $dm->description }}</p>
                                    </div>
                                </div>
                                @if($dm->affiche)
                                    <img src="{{ Storage::disk('public')->url($dm->affiche) }}" data-event-image class="w-full rounded-xl object-cover" alt="Affiche de {{ $dm->nom_evenement }}">
                                @else
                                    <div class="flex min-h-40 items-center justify-center rounded-xl bg-surface-raised text-ink-muted"><x-heroicon-o-photo class="h-8 w-8"/></div>
                                @endif
                            </div>
                        </x-bo.modal>
                        @can('gerer')
                            <x-bo.modal name="edit-{{ $dm->id }}" title="Modifier la demande">
                                @include('dmdEvent._form', ['dm' => $dm, 'action' => route('demandeEvenement.update', $dm), 'method' => 'PUT'])
                            </x-bo.modal>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-bo.empty title="Aucune demande" icon="inbox-arrow-down"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $demandeEvenements->links() }}
</div>
@can('gerer')
<x-bo.modal name="create" title="Nouvelle demande">
    @include('dmdEvent._form', ['dm' => null, 'action' => route('demandeEvenement.store'), 'method' => 'POST'])
</x-bo.modal>
@endcan
@endsection
