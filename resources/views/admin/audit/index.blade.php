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
            <thead><tr><th>N°</th><th>Date</th><th>Auteur</th><th>Action</th><th>Objet</th><th>Route</th><th>Code</th><th></th></tr></thead>
            <tbody>
            @forelse($logs as $log)
                <tr x-data="{ open: false }">
                    <td class="text-ink-muted">{{ $logs->firstItem() + $loop->index }}</td>
                    <td class="whitespace-nowrap text-xs">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $log->user?->name ?? '—' }}<div class="text-xs text-ink-muted">{{ $log->ip_address }}</div></td>
                    <td><span class="badge-{{ match($log->action) { 'delete', 'refund' => 'danger', 'status_change' => 'warning', 'create' => 'success', default => 'neutral' } }}">{{ $log->action }}</span></td>
                    <td>{{ $log->entity_type ?? '—' }} @if($log->entity_id)#{{ $log->entity_id }}@endif</td>
                    <td class="font-mono text-xs">{{ $log->method }} {{ $log->route_name }}</td>
                    <td><span class="{{ $log->status_code >= 400 ? 'text-kimia-text' : 'text-success' }} font-semibold">{{ $log->status_code }}</span></td>
                    <td class="text-right">
                        <button class="btn-icon" @click="$dispatch('open-modal', 'log-{{ $log->id }}')"><x-heroicon-o-eye class="h-4 w-4"/></button>
                        <x-bo.modal name="log-{{ $log->id }}" title="Détail" max-width="max-w-3xl">
                            <div class="grid gap-4 text-left md:grid-cols-2">
                                <div><div class="label">Avant</div><pre class="max-h-80 overflow-auto rounded-xl bg-surface-raised p-3 text-xs">{{ json_encode($log->before_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                                <div><div class="label">Données envoyées</div><pre class="max-h-80 overflow-auto rounded-xl bg-surface-raised p-3 text-xs">{{ json_encode($log->after_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                            </div>
                        </x-bo.modal>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-bo.empty title="Aucune entrée" icon="shield-check"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links() }}
</div>
@endsection
