@extends('layouts.backoffice')
@section('title', 'Historique des entrées')
@section('breadcrumb', 'Contrôle · Historique')
@section('content')
<x-bo.page-header title="Historique des entrées" subtitle="Chaque passage, accepté ou refusé : billet, contrôleur, heure. Utile en cas de contestation.">
    <x-slot:actions><a href="{{ route('scanneur.showScanner', request()->only('event_id')) }}" class="btn-primary"><x-heroicon-o-qr-code class="h-4 w-4"/> Ouvrir le scanner</a></x-slot:actions>
</x-bo.page-header>
<div class="card">
    <x-bo.filters>
        <x-bo.select name="event_id" label="Événement" :options="$evenements->pluck('nom', 'id')" :value="request('event_id')" placeholder="Tous" class="w-56"/>
        <x-bo.select name="resultat" label="Résultat" :options="['accepte' => 'Acceptés', 'refuse' => 'Refusés']" :value="request('resultat')" placeholder="Tous" class="w-36"/>
        <div class="min-w-[200px] flex-1"><label class="label">Code billet</label><input name="q" value="{{ request('q') }}" class="input font-mono uppercase" placeholder="KT-…"></div>
        <div><label class="label">Du</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
        <button type="submit" formaction="{{ route('scanneur.historique.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4"><x-heroicon-o-printer class="h-4 w-4"/> Rapport</button>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Heure</th><th>Billet</th><th>Événement</th><th>Résultat</th><th>Entrées</th><th>Contrôleur</th></tr></thead>
            <tbody>
            @forelse($scans as $s)
                <tr>
                    <td class="text-ink-muted">{{ $scans->firstItem() + $loop->index }}</td>
                    <td class="whitespace-nowrap">{{ $s->created_at->format('d/m/Y H:i:s') }}</td>
                    <td><div class="font-medium">{{ $s->billet?->nom_auteur ?? 'Inconnu' }}</div><div class="font-mono text-xs text-ink-muted">{{ $s->code_scanne }}</div></td>
                    <td class="max-w-[180px] truncate">{{ $s->evenement?->nom ?? '—' }}</td>
                    <td>@if($s->resultat === 'accepte')<span class="badge-success">Accepté</span>@else<span class="badge-danger">Refusé · {{ str_replace('_', ' ', $s->motif) }}</span>@endif</td>
                    <td>{{ $s->resultat === 'accepte' ? $s->quantite : '—' }} @if(! is_null($s->restant_apres))<span class="text-xs text-ink-muted">({{ $s->restant_apres }} restantes)</span>@endif</td>
                    <td>{{ $s->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-bo.empty title="Aucun passage enregistré" icon="qr-code"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $scans->links() }}
</div>
@endsection
