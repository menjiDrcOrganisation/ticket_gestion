@extends('layouts.backoffice')
@section('title', 'Retraits')
@section('breadcrumb', 'Mon activité · Retraits')
@php use App\Enums\Devise; use App\Enums\RetraitStatut; @endphp
@section('content')
<x-bo.page-header title="Retraits" subtitle="Demandez le versement de vos recettes. Chaque devise a son propre solde.">
    <x-slot:actions><button class="btn-primary" @click="$dispatch('open-modal', 'retrait')"><x-heroicon-o-arrow-down-tray class="h-4 w-4"/> Demander un retrait</button></x-slot:actions>
</x-bo.page-header>
<div class="mb-6 grid gap-4 md:grid-cols-2">
    @foreach(['CDF', 'USD'] as $dv)
        @php($s = $soldes[$dv])
        <div @class(['card p-6', 'bg-kimia-noir text-white border-kimia-noir' => $dv === 'CDF'])>
            <div class="text-sm {{ $dv === 'CDF' ? 'text-white/60' : 'text-ink-muted' }}">Solde disponible {{ $dv }}</div>
            <div class="mt-2 font-display text-3xl font-bold">{{ Devise::from($dv)->format($s['disponible']) }}</div>
            <dl class="mt-4 grid grid-cols-2 gap-2 text-xs {{ $dv === 'CDF' ? 'text-white/60' : 'text-ink-muted' }}">
                <div>Encaissé<dd class="font-semibold {{ $dv === 'CDF' ? 'text-white' : 'text-ink' }}">{{ Devise::from($dv)->format($s['encaisse']) }}</dd></div>
                <div>Commission ({{ rtrim(rtrim(number_format($commission * 100, 2, ',', ''), '0'), ',') }} %)<dd class="font-semibold {{ $dv === 'CDF' ? 'text-white' : 'text-ink' }}">{{ Devise::from($dv)->format($s['commission']) }}</dd></div>
                <div>Déjà versé<dd class="font-semibold {{ $dv === 'CDF' ? 'text-white' : 'text-ink' }}">{{ Devise::from($dv)->format($s['retraits_approuves']) }}</dd></div>
                <div>En attente<dd class="font-semibold {{ $dv === 'CDF' ? 'text-white' : 'text-ink' }}">{{ Devise::from($dv)->format($s['retraits_en_attente']) }}</dd></div>
                @if($s['a_rembourser'] > 0)<div>Billets annulés à rembourser<dd class="font-semibold {{ $dv === 'CDF' ? 'text-white' : 'text-ink' }}">{{ Devise::from($dv)->format($s['a_rembourser']) }}</dd></div>@endif
                @if($s['solde'] < 0)<div>Solde négatif<dd class="font-semibold {{ $dv === 'CDF' ? 'text-white' : 'text-ink' }}">− {{ Devise::from($dv)->format(abs($s['solde'])) }}</dd></div>@endif
            </dl>
        </div>
    @endforeach
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title">Mes demandes</h2></div>
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Bénéficiaire, référence, motif"></div>
        <x-bo.select name="statut" label="Statut" :options="RetraitStatut::options()" :value="$status" placeholder="Tous" class="w-40"/>
        <x-bo.select name="devise" label="Devise" :options="['CDF' => 'CDF', 'USD' => 'USD']" :value="request('devise')" placeholder="Toutes" class="w-28"/>
        <div><label class="label">Du</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Date</th><th>Bénéficiaire</th><th class="text-right">Montant</th><th>Statut</th><th>Détail</th></tr></thead>
            <tbody>
            @forelse($retraits as $r)
                <tr>
                    <td class="text-ink-muted">{{ $retraits->firstItem() + $loop->index }}</td>
                    <td>{{ $r->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $r->nom_detenteur }}</td>
                    <td class="text-right font-semibold">{{ $r->montantFormate() }}</td>
                    <td><x-bo.status :value="$r->statut"/></td>
                    <td class="text-xs text-ink-muted">@if($r->reference_paiement)Versé · réf. {{ $r->reference_paiement }}@elseif($r->motif_refus)<span class="text-kimia-text">{{ $r->motif_refus }}</span>@else En cours de traitement @endif</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-bo.empty title="Aucune demande" icon="wallet"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $retraits->links() }}
</div>
<x-bo.modal name="retrait" title="Demander un retrait" :show="$errors->any()">
    <form method="POST" action="{{ route('retraits.store') }}" class="space-y-4" x-data="{ devise: @js(old('devise', 'CDF')) }">@csrf
        <div class="grid grid-cols-2 rounded-xl bg-surface-raised p-1 text-sm font-medium">
            @foreach(['CDF', 'USD'] as $dv)
                <label class="cursor-pointer rounded-lg py-2 text-center" :class="devise === '{{ $dv }}' ? 'bg-white shadow-card' : 'text-ink-muted'">
                    <input type="radio" name="devise" value="{{ $dv }}" x-model="devise" class="sr-only"> {{ $dv }} · {{ Devise::from($dv)->format($soldes[$dv]['disponible']) }}
                </label>
            @endforeach
        </div>
        <x-bo.field name="montant" type="number" label="Montant" step="0.01" min="1" required/>
        <x-bo.field name="nom_detenteur" label="Bénéficiaire (nom du compte Mobile Money ou bancaire)" required/>
        <x-bo.field name="motif" type="textarea" label="Précisions (numéro, banque…)"/>
        <div class="flex justify-end"><button class="btn-primary">Envoyer la demande</button></div>
    </form>
</x-bo.modal>
@endsection
