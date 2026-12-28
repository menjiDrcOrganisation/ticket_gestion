@extends('layouts.backoffice')
@section('title', 'Mes événements')
@section('breadcrumb', 'Mon activité · Mes événements')
@php use App\Enums\EvenementStatut; @endphp
@section('content')
<x-bo.page-header title="Mes événements" subtitle="Vous pouvez suspendre la vente puis la rouvrir : rien n'est perdu (billets, scans, statistiques)."/>
<div class="mb-5 flex flex-wrap gap-2">
    <a href="{{ route('event_scanner.index') }}" @class(['btn-sm rounded-full', 'btn-dark' => $status === '', 'btn-outline' => $status !== ''])>Tous · {{ $compteurs->sum() }}</a>
    @foreach(EvenementStatut::cases() as $s)
        @if($compteurs[$s->value] ?? 0)
            <a href="{{ route('event_scanner.index', ['statut' => $s->value]) }}" @class(['btn-sm rounded-full', 'btn-dark' => $status === $s->value, 'btn-outline' => $status !== $s->value])>{{ $s->label() }} · {{ $compteurs[$s->value] }}</a>
        @endif
    @endforeach
</div>
<div class="space-y-4">
    @forelse($evenements as $e)
        <div class="card">
            <div class="flex flex-col gap-5 p-5 lg:flex-row lg:items-center">
                <img src="{{ $e->afficheUrl() }}" data-event-image class="h-24 w-24 shrink-0 rounded-2xl object-cover" alt="{{ $e->nom }}">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-lg font-semibold">{{ $e->nom }}</h2><x-bo.status :value="$e->statut"/></div>
                    <p class="text-sm text-ink-muted">{{ ucfirst($e->date_debut?->translatedFormat('l j F Y')) }} · {{ substr((string) $e->heure_debut, 0, 5) }} · {{ $e->salle }}, {{ $e->adresse }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach($e->tarifs as $t)
                            <span class="rounded-lg bg-surface-raised px-2.5 py-1 text-xs"><span class="mr-1 font-mono text-ink-muted">N° {{ $t->type_billet_id }}</span><span class="font-semibold">{{ $t->typeBillet?->nom_type }}</span> @unless($t->typeBillet?->actif)<span class="badge-muted">Révoquée</span>@endunless · {{ $t->prixFormate() }} · <span class="{{ $t->nombre_billet ? '' : 'text-kimia-text' }}">{{ $t->nombre_billet ? $t->nombre_billet . ' restantes' : 'épuisé' }}</span></span>
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-ink-muted">Contrôleur : <span class="font-mono">{{ $e->scanneur?->user?->email ?? 'aucun' }}</span></p>
                </div>
                <div class="flex shrink-0 flex-col gap-2 lg:items-end">
                    <x-bo.event-status-actions :evenement="$e"/>
                    <div class="flex gap-2">
                        @if($e->statut->isPublic())<a href="{{ config('kimia.achat_url') . '/' . $e->url_evenement }}" target="_blank" rel="noopener" class="btn-outline btn-sm"><x-heroicon-o-arrow-top-right-on-square class="h-4 w-4"/> Page de vente</a>@endif
                        <a href="{{ route('dashboard_orginasateur.show', ['event_id' => $e->id]) }}" class="btn-outline btn-sm"><x-heroicon-o-chart-bar class="h-4 w-4"/> Statistiques</a>
                        <a href="{{ route('evenements.rapport-pdf', $e) }}" target="_blank" class="btn-outline btn-sm"><x-heroicon-o-document-arrow-down class="h-4 w-4"/> Rapport PDF</a>
                        @if($e->statut->canScan())<a href="{{ route('scanneur.showScanner', ['event_id' => $e->id]) }}" class="btn-dark btn-sm"><x-heroicon-o-qr-code class="h-4 w-4"/> Scanner</a>@endif
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="card"><x-bo.empty title="Aucun événement" icon="calendar-days"/></div>
    @endforelse
</div>
<div class="mt-4">{{ $evenements->links() }}</div>
@endsection
