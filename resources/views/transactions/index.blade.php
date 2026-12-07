@extends('layouts.backoffice')
@section('title', 'Transactions')
@section('breadcrumb', 'Pilotage · Transactions')
@php use App\Enums\{Devise, TransactionStatut}; @endphp
@section('content')
<x-bo.page-header title="Transactions" subtitle="Toutes les commandes, de la réservation à l'émission du billet"/>

<div class="mb-5 grid gap-4 sm:grid-cols-3">
    <x-bo.stat accent label="Encaissé CDF (filtre courant)" :value="Devise::CDF->format($totaux['CDF']->total ?? 0)" :hint="($totaux['CDF']->n ?? 0) . ' commandes payées'"/>
    <x-bo.stat label="Encaissé USD (filtre courant)" :value="Devise::USD->format($totaux['USD']->total ?? 0)" :hint="($totaux['USD']->n ?? 0) . ' commandes payées'"/>
    <div class="card p-5">
        <p class="text-sm font-medium text-ink-muted">Par statut</p>
        <div class="mt-3 flex flex-wrap gap-1.5">
            @foreach(TransactionStatut::cases() as $s)
                @if($compteurs[$s->value] ?? 0)
                    <a href="{{ request()->fullUrlWithQuery(['statut' => $s->value, 'page' => null]) }}" class="badge-{{ $s->tone() }} hover:opacity-80">{{ $s->label() }} · {{ $compteurs[$s->value] }}</a>
                @endif
            @endforeach
        </div>
    </div>
</div>

@if($parPasserelle)
    <div class="card mb-5 p-5">
        <p class="text-sm font-medium text-ink-muted">Encaissé par agrégateur (filtre courant) — chaque agrégateur verse sur son propre compte marchand</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($parPasserelle as $passerelle => $devises)
                <div class="rounded-xl border border-line p-4">
                    <div class="font-display font-semibold">{{ \App\Services\Payments\PaymentGatewayManager::label($passerelle) }}</div>
                    @foreach($devises as $devise => $t)
                        <div class="mt-1 flex justify-between text-sm">
                            <span>{{ Devise::tryFrom($devise)?->format($t['total']) ?? $t['total'].' '.$devise }}</span>
                            <span class="text-ink-muted">{{ $t['n'] }} payée(s)</span>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="card">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label>
            <input name="q" value="{{ request('q') }}" class="input" placeholder="Référence, client, téléphone, email, code billet…"></div>
        <x-bo.select name="statut" label="Statut" :options="TransactionStatut::options()" :value="request('statut')" placeholder="Tous" class="w-44"/>
        <x-bo.select name="evenement_id" label="Événement" :options="$evenements->pluck('nom', 'id')" :value="request('evenement_id')" placeholder="Tous" class="w-52"/>
        <x-bo.select name="devise" label="Devise" :options="['CDF' => 'CDF', 'USD' => 'USD']" :value="request('devise')" placeholder="Toutes" class="w-28"/>
        <x-bo.select name="gateway" label="Fournisseur de paiement" :options="['maishapay' => 'MaishaPay', 'flexpay' => 'FlexPay']" :value="request('gateway')" placeholder="Tous" class="w-48"/>
        <div><label class="label">Du</label><input type="date" name="date_debut" value="{{ request('date_debut') }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ request('date_fin') }}" class="input"></div>
        <button type="submit" name="report" value="1" formaction="{{ route('transactions.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4">
            <x-heroicon-o-printer class="h-4 w-4"/> Générer le rapport
        </button>
    </x-bo.filters>

    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Commande</th><th>Client</th><th>Événement</th><th class="text-right">Montant</th><th>Fournisseur / opérateur</th><th>Statut</th><th>Billet</th></tr></thead>
            <tbody>
            @forelse($transactions as $t)
                <tr class="cursor-pointer" onclick="window.location='{{ route('transactions.show', $t) }}'">
                    <td class="text-ink-muted">{{ $transactions->firstItem() + $loop->index }}</td>
                    <td><span class="font-mono text-xs font-semibold">{{ $t->reference }}</span><div class="text-xs text-ink-muted">{{ $t->created_at->format('d/m/Y H:i') }}</div></td>
                    <td><div class="max-w-[180px] truncate font-medium">{{ $t->nom_complet_client }}</div><div class="text-xs text-ink-muted">{{ $t->numero_telephone }}</div></td>
                    <td><div class="max-w-[200px] truncate">{{ $t->evenement?->nom }}</div><div class="text-xs text-ink-muted">{{ $t->nombre_billet }} × N° {{ $t->type_billet_id }} · {{ $t->typeBillet?->nom_type }}</div></td>
                    <td class="whitespace-nowrap text-right font-semibold">{{ $t->montantFormate() }}</td>
                    <td class="text-xs"><div class="font-medium">{{ \App\Services\TicketPdfService::libellePaiement($t->methode_paiement) }}</div><div class="text-ink-muted">{{ $t->gatewayLabel() }}</div></td>
                    <td><x-bo.status :value="$t->statut"/></td>
                    <td class="text-xs">
                        @if($t->billet)<span class="font-mono">{{ $t->billet->code_billet }}</span>
                            <div class="{{ $t->ticket_email_sent_at ? 'text-success' : 'text-ink-muted' }}">{{ $t->ticket_email_sent_at ? 'Email envoyé' : ($t->email_client ? 'Email en attente' : 'Sans email') }}</div>
                        @else <span class="text-ink-muted">—</span> @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-bo.empty title="Aucune transaction" icon="banknotes">Modifiez les filtres pour élargir la recherche.</x-bo.empty></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $transactions->links() }}
</div>
@endsection
