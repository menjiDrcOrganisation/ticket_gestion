@extends('layouts.backoffice')
@section('title', 'Tableau de bord')
@section('breadcrumb', 'Mon activité · Tableau de bord')
@php use App\Enums\Devise; @endphp
@section('content')
<x-bo.page-header :title="'Bonjour ' . \Illuminate\Support\Str::before(auth()->user()->name, ' ')" :subtitle="$evenement ? $evenement->nom : 'Vue d\'ensemble de vos événements'">
    <x-slot:actions>
        <form method="GET">
            <select name="event_id" onchange="this.form.submit()" class="input w-64">
                <option value="">Tous mes événements</option>
                @foreach($evenements as $e)<option value="{{ $e->id }}" @selected($selectedEventId === $e->id)>{{ $e->nom }}</option>@endforeach
            </select>
        </form>
        @if($evenement)
            <a href="{{ route('evenements.rapport-pdf', $evenement) }}" target="_blank" class="btn-outline"><x-heroicon-o-document-arrow-down class="h-4 w-4"/> Rapport PDF</a>
        @endif
        <a href="{{ route('scanneur.showScanner', $selectedEventId ? ['event_id' => $selectedEventId] : []) }}" class="btn-primary"><x-heroicon-o-qr-code class="h-4 w-4"/> Scanner</a>
    </x-slot:actions>
</x-bo.page-header>

@if($evenements->isEmpty())
    <div class="card"><x-bo.empty title="Aucun événement pour l'instant" icon="calendar-days">L'équipe Kimia Ticket configure vos événements. Contactez-nous pour en lancer un.</x-bo.empty></div>
@else
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-bo.stat accent label="Billets vendus" :value="$stats['billetsVendus'] . ' / ' . $stats['placesInitiales']" icon="ticket" :hint="$stats['tauxRemplissage'] . ' % de remplissage'"/>
    <x-bo.stat label="Ventes CDF" :value="Devise::CDF->format($stats['caCDF'])" icon="banknotes"/>
    <x-bo.stat label="Ventes USD" :value="Devise::USD->format($stats['caUSD'])" icon="currency-dollar"/>
    <x-bo.stat label="Entrées scannées" :value="$stats['entreesScannees']" icon="qr-code" :hint="$stats['tauxPresence'] . ' % des billets vendus'"/>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="card xl:col-span-2">
        <div class="card-header"><h2 class="card-title">Ventes des 14 derniers jours</h2></div>
        <div class="card-body"><div class="h-64"><canvas id="orgChart"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Mon solde</h2><a href="{{ route('retrait.index') }}" class="text-sm font-medium text-kimia-text hover:underline">Demander un retrait</a></div>
        <div class="card-body space-y-4">
            @foreach(['CDF', 'USD'] as $dv)
                <div class="rounded-xl bg-surface-raised p-4">
                    <div class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Disponible {{ $dv }}</div>
                    <div class="mt-1 font-display text-2xl font-bold">{{ Devise::from($dv)->format($soldes[$dv]['disponible']) }}</div>
                    <div class="mt-1 text-xs text-ink-muted">sur {{ Devise::from($dv)->format($soldes[$dv]['encaisse']) }} encaissés · {{ Devise::from($dv)->format($soldes[$dv]['retraits_en_attente']) }} en attente</div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Par catégorie</h2></div>
        <div class="card-body space-y-4">
            @foreach($stats['tarifs'] as $t)
                @php($init = $t->quantite_initiale ?? $t->nombre_billet)
                <div>
                    <div class="mb-1.5 flex justify-between text-sm"><span class="font-medium">N° {{ $t->type_billet_id }} · {{ $t->typeBillet?->nom_type }} <span class="text-xs text-ink-muted">· {{ $t->prixFormate() }}</span></span><span class="text-ink-muted">{{ $t->vendus() }}/{{ $init }}</span></div>
                    <div class="h-2 rounded-full bg-surface-raised"><div class="h-full rounded-full bg-kimia-action" style="width: {{ $init ? min(100, round($t->vendus() / $init * 100)) : 0 }}%"></div></div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Derniers achats</h2><a href="{{ route('billet.all') }}" class="text-xs font-medium text-kimia-text">Tout voir</a></div>
        <div class="divide-y divide-line">
            @forelse($stats['derniersAchats'] as $a)
                <div class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                    <div class="min-w-0"><div class="truncate font-medium">{{ $a->nom_complet_client }}</div><div class="text-xs text-ink-muted">{{ $a->nombre_billet }} × N° {{ $a->type_billet_id }} · {{ $a->typeBillet?->nom_type }} · {{ $a->paid_at?->diffForHumans() }}</div></div>
                    <span class="shrink-0 font-semibold">{{ $a->montantFormate() }}</span>
                </div>
            @empty
                <p class="px-5 py-4 text-sm text-ink-muted">Pas encore de vente.</p>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Derniers passages</h2><a href="{{ route('scanneur.historique') }}" class="text-xs font-medium text-kimia-text">Historique</a></div>
        <div class="divide-y divide-line">
            @forelse($stats['derniersScans'] as $s)
                <div class="flex items-center gap-3 px-5 py-2.5 text-sm">
                    @if($s->resultat === 'accepte')<x-heroicon-o-check-circle class="h-5 w-5 text-success"/>@else<x-heroicon-o-x-circle class="h-5 w-5 text-kimia-text"/>@endif
                    <span class="min-w-0 flex-1 truncate">{{ $s->billet?->nom_auteur ?? $s->code_scanne }}</span>
                    <span class="text-xs text-ink-muted">{{ $s->created_at->format('d/m H:i') }}</span>
                </div>
            @empty
                <p class="px-5 py-4 text-sm text-ink-muted">Aucun scan pour l'instant.</p>
            @endforelse
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('orgChart'); if (!el) return;
    const d = @json($stats['chart']);
    new Chart(el, { type: 'bar', data: { labels: d.labels, datasets: [{ data: d.billets, backgroundColor: KIMIA_COLORS.action, borderRadius: 6, maxBarThickness: 28 }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 } } } } });
});
</script>
@endpush
