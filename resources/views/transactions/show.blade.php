@extends('layouts.backoffice')
@section('title', 'Commande ' . $transaction->reference)
@section('breadcrumb', 'Pilotage · Transactions · Détail')
@php
    $t = $transaction;
    $billet = $t->billet;
    $icons = ['created' => 'plus', 'stock_reserved' => 'lock-closed', 'payment_started' => 'device-phone-mobile', 'payment_uncertain' => 'clock',
        'payment_rejected' => 'x-circle', 'callback_received' => 'arrow-path', 'callback_rejected' => 'no-symbol', 'verified' => 'shield-check',
        'verification_unavailable' => 'exclamation-triangle', 'paid' => 'check-circle', 'ticket_generated' => 'document-arrow-down',
        'ticket_generation_failed' => 'exclamation-triangle', 'email_sent' => 'envelope', 'email_failed' => 'exclamation-triangle', 'email_requested' => 'paper-airplane',
        'failed' => 'x-circle', 'expired' => 'clock', 'stock_released' => 'arrow-path', 'refunded' => 'receipt-refund', 'amount_mismatch' => 'exclamation-triangle',
        'currency_mismatch' => 'exclamation-triangle', 'overbooking' => 'exclamation-triangle'];
    $bad = ['payment_rejected', 'callback_rejected', 'failed', 'ticket_generation_failed', 'email_failed', 'amount_mismatch', 'currency_mismatch', 'overbooking', 'verification_unavailable'];
@endphp
@section('content')
<x-bo.page-header :title="$t->reference" :back="route('transactions.index')">
    <x-slot:actions>
        <x-bo.status :value="$t->statut" class="text-sm"/>
        @can('gerer')
        @if($t->statut->isPending() || $t->statut->value === 'echoue')
            <form method="POST" action="{{ route('transactions.reconcile', $t) }}">@csrf<button class="btn-outline btn-sm"><x-heroicon-o-arrow-path class="h-4 w-4"/> Vérifier auprès de {{ $t->gatewayLabel() }}</button></form>
        @endif
        @if($t->isPaid())
            <form method="POST" action="{{ route('transactions.force-generate', $t) }}">@csrf<button class="btn-outline btn-sm"><x-heroicon-o-document-arrow-down class="h-4 w-4"/> {{ $t->billet_id ? 'Régénérer le PDF' : 'Émettre le billet' }}</button></form>
            <button class="btn-outline btn-sm" @click="$dispatch('open-modal', 'resend')"><x-heroicon-o-envelope class="h-4 w-4"/> Renvoyer le billet</button>
            <button class="btn-danger btn-sm" @click="$dispatch('open-modal', 'refund')"><x-heroicon-o-receipt-refund class="h-4 w-4"/> Enregistrer un remboursement</button>
        @endif
        @endcan
    </x-slot:actions>
</x-bo.page-header>

