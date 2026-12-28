@extends('layouts.backoffice')
@section('title', 'Types d\'événement')
@section('breadcrumb', 'Billetterie · Types d\'événement')
@section('content')
<x-bo.page-header title="Types d'événement" subtitle="Concert, match, conférence, stand-up…">
    <x-slot:actions>@can('gerer')<button class="btn-primary" @click="$dispatch('open-modal', 'create')"><x-heroicon-o-plus class="h-4 w-4"/> Ajouter un type</button>@endcan</x-slot:actions>
</x-bo.page-header>
<div class="card mb-4">
    <x-bo.filters>
        <div class="min-w-[240px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom du type d'événement"></div>
    </x-bo.filters>
</div>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @forelse($typeEvenements as $te)
        <div class="card flex items-center justify-between p-5" x-data>
            <div><div class="font-display font-semibold">{{ $te->nom_type }}</div><div class="text-sm text-ink-muted">{{ $te->evenements_count }} événement(s)</div></div>
            @can('gerer')
            <div class="flex gap-1">
                <button class="btn-icon" @click="$dispatch('open-modal', 'edit-{{ $te->id }}')"><x-heroicon-o-pencil-square class="h-4 w-4"/></button>
                @if(! $te->evenements_count)
                    <form method="POST" action="{{ route('typeEvenement.destroy', $te) }}" data-confirm="Supprimer ce type ?">@csrf @method('DELETE')<button class="btn-icon hover:text-kimia-text"><x-heroicon-o-trash class="h-4 w-4"/></button></form>
                @endif
            </div>
            <x-bo.modal name="edit-{{ $te->id }}" title="Renommer le type">
                <form method="POST" action="{{ route('typeEvenement.update', $te) }}" class="space-y-4">@csrf @method('PUT')
                    <x-bo.field name="nom_type" label="Nom" :value="$te->nom_type" required/>
                    <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
                </form>
            </x-bo.modal>
            @endcan
        </div>
    @empty
        <div class="card sm:col-span-2 xl:col-span-4"><x-bo.empty title="Aucun type d'événement" icon="tag"/></div>
    @endforelse
</div>
<div class="mt-4">{{ $typeEvenements->links() }}</div>
<x-bo.modal name="create" title="Nouveau type d'événement">
    <form method="POST" action="{{ route('typeEvenement.store') }}" class="space-y-4">@csrf
        <x-bo.field name="nom_type" label="Nom" required/>
        <div class="flex justify-end"><button class="btn-primary">Ajouter</button></div>
    </form>
</x-bo.modal>
@endsection
