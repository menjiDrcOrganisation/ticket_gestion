@extends('layouts.backoffice')
@section('title', 'Ventes & billets')
@section('breadcrumb', 'Mon activité · Ventes')
@php use App\Enums\{Devise, BilletStatut}; @endphp
@section('content')
<x-bo.page-header title="Ventes & billets" subtitle="Chaque ligne est un achat : un QR code pour une ou plusieurs entrées."/>
<div class="mb-5 grid gap-4 sm:grid-cols-3">
    <x-bo.stat accent label="Billets payés" :value="(int) $totaux->sum('billets')" icon="ticket"/>
    <x-bo.stat label="Encaissé CDF" :value="Devise::CDF->format($totaux['CDF']->total ?? 0)" icon="banknotes"/>
    <x-bo.stat label="Encaissé USD" :value="Devise::USD->format($totaux['USD']->total ?? 0)" icon="currency-dollar"/>
</div>
<div class="card">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom, code billet, téléphone, email"></div>
        <x-bo.select name="event_id" label="Événement" :options="$evenements->pluck('nom', 'id')" :value="$selectedEventId ?: null" placeholder="Tous" class="w-52"/>
        <x-bo.select name="type" label="Catégorie" :options="$types->pluck('nom_type', 'id')" :value="request('type')" placeholder="Toutes" class="w-40"/>
        <x-bo.select name="statut" label="État" :options="BilletStatut::options()" :value="request('statut')" placeholder="Tous" class="w-36"/>
        <x-bo.select name="per_page" label="Par page" :options="[10 => 10, 25 => 25, 50 => 50, 100 => 100]" :value="$perPage" class="w-24"/>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Acheteur</th><th>Événement</th><th>Catégorie</th><th>Entrées</th><th class="text-right">Montant</th><th>État</th><th class="text-right">Billet</th></tr></thead>
            <tbody>
            @forelse($billets as $b)
                <tr x-data>
                    <td class="text-ink-muted">{{ $billets->firstItem() + $loop->index }}</td>
                    <td><div class="font-medium">{{ $b->nom_auteur }}</div><div class="text-xs text-ink-muted">{{ $b->numero }} @if($b->email)· {{ $b->email }}@endif</div><div class="font-mono text-[11px] text-ink-muted">{{ $b->code_billet }}</div></td>
                    <td><div class="max-w-[180px] truncate">{{ $b->evenement?->nom }}</div><div class="text-xs text-ink-muted">{{ $b->date_achat?->format('d/m/Y H:i') }}</div></td>
                    <td>N° {{ $b->type_billet_id }} · {{ $b->type_billet?->nom_type }}</td>
                    <td><span class="font-semibold">{{ $b->entreesConsommees() }}</span><span class="text-ink-muted"> / {{ $b->quantite }} utilisées</span></td>
                    <td class="whitespace-nowrap text-right font-semibold">{{ $b->transaction?->montantFormate() ?? '—' }}</td>
                    <td><x-bo.status :value="$b->statut"/></td>
                    <td class="text-right">
                        <div class="inline-flex gap-1">
                            <a href="{{ route('billet.pdf', $b) }}" target="_blank" class="btn-icon" title="Ouvrir le PDF"><x-heroicon-o-document-arrow-down class="h-4 w-4"/></a>
                            <button class="btn-icon" title="Renvoyer par email" @click="$dispatch('open-modal', 'send-{{ $b->id }}')"><x-heroicon-o-envelope class="h-4 w-4"/></button>
                            <form method="POST" action="{{ route('billet.regenerer', $b) }}">@csrf<button class="btn-icon" title="Régénérer le PDF"><x-heroicon-o-arrow-path class="h-4 w-4"/></button></form>
                            @if(! $b->estAnnule())
                                @can('cancel', $b)
                                    <form method="POST" action="{{ route('billet.destroy', $b) }}" data-confirm="Annuler ce billet ? Les places seront remises en vente et le QR code ne sera plus accepté.">@csrf @method('DELETE')<button class="btn-icon text-kimia-text" title="Annuler le billet"><x-heroicon-o-x-circle class="h-4 w-4"/></button></form>
                                @endcan
                            @endif
                        </div>
                        <x-bo.modal name="send-{{ $b->id }}" title="Renvoyer le billet">
                            <form method="POST" action="{{ route('billet.renvoyer', $b) }}" class="space-y-4 text-left">@csrf
                                <x-bo.field name="email" type="email" label="Email de l'acheteur" :value="$b->email" required/>
                                <div class="flex justify-end"><button class="btn-primary">Envoyer</button></div>
                            </form>
                        </x-bo.modal>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-bo.empty title="Aucun billet vendu" icon="ticket"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $billets->links() }}
</div>
@endsection
