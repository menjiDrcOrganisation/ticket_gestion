@extends('layouts.backoffice')
@section('title', 'Tableau de bord')
@section('breadcrumb', 'Pilotage · Tableau de bord')
@php
    use App\Enums\Devise;
    $k = $d['kpis'];
@endphp
@section('content')
<x-bo.page-header title="Tableau de bord" subtitle="Ventes datées à la confirmation du paiement · montants CDF et USD jamais additionnés">
    <x-slot:actions>
        <div class="inline-flex rounded-xl border border-line bg-white p-1">
            @foreach([7 => '7 jours', 30 => '30 jours', 90 => '90 jours'] as $days => $label)
                <a href="{{ route('dashboard.admin.viewDash', ['days' => $days, 'evenement_id' => $d['eventId']]) }}"
                   @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-kimia-noir text-white' => $d['periodDays'] === $days, 'text-ink-muted hover:text-ink' => $d['periodDays'] !== $days])>{{ $label }}</a>
            @endforeach
        </div>
        @can('gerer')
            <a href="{{ route('evenements.create') }}" class="btn-primary"><x-heroicon-o-plus class="h-4 w-4"/> Créer un événement</a>
        @endcan
    </x-slot:actions>
</x-bo.page-header>

<form method="GET" action="{{ route('dashboard.admin.viewDash') }}" class="card mb-5 flex flex-wrap items-end gap-3 p-4">
    <input type="hidden" name="days" value="{{ $d['periodDays'] }}">
    <div class="min-w-[220px] flex-1">
        <label for="evenement_id" class="label">Filtrer par événement</label>
        <select id="evenement_id" name="evenement_id" class="input">
            <option value="">Tous les événements</option>
            @foreach($evenements as $evenement)
                <option value="{{ $evenement->id }}" @selected($d['eventId'] === $evenement->id)>
                    {{ $evenement->nom }}{{ $evenement->trashed() ? ' (archivé)' : '' }}
                </option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn-primary">Appliquer</button>
    @if($d['eventId'] !== null)
        <a href="{{ route('dashboard.admin.viewDash', ['days' => $d['periodDays']]) }}" class="btn-outline">Effacer le filtre</a>
    @endif
    <p class="w-full text-xs text-ink-muted">Les demandes, retraits et le journal d’activité restent affichés globalement.</p>
</form>

{{-- Alertes opérationnelles --}}
@php
    $alerts = collect([
        $k['billetsSansPdf'] ? ['warning', "{$k['billetsSansPdf']} commande(s) payée(s) sans billet PDF", route('transactions.index', ['statut' => 'paye_sans_billet', 'evenement_id' => $d['eventId']])] : null,
        $k['emailsEnEchec'] ? ['warning', "{$k['emailsEnEchec']} billet(s) non reçu(s) par email", route('transactions.index', ['statut' => 'paye', 'evenement_id' => $d['eventId']])] : null,
        $d['alerts']['retraitsRetard'] ? ['error', "{$d['alerts']['retraitsRetard']} demande(s) de retrait en attente depuis plus de 72 h", route('dmd_retrait.index', ['statut' => 'en_attente'])] : null,
        $d['alerts']['failedRate24h'] >= 30 ? ['error', "Taux d'échec de paiement à {$d['alerts']['failedRate24h']} % sur 24 h : vérifier la passerelle", route('transactions.index', ['statut' => 'echoue', 'evenement_id' => $d['eventId']])] : null,
    ])->filter();
@endphp
@if($alerts->isNotEmpty())
    <div class="mb-6 grid gap-3 md:grid-cols-2">
        @foreach($alerts as [$tone, $text, $url])
            <a href="{{ $url }}" @class(['flex items-center gap-3 rounded-2xl border px-4 py-3 text-sm font-medium transition hover:shadow-card',
                'border-warning/25 bg-warning-soft text-warning' => $tone === 'warning', 'border-kimia-action/25 bg-kimia-soft text-kimia-pressed' => $tone === 'error'])>
                <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0"/> <span class="flex-1">{{ $text }}</span> <x-heroicon-o-arrow-left class="h-4 w-4 rotate-180"/>
            </a>
        @endforeach
    </div>
