@extends('layouts.backoffice')
@section('title', 'Référentiels')
@section('breadcrumb', 'Billetterie · Référentiels')
@section('content')
<x-bo.page-header title="Gestion des référentiels" subtitle="Retrouvez au même endroit les catégories de billets et les types d'événement.">
</x-bo.page-header>

<div class="grid gap-5 lg:grid-cols-2">
    <section class="card flex flex-col p-6">
        <div class="flex items-start gap-4">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-kimia-soft text-kimia-text">
                <x-heroicon-o-ticket class="h-6 w-6"/>
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="font-display text-lg font-semibold">Catégories de billets</h2>
                <p class="mt-1 text-sm text-ink-muted">Gérez les catégories utilisées dans les offres et les ventes.</p>
            </div>
        </div>
        <div class="mt-6 grid grid-cols-3 gap-3 rounded-xl bg-surface-raised p-4 text-center">
            <div><div class="text-xl font-semibold">{{ $categoriesCount }}</div><div class="text-xs text-ink-muted">Total</div></div>
            <div><div class="text-xl font-semibold text-success">{{ $categoriesActives }}</div><div class="text-xs text-ink-muted">Actives</div></div>
            <div><div class="text-xl font-semibold text-ink-muted">{{ $categoriesRevoquees }}</div><div class="text-xs text-ink-muted">Révoquées</div></div>
        </div>
        <a href="{{ route('type_billet.index') }}" class="btn-outline mt-5 self-start">
            @can('gerer')
                Gérer les catégories
            @else
                Consulter les catégories
            @endcan
        </a>
    </section>

    <section class="card flex flex-col p-6">
        <div class="flex items-start gap-4">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-surface-raised text-ink-muted">
                <x-heroicon-o-tag class="h-6 w-6"/>
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="font-display text-lg font-semibold">Types d'événement</h2>
                <p class="mt-1 text-sm text-ink-muted">Gérez les types proposés lors de la création d'un événement.</p>
            </div>
        </div>
        <div class="mt-6 rounded-xl bg-surface-raised p-4">
            <div class="text-xl font-semibold">{{ $typesEvenementCount }}</div>
            <div class="text-xs text-ink-muted">Type(s) enregistré(s)</div>
        </div>
        <a href="{{ route('typeEvenement.index') }}" class="btn-outline mt-5 self-start">
            @can('gerer')
                Gérer les types
            @else
                Consulter les types
            @endcan
        </a>
    </section>
</div>
@endsection
