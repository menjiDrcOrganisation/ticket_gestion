@extends('layouts.backoffice')
@section('title', 'Paiement')
@section('breadcrumb', 'Administration · Paiement')
@php($lectureSeule = ! auth()->user()->can('manage-payment-gateways'))
@section('content')
<x-bo.page-header title="Paiement" subtitle="Choisissez l'agrégateur utilisé pour les nouveaux achats et ceux proposés aux acheteurs." />

<div class="card mb-4 p-5 text-sm text-ink-muted">
    <ul class="list-disc space-y-1 pl-5">
        <li>Le changement s'applique <strong class="text-ink">aux nouveaux achats uniquement</strong>. Les paiements déjà lancés se terminent chez leur agrégateur d'origine, même désactivé.</li>
        <li>Un agrégateur ne peut être activé que si ses identifiants sont renseignés dans le fichier <code>.env</code> du serveur (jamais dans cette page).</li>
        <li>
            @if($sourceEnv)
                Aucun choix enregistré pour l'instant : la passerelle par défaut vient du <code>.env</code> (<code>PAYMENT_GATEWAY</code>).
            @elseif($dernierChangement)
                Dernière modification le {{ $dernierChangement->updated_at?->format('d/m/Y à H:i') }}@if($dernierChangement->auteur) par {{ $dernierChangement->auteur->name }}@endif. L'historique complet est dans le journal d'audit.
            @endif
        </li>
    </ul>
</div>

@if($lectureSeule)
    <div class="mb-4 rounded-2xl border border-line bg-white px-4 py-3 text-sm text-ink-muted">
        <x-heroicon-o-eye class="mr-1 inline h-4 w-4"/> Lecture seule : seul le super administrateur peut changer d'agrégateur.
    </div>
@endif

<form method="POST" action="{{ route('admin.paiement.update') }}">
    @csrf
    @method('PUT')

    <div class="card divide-y divide-line">
        @foreach($passerelles as $p)
            @php($prete = $p['manquants'] === [])
            <div class="flex flex-col gap-4 p-5 md:flex-row md:items-start">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display font-semibold">{{ $p['libelle'] }}</h2>
                        @if($p['defaut'])<span class="badge-success">Par défaut</span>@endif
                        @if($p['active'])<span class="badge-info">Proposée aux acheteurs</span>@else<span class="badge-neutral">Désactivée</span>@endif
                        @if($prete)<span class="badge-success">Configurée</span>@else<span class="badge-warning">Configuration incomplète</span>@endif
                    </div>

                    @unless($prete)
                        <ul class="mt-2 list-disc pl-5 text-sm text-warning">
                            @foreach($p['manquants'] as $cle => $libelle)
                                <li>{{ $libelle }}@if($cle !== 'verification') (<code>{{ $cle }}</code>)@endif</li>
                            @endforeach
                        </ul>
                    @endunless

                    <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        @foreach(['encaisse_30j' => 'Encaissé sur 30 jours', 'encaisse_total' => 'Encaissé depuis le début'] as $cle => $titre)
                            <div>
                                <dt class="text-ink-muted">{{ $titre }}</dt>
                                <dd class="font-medium">
                                    @forelse($p[$cle] as $devise => $t)
                                        {{ \App\Enums\Devise::tryFrom($devise)?->format($t['total']) ?? $t['total'].' '.$devise }} <span class="text-ink-muted">({{ $t['n'] }})</span>@unless($loop->last) · @endunless
                                    @empty
                                        —
                                    @endforelse
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    @if($p['en_cours'] > 0)
                        <p class="mt-1 text-sm text-warning">{{ $p['en_cours'] }} paiement(s) en cours chez {{ $p['libelle'] }} : ils se termineront chez lui même après une bascule.</p>
                    @endif
                </div>

                <div class="flex shrink-0 flex-col gap-2 text-sm md:w-64">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="defaut" value="{{ $p['code'] }}" @checked(old('defaut', $p['defaut'] ? $p['code'] : null) === $p['code'])
                               @disabled($lectureSeule || (! $prete && ! $p['defaut']))>
                        Passerelle par défaut
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="actives[]" value="{{ $p['code'] }}" @checked(in_array($p['code'], old('actives', $p['active'] ? [$p['code']] : []), true))
                               @disabled($lectureSeule || (! $prete && ! $p['active']))>
                        Proposer aux acheteurs
                    </label>
                </div>
            </div>
        @endforeach
    </div>

    @unless($lectureSeule)
        <div class="mt-4 flex justify-end">
            <button type="submit" class="btn-primary"><x-heroicon-o-check class="h-4 w-4"/> Enregistrer</button>
        </div>
    @endunless
</form>
@endsection