<div class="grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Commande</h2><span class="text-sm text-ink-muted">créée le {{ $t->created_at->format('d/m/Y à H:i') }}</span></div>
            <div class="card-body grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3 text-sm">
                <div><div class="label text-ink-muted">Client</div><div class="font-semibold">{{ $t->nom_complet_client }}</div><div>{{ $t->numero_telephone }}</div><div class="text-ink-muted">{{ $t->email_client ?? 'Pas d\'email' }}</div></div>
                <div><div class="label text-ink-muted">Événement</div>
                    @if($t->evenement)<a href="{{ route('evenements.show', $t->evenement) }}" class="font-semibold hover:text-kimia-text">{{ $t->evenement->nom }}</a>@endif
                    <div>{{ $t->nombre_billet }} × N° {{ $t->type_billet_id }} · {{ $t->typeBillet?->nom_type }}</div><div class="text-ink-muted">Organisateur : {{ $t->evenement?->organisateur?->user?->name }}</div></div>
                <div><div class="label text-ink-muted">Montant</div><div class="font-display text-2xl font-bold">{{ $t->montantFormate() }}</div><div class="text-ink-muted">{{ $t->nombre_billet }} × {{ $t->deviseEnum()->format($t->montant_unitaire) }}</div></div>
                <div><div class="label text-ink-muted">Opérateur de paiement</div><div class="font-semibold">{{ \App\Services\TicketPdfService::libellePaiement($t->methode_paiement) }}</div>
                    <div class="mt-1 text-xs text-ink-muted">Fournisseur de paiement : {{ $t->gatewayLabel() }}</div>
                    <div class="break-all text-xs text-ink-muted">Réf. fournisseur : {{ $t->provider_reference ?? '—' }}</div>
                    <div class="break-all text-xs text-ink-muted">Réf. passerelle : {{ $t->gateway_reference ?? '—' }}</div></div>
                <div><div class="label text-ink-muted">Dates clés</div>
                    <div>Payé : <span class="font-medium">{{ $t->paid_at?->format('d/m/Y H:i') ?? '—' }}</span></div>
                    <div>Réservation : {{ $t->expires_at?->format('d/m H:i') ?? '—' }} @if($t->stock_released_at)<span class="text-ink-muted">(libérée)</span>@endif</div></div>
                <div><div class="label text-ink-muted">Email du billet</div>
                    @if($t->ticket_email_sent_at)<div class="font-medium text-success">Envoyé le {{ $t->ticket_email_sent_at->format('d/m H:i') }}</div>
                    @elseif($t->ticket_email_error)<div class="font-medium text-kimia-text">Échec : {{ \Illuminate\Support\Str::limit($t->ticket_email_error, 80) }}</div>
                    @else<div class="text-ink-muted">Non envoyé</div>@endif
                    <div class="text-xs text-ink-muted">{{ $t->ticket_email_attempts }} tentative(s)</div></div>
            </div>
            @if($t->statut->value === 'rembourse')
                <div class="mx-5 mb-5 rounded-xl bg-sky-50 p-4 text-sm text-sky-900">
                    <div class="font-semibold">Remboursé hors plateforme le {{ $t->refunded_at?->format('d/m/Y H:i') }} par {{ $t->refundedBy?->name }}</div>
                    <div>Référence : {{ $t->refund_reference }} · Motif : {{ $t->refund_reason }}</div>
                </div>
            @endif
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Historique</h2><span class="text-xs text-ink-muted">journal réel des événements de la commande</span></div>
            <div class="card-body">
                <ol class="relative ml-3 border-l border-line">
                    @forelse($t->events as $ev)
                        <li class="mb-5 ml-6 last:mb-0">
                            <span @class(['absolute -left-3.5 flex h-7 w-7 items-center justify-center rounded-full ring-4 ring-white',
                                'bg-kimia-soft text-kimia-text' => in_array($ev->type, $bad, true),
                                'bg-success-soft text-success' => in_array($ev->type, ['paid', 'ticket_generated', 'email_sent'], true),
                                'bg-surface-raised text-ink-muted' => ! in_array($ev->type, [...$bad, 'paid', 'ticket_generated', 'email_sent'], true)])>
                                <x-dynamic-component :component="'heroicon-o-' . ($icons[$ev->type] ?? 'information-circle')" class="h-3.5 w-3.5"/>
                            </span>
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="text-sm font-medium">{{ $ev->message }}</p>
                                <time class="text-xs text-ink-muted">{{ $ev->created_at->format('d/m/Y H:i:s') }}</time>
                            </div>
                            @if($ev->user || $ev->data)
                                <p class="mt-0.5 text-xs text-ink-muted">
                                    @if($ev->user)par {{ $ev->user->name }} @endif
                                    @if($ev->data)· @foreach($ev->data as $k => $v){{ str_replace('_', ' ', $k) }} : {{ is_scalar($v) ? (is_bool($v) ? ($v ? 'oui' : 'non') : $v) : json_encode($v) }}@if(! $loop->last), @endif @endforeach @endif
                                </p>
                            @endif
                        </li>
                    @empty
                        <li class="ml-6 text-sm text-ink-muted">Commande antérieure au journal : pas d'historique détaillé.</li>
                    @endforelse
                </ol>
            </div>
        </div>
    </div>

    <div class="space-y-6">
        <div class="card overflow-hidden">
            <div class="card-header"><h2 class="card-title">Billet</h2></div>
            @if($billet)
                <div class="card-body">
                    <div class="flex overflow-hidden rounded-ticket border border-line">
                        <div class="flex w-20 flex-col items-center justify-center bg-kimia-red py-4 text-white">
                            <img src="{{ asset('brand/kimia-symbole-blanc.png') }}" class="h-8" alt="">
                            <span class="mt-2 font-display text-2xl font-extrabold">{{ $billet->quantite }}</span>
                            <span class="text-[10px] font-semibold uppercase tracking-wider">entrée{{ $billet->quantite > 1 ? 's' : '' }}</span>
                        </div>
                        <div class="flex-1 border-l-2 border-dashed border-line bg-surface-raised p-4">
                            <div class="font-mono text-sm font-bold">{{ $billet->code_billet }}</div>
                            <div class="mt-1 text-sm">{{ $billet->nom_auteur }}</div>
                            <div class="mt-2"><x-bo.status :value="$billet->statut"/></div>
                            <div class="mt-2 text-xs text-ink-muted">{{ $billet->quantite_fictif }} entrée(s) restante(s)</div>
                        </div>
                    </div>
                    <a href="{{ route('billet.pdf', $billet) }}" target="_blank" class="btn-outline mt-4 w-full"><x-heroicon-o-document-arrow-down class="h-4 w-4"/> Ouvrir le PDF</a>
                </div>
                <div class="border-t border-line">
                    <div class="px-5 pt-4 text-xs font-semibold uppercase tracking-wider text-ink-muted">Passages au contrôle</div>
                    <div class="divide-y divide-line">
                        @forelse($billet->scans->sortByDesc('id') as $s)
                            <div class="flex items-center justify-between px-5 py-2.5 text-sm">
                                <span>{{ $s->resultat === 'accepte' ? '✓ ' . $s->quantite . ' entrée(s)' : '✕ ' . str_replace('_', ' ', $s->motif) }}</span>
                                <span class="text-xs text-ink-muted">{{ $s->created_at->format('d/m H:i') }} · {{ $s->user?->name }}</span>
                            </div>
                        @empty
                            <p class="px-5 py-3 text-sm text-ink-muted">Pas encore scanné.</p>
                        @endforelse
                    </div>
                </div>
            @else
                <x-bo.empty title="Pas de billet" icon="ticket">Un billet est émis uniquement après confirmation du paiement par le fournisseur.</x-bo.empty>
            @endif
        </div>
    </div>
