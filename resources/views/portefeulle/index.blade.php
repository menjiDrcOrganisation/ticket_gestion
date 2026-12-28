@extends('layouts.backoffice')
@section('title', 'Portefeuilles')
@section('breadcrumb', 'Pilotage · Portefeuilles')
@php use App\Enums\Devise; @endphp
@section('content')
<x-bo.page-header title="Portefeuilles" :subtitle="'Encaissements confirmés · commission plateforme : ' . rtrim(rtrim(number_format($commission * 100, 2, ',', ' '), '0'), ',') . ' %'"/>

<div class="mb-6 grid gap-4 sm:grid-cols-2">
    <x-bo.stat accent label="Total encaissé CDF" :value="Devise::CDF->format($totaux['CDF'] ?? 0)" icon="banknotes"/>
    <x-bo.stat label="Total encaissé USD" :value="Devise::USD->format($totaux['USD'] ?? 0)" icon="currency-dollar"/>
</div>

<div class="card mb-6">
    <div class="card-header"><h2 class="card-title">Soldes des organisateurs</h2><span class="text-xs text-ink-muted">encaissé − commission − retraits approuvés ou en attente</span></div>
    <x-bo.filters>
        @if($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
        @if($dateDebut)<input type="hidden" name="date_debut" value="{{ $dateDebut }}">@endif
        @if($dateFin)<input type="hidden" name="date_fin" value="{{ $dateFin }}">@endif
        <div class="min-w-[240px] flex-1"><label class="label">Recherche</label><input name="organisateur_q" value="{{ $organisateurSearch }}" class="input" placeholder="Nom ou e-mail de l'organisateur"></div>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Organisateur</th><th class="text-right">Encaissé CDF</th><th class="text-right">Disponible CDF</th><th class="text-right">Encaissé USD</th><th class="text-right">Disponible USD</th></tr></thead>
            <tbody>
            @forelse($organisateurs as $row)
                <tr>
                    <td class="text-ink-muted">{{ $organisateurs->firstItem() + $loop->index }}</td>
                    <td><div class="font-medium">{{ $row['organisateur']->user?->name }}</div><div class="text-xs text-ink-muted">{{ $row['organisateur']->user?->email }}</div></td>
                    <td class="text-right">{{ Devise::CDF->format($row['soldes']['CDF']['encaisse']) }}</td>
                    <td class="text-right font-semibold">{{ Devise::CDF->format($row['soldes']['CDF']['disponible']) }}</td>
                    <td class="text-right">{{ Devise::USD->format($row['soldes']['USD']['encaisse']) }}</td>
                    <td class="text-right font-semibold">{{ Devise::USD->format($row['soldes']['USD']['disponible']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-bo.empty title="Aucun encaissement" icon="wallet"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $organisateurs->links() }}
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Encaissements par événement</h2></div>
    <x-bo.filters>
        @if($organisateurSearch !== '')<input type="hidden" name="organisateur_q" value="{{ $organisateurSearch }}">@endif
        <div class="min-w-[240px] flex-1"><label class="label">Événement</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom de l'événement"></div>
        <div><label class="label">Du</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
        <button type="submit" formaction="{{ route('portefeulle.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4"><x-heroicon-o-printer class="h-4 w-4"/> Rapport</button>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Événement</th><th>Date</th><th>Statut</th><th class="text-right">Billets</th><th class="text-right">CDF</th><th class="text-right">USD</th></tr></thead>
            <tbody>
            @forelse($parEvenement as $e)
                <tr>
                    <td class="text-ink-muted">{{ $parEvenement->firstItem() + $loop->index }}</td>
                    <td><a href="{{ route('evenements.show', $e->id) }}" class="font-medium hover:text-kimia-text">{{ $e->nom }}</a></td>
                    <td class="text-ink-muted">{{ \Carbon\Carbon::parse($e->date_debut)->format('d/m/Y') }}</td>
                    <td><x-bo.status :value="\App\Enums\EvenementStatut::tryFrom($e->evenement_statut)"/></td>
                    <td class="text-right">{{ $e->billets }}</td>
                    <td class="text-right font-semibold">{{ Devise::CDF->format($e->cdf) }}</td>
                    <td class="text-right font-semibold">{{ Devise::USD->format($e->usd) }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-bo.empty title="Aucun encaissement" icon="wallet"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $parEvenement->links() }}
</div>
@endsection
