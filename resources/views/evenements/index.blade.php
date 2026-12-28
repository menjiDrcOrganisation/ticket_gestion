@extends('layouts.backoffice')
@section('title', 'Événements')
@section('breadcrumb', 'Billetterie · Événements')
@php use App\Enums\EvenementStatut; @endphp
@section('content')
<x-bo.page-header title="Événements" subtitle="Cycle de vie : brouillon → ouvert ⇄ suspendu → fermé → archivé">
    <x-slot:actions>
        @can('gerer')
            <a href="{{ route('evenements.create') }}" class="btn-primary"><x-heroicon-o-plus class="h-4 w-4"/> Créer un événement</a>
        @endcan
    </x-slot:actions>
</x-bo.page-header>

<div class="mb-5 flex gap-2 overflow-x-auto pb-1">
    <a href="{{ route('evenements.index') }}" @class(['btn-sm rounded-full', 'btn-dark' => $status === '' && ! $archives, 'btn-outline' => $status !== '' || $archives])>Tous <span class="opacity-60">{{ $compteurs->sum() }}</span></a>
    @foreach(EvenementStatut::cases() as $s)
        <a href="{{ route('evenements.index', ['statut' => $s->value]) }}" @class(['btn-sm rounded-full', 'btn-dark' => $status === $s->value, 'btn-outline' => $status !== $s->value])>
            {{ $s->label() }} <span class="opacity-60">{{ $compteurs[$s->value] ?? 0 }}</span>
        </a>
    @endforeach
    @if($nonAttribues)
        <a href="{{ route('evenements.index', ['non_attribues' => 1]) }}" @class(['btn-sm rounded-full', 'btn-dark' => request()->boolean('non_attribues'), 'btn-danger' => ! request()->boolean('non_attribues')])><x-heroicon-o-user-group class="h-3.5 w-3.5"/> Non attribués <span class="opacity-60">{{ $nonAttribues }}</span></a>
    @endif
    <a href="{{ route('evenements.index', ['archives' => 1]) }}" @class(['btn-sm rounded-full', 'btn-dark' => $archives, 'btn-ghost' => ! $archives])><x-heroicon-o-trash class="h-3.5 w-3.5"/> Supprimés</a>
</div>

<div class="card">
    <x-bo.filters>
        @if($status)<input type="hidden" name="statut" value="{{ $status }}">@endif
        @if($archives)<input type="hidden" name="archives" value="1">@endif
        @if(request()->boolean('non_attribues'))<input type="hidden" name="non_attribues" value="1">@endif
        <div class="min-w-[220px] flex-1">
            <label class="label">Recherche</label>
            <input name="q" value="{{ $search }}" class="input" placeholder="Nom, lieu, organisateur…">
        </div>
        <x-bo.select name="type_evenement_id" label="Type" :options="$typeEvenements->pluck('nom_type', 'id')" :value="$typeEvenementId" placeholder="Tous" class="w-48"/>
        <div><label class="label">Date de début</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Date de fin</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
        <button type="submit" formaction="{{ route('evenements.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4"><x-heroicon-o-printer class="h-4 w-4"/> Rapport</button>
    </x-bo.filters>

    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Événement</th><th>Date</th><th>Organisateur</th><th>Remplissage</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            @forelse($evenements as $e)
                @php
                    $initial = (int) $e->places_initiales;
                    $vendus = max(0, $initial - (int) $e->places_restantes);
                    $taux = $initial ? round($vendus / $initial * 100) : 0;
                @endphp
                <tr>
                    <td class="text-ink-muted">{{ $evenements->firstItem() + $loop->index }}</td>
                    <td>
                        <div class="flex items-center gap-3">
                            @if($e->affiche())
                                <img src="{{ $e->afficheUrl() }}" data-event-image alt="{{ $e->nom }}" class="h-12 w-12 shrink-0 rounded-xl object-cover">
                            @else
                                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-kimia-soft"><img src="{{ asset('brand/kimia-symbole-rouge.png') }}" class="h-6" alt=""></span>
                            @endif
                            <div class="min-w-0">
                                <a href="{{ route('evenements.show', $e) }}" class="block truncate font-semibold hover:text-kimia-text">{{ $e->nom }}</a>
                                <div class="truncate text-xs text-ink-muted">{{ $e->typeEvenement?->nom_type ?? 'Sans type' }} · {{ $e->salle }}</div>
                            </div>
                        </div>
                    </td>
                    <td class="whitespace-nowrap">{{ $e->date_debut?->translatedFormat('d M Y') }}<div class="text-xs text-ink-muted">{{ substr((string) $e->heure_debut, 0, 5) }}</div></td>
                    <td>@unless($e->estAttribue())<span class="badge-danger">Non attribué</span>@endunless<div class="max-w-[180px] truncate">{{ $e->organisateur?->user?->name }}</div><div class="max-w-[180px] truncate text-xs text-ink-muted">{{ $e->organisateur?->user?->email }}</div></td>
                    <td class="min-w-[140px]">
                        <div class="mb-1 text-xs"><span class="font-semibold">{{ $vendus }}</span><span class="text-ink-muted"> / {{ $initial }}</span></div>
                        <div class="h-1.5 rounded-full bg-surface-raised"><div class="h-full rounded-full bg-kimia-noir" style="width: {{ min(100, $taux) }}%"></div></div>
                    </td>
                    <td><x-bo.status :value="$e->statut"/>
                        @if($e->last_mail_error)<div class="mt-1 text-[11px] text-kimia-text" title="{{ $e->last_mail_error }}">Email d'accès non parti</div>@endif
                    </td>
                    <td class="text-right"><a href="{{ route('evenements.show', $e) }}" class="btn-outline btn-sm">@can('gerer') Gérer @else Consulter @endcan</a></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-bo.empty title="Aucun événement" icon="calendar-days">Créez votre premier événement pour ouvrir la billetterie.</x-bo.empty></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $evenements->links() }}
</div>
@endsection
