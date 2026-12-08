@extends('layouts.backoffice')
@section('title', 'Demandes de retrait')
@section('breadcrumb', 'Opérations · Demandes de retrait')
@php use App\Enums\{Devise, RetraitStatut}; @endphp
@section('content')
<x-bo.page-header title="Demandes de retrait" subtitle="Le solde disponible de l'organisateur est affiché pour chaque demande, devise par devise."/>

<div class="mb-5 grid gap-4 sm:grid-cols-3">
    @foreach(RetraitStatut::cases() as $s)
        <div class="card p-5">
            <div class="flex items-center justify-between"><x-bo.status :value="$s"/><span class="text-sm text-ink-muted">{{ $stats->where('statut', $s)->sum('n') }} demande(s)</span></div>
            <div class="mt-3 font-display text-lg font-bold">{{ Devise::CDF->format($stats->where('statut', $s)->where('devise', 'CDF')->sum('total')) }}</div>
            <div class="text-sm text-ink-muted">{{ Devise::USD->format($stats->where('statut', $s)->where('devise', 'USD')->sum('total')) }}</div>
        </div>
    @endforeach
</div>

<div class="card">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Organisateur, bénéficiaire"></div>
        <x-bo.select name="statut" label="Statut" :options="RetraitStatut::options()" :value="$status" placeholder="Tous" class="w-40"/>
        <x-bo.select name="devise" label="Devise" :options="['CDF' => 'CDF', 'USD' => 'USD']" :value="request('devise')" placeholder="Toutes" class="w-28"/>
        <div><label class="label">Reçues du</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
        <button type="submit" formaction="{{ route('dmd_retrait.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4"><x-heroicon-o-printer class="h-4 w-4"/> Rapport</button>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Organisateur</th><th>Bénéficiaire</th><th class="text-right">Montant</th><th>Solde disponible</th><th>Statut</th><th class="text-right">Décision</th></tr></thead>
            <tbody>
            @forelse($retraits as $r)
                @php($solde = $soldes[$r->organisateur_id][$r->devise] ?? null)
                <tr>
                    <td class="text-ink-muted">{{ $retraits->firstItem() + $loop->index }}</td>
                    <td><div class="font-medium">{{ $r->organisateur?->user?->name }}</div><div class="text-xs text-ink-muted">{{ $r->created_at->format('d/m/Y H:i') }}</div></td>
                    <td>{{ $r->nom_detenteur }}@if($r->motif)<div class="max-w-[220px] truncate text-xs text-ink-muted">{{ $r->motif }}</div>@endif</td>
                    <td class="whitespace-nowrap text-right font-display font-semibold">{{ $r->montantFormate() }}</td>
                    <td class="text-xs">@if($solde)<span class="font-semibold">{{ Devise::from($r->devise)->format($solde['disponible']) }}</span> dispo.<br><span class="text-ink-muted">dont {{ Devise::from($r->devise)->format($solde['retraits_en_attente']) }} en attente</span>@endif</td>
                    <td><x-bo.status :value="$r->statut"/>
                        @if($r->traite_le)<div class="mt-1 text-[11px] text-ink-muted">{{ $r->traitePar?->name }} · {{ $r->traite_le->format('d/m H:i') }}</div>@endif
                        @if($r->reference_paiement)<div class="text-[11px] text-ink-muted">Réf. {{ $r->reference_paiement }}</div>@endif
                        @if($r->motif_refus)<div class="max-w-[200px] truncate text-[11px] text-kimia-text">{{ $r->motif_refus }}</div>@endif
                    </td>
                    <td class="text-right" x-data>
                        @if($r->statut === RetraitStatut::EN_ATTENTE && auth()->user()->can('gerer'))
                            <div class="inline-flex gap-1.5">
                                <button class="btn-primary btn-sm" @click="$dispatch('open-modal', 'ok-{{ $r->id }}')">Approuver</button>
                                <button class="btn-outline btn-sm" @click="$dispatch('open-modal', 'ko-{{ $r->id }}')">Refuser</button>
                            </div>
                            <x-bo.modal name="ok-{{ $r->id }}" title="Approuver le retrait">
                                <form method="POST" action="{{ route('dmd_retrait.updateStatut', $r) }}" class="space-y-4 text-left">@csrf @method('PATCH')
                                    <input type="hidden" name="statut" value="approuve">
                                    <p class="text-sm">Versement de <strong>{{ $r->montantFormate() }}</strong> à <strong>{{ $r->nom_detenteur }}</strong>.</p>
                                    @if($solde && $solde['encaisse'] - $solde['commission'] - $solde['retraits_approuves'] < (float) $r->montant)<p class="rounded-xl bg-kimia-soft p-3 text-sm text-kimia-text">Attention : le solde ne couvre pas ce montant.</p>@endif
                                    <x-bo.field name="reference_paiement" label="Référence du versement effectué" required/>
                                    <div class="flex justify-end"><button class="btn-primary">Confirmer l'approbation</button></div>
                                </form>
                            </x-bo.modal>
                            <x-bo.modal name="ko-{{ $r->id }}" title="Refuser le retrait">
                                <form method="POST" action="{{ route('dmd_retrait.updateStatut', $r) }}" class="space-y-4 text-left">@csrf @method('PATCH')
                                    <input type="hidden" name="statut" value="refuse">
                                    <x-bo.field name="motif_refus" type="textarea" label="Motif communiqué à l'organisateur" required/>
                                    <div class="flex justify-end"><button class="btn-primary">Confirmer le refus</button></div>
                                </form>
                            </x-bo.modal>
                        @else
                            <span class="text-xs text-ink-muted">{{ $r->statut === RetraitStatut::EN_ATTENTE ? 'À traiter par un admin' : 'Traitée' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-bo.empty title="Aucune demande de retrait" icon="arrow-down-tray"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $retraits->links() }}
</div>
@endsection
