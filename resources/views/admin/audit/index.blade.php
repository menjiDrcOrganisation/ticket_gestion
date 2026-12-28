@extends('layouts.backoffice')
@section('title', 'Journal d\'audit')
@section('breadcrumb', 'Administration · Journal d\'audit')
@section('content')
<x-bo.page-header title="Journal d'audit" subtitle="Toutes les actions sensibles du back-office, avec leur auteur"/>
<div class="card">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Auteur, adresse IP, action, route…"></div>
        <x-bo.select name="action" label="Action" :options="$actions->combine($actions)" :value="request('action')" placeholder="Toutes" class="w-40"/>
        <x-bo.select name="entity_type" label="Objet" :options="$entityTypes->combine($entityTypes)" :value="request('entity_type')" placeholder="Tous" class="w-44"/>
        <x-bo.select name="user_id" label="Auteur" :options="$users->pluck('name', 'id')" :value="request('user_id')" placeholder="Tous" class="w-48"/>
        <div><label class="label">Du</label><input type="date" name="date_from" value="{{ request('date_from') }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_to" value="{{ request('date_to') }}" class="input"></div>
    </x-bo.filters>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>N°</th><th>Utilisateur</th><th>Date et heure</th><th>Action effectuée</th></tr></thead>
            <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="text-ink-muted">{{ $logs->firstItem() + $loop->index }}</td>
                    <td>{{ $log->user?->name ?? 'Utilisateur supprimé' }}</td>
                    <td class="whitespace-nowrap text-sm">{{ $log->created_at->format('d/m/Y à H:i:s') }}</td>
                    <td>
                        @php($actionLibelle = match($log->action) {
                            'login' => 'Connexion',
                            'logout' => 'Déconnexion',
                            'status_change' => 'Modification du statut',
                            'create' => 'Création',
                            'update' => 'Modification',
                            'delete' => 'Suppression',
                            'refund' => 'Remboursement',
                            default => ucfirst(str_replace('_', ' ', $log->action)),
                        })
                        <span class="badge-neutral">{{ $actionLibelle }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-bo.empty title="Aucune entrée" icon="shield-check"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links() }}
</div>
@endsection