</div>

@if($t->isPaid() && auth()->user()->can('gerer'))
<x-bo.modal name="resend" title="Renvoyer le billet">
    <form method="POST" action="{{ route('transactions.resend-email', $t) }}" class="space-y-4">
        @csrf
        <x-bo.field name="email" type="email" label="Adresse email" :value="$t->email_client" help="Modifiez l'adresse si le client s'est trompé." required/>
        <div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="$dispatch('close-modal', 'resend')">Annuler</button><button class="btn-primary">Envoyer</button></div>
    </form>
</x-bo.modal>

<x-bo.modal name="refund" title="Enregistrer un remboursement" :show="$errors->hasAny(['refund_reference', 'refund_reason', 'confirmation'])">
    <form method="POST" action="{{ route('transactions.refund', $t) }}" class="space-y-4">
        @csrf
        <div class="rounded-xl bg-warning-soft p-3 text-sm text-warning">
            <strong>Aucun remboursement n'est déclenché chez {{ $t->gatewayLabel() }}.</strong>
            Effectuez d'abord le remboursement ({{ $t->montantFormate() }}) par Mobile Money ou en espèces, puis enregistrez-le ici. Le billet sera annulé et refusé au scan.
        </div>
        <x-bo.field name="refund_reference" label="Référence du remboursement effectué" required placeholder="Ex. : ID transaction M-Pesa"/>
        <x-bo.field name="refund_reason" type="textarea" label="Motif" required/>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remettre_en_vente" value="1" class="rounded border-line text-kimia-action"> Remettre les {{ $t->nombre_billet }} place(s) en vente</label>
        <x-bo.field name="confirmation" :label="'Recopiez ' . $t->reference . ' pour confirmer'" required autocomplete="off"/>
        <div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="$dispatch('close-modal', 'refund')">Annuler</button><button class="btn-primary">Enregistrer le remboursement</button></div>
    </form>
</x-bo.modal>
@endif
@endsection