@endif

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-bo.stat accent label="Chiffre d'affaires CDF" :value="Devise::CDF->format($k['caCDF'])" icon="banknotes" :trend="$k['caCDFVariation']" :trend-unavailable="$k['caCDFVariation'] === null ? 'Variation non calculable : base précédente nulle' : null" hint="vs période précédente"/>
    <x-bo.stat label="Chiffre d'affaires USD" :value="Devise::USD->format($k['caUSD'])" icon="currency-dollar" :trend="$k['caUSDVariation']" :trend-unavailable="$k['caUSDVariation'] === null ? 'Variation non calculable : base précédente nulle' : null" hint="vs période précédente"/>
    <x-bo.stat label="Billets vendus" :value="number_format($k['billetsVendus'], 0, ',', ' ')" icon="ticket" :trend="$k['billetsVariation']" :trend-unavailable="$k['billetsVariation'] === null ? 'Variation non calculable : base précédente nulle' : null" :hint="$k['commandesPayees'] . ' commandes payées'"/>
    <x-bo.stat label="Événements ouverts" :value="$k['evenementsOuverts']" icon="calendar-days" :hint="$k['evenementsSuspendus'] . ' suspendu(s)'"/>
</div>

<div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="card p-5">
        <p class="text-sm font-medium text-ink-muted">Aujourd'hui</p>
        <p class="kpi-value mt-2">{{ $k['billetsAujourdhui'] }} <span class="text-base font-semibold text-ink-muted">billets</span></p>
        <p class="mt-2 text-xs text-ink-muted">{{ Devise::CDF->format($k['caAujourdhuiCDF']) }} · {{ Devise::USD->format($k['caAujourdhuiUSD']) }}</p>
    </div>
    <div class="card p-5">
        <p class="text-sm font-medium text-ink-muted">Conversion des commandes</p>
        <p class="kpi-value mt-2">{{ $k['tauxConversion'] }} %</p>
        <p class="mt-2 text-xs text-ink-muted">{{ $k['transactionsEnAttente'] }} paiement(s) en attente maintenant</p>
    </div>
    <div class="card p-5">
        <p class="text-sm font-medium text-ink-muted">Entrées scannées</p>
        <p class="kpi-value mt-2">{{ number_format($k['entreesScannees'], 0, ',', ' ') }}</p>
        <p class="mt-2 text-xs text-ink-muted">{{ $k['scansRefuses'] }} tentative(s) refusée(s)</p>
    </div>
    <div class="card p-5">
        <p class="text-sm font-medium text-ink-muted">Remboursements</p>
        <p class="kpi-value mt-2 text-xl">{{ Devise::CDF->format($k['rembourseCDF']) }}</p>
        <p class="mt-2 text-xs text-ink-muted">{{ Devise::USD->format($k['rembourseUSD']) }} · enregistrés sur la période</p>
    </div>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="card xl:col-span-2">
        <div class="card-header">
            <div>
                <h2 class="card-title">Ventes par jour</h2>
                <p class="text-xs text-ink-muted">Billets payés sur {{ $d['periodDays'] }} jours</p>
            </div>
            <div x-data class="inline-flex rounded-lg border border-line p-0.5 text-xs">
                <button class="rounded-md px-2.5 py-1 font-medium" :class="$store.salesMetric === 'billets' ? 'bg-kimia-noir text-white' : 'text-ink-muted'" @click="$store.salesMetric = 'billets'">Billets</button>
                <button class="rounded-md px-2.5 py-1 font-medium" :class="$store.salesMetric === 'cdf' ? 'bg-kimia-noir text-white' : 'text-ink-muted'" @click="$store.salesMetric = 'cdf'">CDF</button>
                <button class="rounded-md px-2.5 py-1 font-medium" :class="$store.salesMetric === 'usd' ? 'bg-kimia-noir text-white' : 'text-ink-muted'" @click="$store.salesMetric = 'usd'">USD</button>
            </div>
        </div>
        <div class="card-body"><div class="h-72"><canvas id="salesChart"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Ventes par catégorie</h2></div>
        <div class="card-body">
            @if(count($d['charts']['typeValues']))
                <div class="mx-auto h-56 max-w-[240px]"><canvas id="typeChart"></canvas></div>
            @else
                <x-bo.empty title="Aucune vente sur la période" icon="chart-bar"/>
            @endif
        </div>
    </div>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="card xl:col-span-2">
        <div class="card-header">
            <h2 class="card-title">Top événements</h2>
            <a href="{{ route('evenements.index') }}" class="text-sm font-medium text-kimia-text hover:underline">Tous les événements</a>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>Événement</th><th>Statut</th><th class="text-right">Billets</th><th class="text-right">Encaissé</th></tr></thead>
                <tbody>
                @forelse($d['lists']['topEvenements'] as $row)
                    <tr>
                        <td class="text-ink-muted">{{ $loop->iteration }}</td>
                        <td><a href="{{ route('evenements.show', $row->evenement_id) }}" class="font-medium hover:text-kimia-text">{{ $row->evenement?->nom ?? '—' }}</a>
                            <div class="text-xs text-ink-muted">{{ $row->evenement?->date_debut?->translatedFormat('d M Y') }}</div></td>
                        <td>@if($row->evenement)<x-bo.status :value="$row->evenement->statut"/>@endif</td>
                        <td class="text-right font-semibold">{{ $row->billets_vendus }}</td>
                        <td class="whitespace-nowrap text-right">{{ (Devise::tryFrom($row->devise) ?? Devise::CDF)->format($row->montant_total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-bo.empty title="Aucune vente sur la période" icon="ticket"/></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Remplissage</h2><span class="text-xs text-ink-muted">{{ $d['eventId'] !== null ? 'ventes / capacité' : 'ventes ouvertes / suspendues' }}</span></div>
        <div class="card-body space-y-4">
            @forelse($d['lists']['remplissage'] as $r)
                <div>
                    <div class="mb-1.5 flex items-center justify-between gap-3 text-sm">
                        <a href="{{ route('evenements.show', $r['evenement']) }}" class="truncate font-medium hover:text-kimia-text">{{ $r['evenement']->nom }}</a>
                        <span class="shrink-0 text-xs text-ink-muted">{{ $r['vendus'] }}/{{ $r['initial'] }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-surface-raised">
                        <div class="h-full rounded-full {{ $r['taux'] >= 90 ? 'bg-kimia-red' : 'bg-kimia-noir' }}" style="width: {{ min(100, $r['taux']) }}%"></div>
                    </div>
                </div>
            @empty
                <x-bo.empty title="Aucun événement en vente" icon="calendar-days"/>
            @endforelse
            @if($d['alerts']['stockFaible']->isNotEmpty())
                <div class="rounded-xl bg-warning-soft p-3 text-xs text-warning">
                    <div class="mb-1 font-semibold">Places presque épuisées</div>
                    @foreach($d['alerts']['stockFaible'] as $s)<div>{{ $s->nom }} · N° {{ $s->type_billet_id }} · {{ $s->nom_type }} : plus que {{ $s->nombre_billet }}</div>@endforeach
                </div>
            @endif
        </div>
    </div>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2 2xl:grid-cols-4">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Statut des commandes</h2></div>
        <div class="card-body space-y-2.5">
            @forelse($d['funnel'] as $value => $f)
                <a href="{{ route('transactions.index', ['statut' => $value, 'evenement_id' => $d['eventId']]) }}" class="flex items-center justify-between text-sm hover:opacity-80">
                    <span class="badge-{{ $f['tone'] }}">{{ $f['label'] }}</span><span class="font-semibold">{{ $f['n'] }}</span>
                </a>
            @empty
                <p class="text-sm text-ink-muted">Aucune commande sur la période.</p>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Retraits à traiter</h2><a href="{{ route('dmd_retrait.index') }}" class="text-xs font-medium text-kimia-text">Voir</a></div>
        <div class="divide-y divide-line">
            @forelse($d['queues']['retraitsEnAttente'] as $r)
                <div class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                    <div class="min-w-0"><div class="truncate font-medium">{{ $r->organisateur?->user?->name }}</div><div class="text-xs text-ink-muted">{{ $r->created_at->diffForHumans() }}</div></div>
                    <span class="shrink-0 font-semibold">{{ $r->montantFormate() }}</span>
                </div>
            @empty
                <p class="px-5 py-4 text-sm text-ink-muted">Aucune demande en attente.</p>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Demandes d'événement</h2><a href="{{ route('demandeEvenement.index') }}" class="text-xs font-medium text-kimia-text">Voir</a></div>
        <div class="divide-y divide-line">
            @forelse($d['queues']['demandesEnAttente'] as $dm)
                <div class="px-5 py-3 text-sm"><div class="truncate font-medium">{{ $dm->nom_evenement }}</div><div class="truncate text-xs text-ink-muted">{{ $dm->type_evenement }} · {{ $dm->contact_organisateur }}</div></div>
            @empty
                <p class="px-5 py-4 text-sm text-ink-muted">Aucune demande en attente.</p>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Paiements échoués</h2><a href="{{ route('transactions.index', ['statut' => 'echoue']) }}" class="text-xs font-medium text-kimia-text">Voir</a></div>
        <div class="divide-y divide-line">
            @forelse($d['lists']['transactionsEchouees'] as $t)
                <a href="{{ route('transactions.show', $t) }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-surface-raised/60">
                    <div class="min-w-0"><div class="truncate font-medium">{{ $t->nom_complet_client }}</div><div class="truncate text-xs text-ink-muted">{{ $t->evenement?->nom }} · {{ \App\Services\TicketPdfService::libellePaiement($t->methode_paiement) }}</div></div>
                    <span class="shrink-0 text-xs text-ink-muted">{{ $t->updated_at->diffForHumans(short: true) }}</span>
                </a>
            @empty
                <p class="px-5 py-4 text-sm text-ink-muted">Aucun échec récent.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init', () => Alpine.store('salesMetric', 'billets'));
document.addEventListener('DOMContentLoaded', () => {
    const c = window.KIMIA_COLORS;
    const data = @json($d['charts']);
    const series = { billets: data.billets, cdf: data.cdf, usd: data.usd };
    const fmt = { billets: v => v + ' billets', cdf: v => new Intl.NumberFormat('fr-FR').format(v) + ' FC', usd: v => new Intl.NumberFormat('fr-FR').format(v) + ' $' };

    const ctx = document.getElementById('salesChart');
    const grad = ctx.getContext('2d').createLinearGradient(0, 0, 0, 280);
    grad.addColorStop(0, 'rgba(209,0,0,0.22)'); grad.addColorStop(1, 'rgba(209,0,0,0)');
    const chart = new Chart(ctx, {
        type: 'line',
        data: { labels: data.labels, datasets: [{ data: series.billets, borderColor: c.action, backgroundColor: grad, fill: true, tension: .3, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, borderWidth: 2.5 }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (i) => fmt[Alpine.store('salesMetric')](i.parsed.y) } } },
                   scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 10 } }, y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
    Alpine.effect(() => { const m = Alpine.store('salesMetric'); chart.data.datasets[0].data = series[m]; chart.update(); });

    const t = document.getElementById('typeChart');
    if (t) new Chart(t, { type: 'doughnut', data: { labels: data.typeLabels, datasets: [{ data: data.typeValues, backgroundColor: c.series, borderWidth: 0 }] },
        options: { cutout: '68%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true } } } } });
});
</script>
@endpush
