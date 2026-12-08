@extends('layouts.backoffice')
@section('title', 'Catégories de billets')
@section('breadcrumb', 'Billetterie · Catégories')
@section('content')
<x-bo.page-header title="Catégories de billets" subtitle="Ex. : Entrée générale, VIP, Tribune d'honneur. Révoquer une catégorie la retire des nouvelles ventes sans supprimer son historique.">
    <x-slot:actions><div x-data="{ open: false }" class="relative">
        <button type="button" class="btn-outline" @click="open = ! open" @click.outside="open = false"><x-heroicon-o-eye class="h-4 w-4"/> Billet modèle</button>
        <div x-show="open" x-cloak x-transition class="absolute right-0 z-20 mt-2 w-72 rounded-xl border border-line bg-white p-2 shadow-lg">
            <p class="px-2 pb-2 text-xs text-ink-muted">Rendu immédiat avec des données fictives, sans achat.</p>
            @foreach(['standard' => 'Standard', 'vip' => 'VIP', 'invitation' => 'Invitation'] as $cle => $libelle)
                <div class="flex items-center justify-between rounded-lg px-2 py-1.5 hover:bg-surface-raised">
                    <span class="text-sm font-medium">{{ $libelle }}</span>
                    <span class="inline-flex gap-1">
                        <a href="{{ route('type_billet.modele', $cle) }}" target="_blank" rel="noopener" class="btn-icon" title="Aperçu du billet {{ $libelle }}"><x-heroicon-o-eye class="h-4 w-4"/></a>
                        <a href="{{ route('type_billet.modele', [$cle, 'telecharger' => 1]) }}" class="btn-icon" title="Télécharger le billet {{ $libelle }}"><x-heroicon-o-arrow-down-tray class="h-4 w-4"/></a>
                    </span>
                </div>
            @endforeach
        </div>
    </div>
    @can('gerer')<button class="btn-primary" @click="$dispatch('open-modal', 'create')"><x-heroicon-o-plus class="h-4 w-4"/> Ajouter une catégorie</button>@endcan</x-slot:actions>
</x-bo.page-header>
<div class="card">
    <x-bo.filters>
        <div class="min-w-[240px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom de la catégorie"></div>
        <x-bo.select name="statut" label="Statut" :options="['actif' => 'Active', 'revoque' => 'Révoquée']" :value="$status" placeholder="Tous" class="w-40"/>
    </x-bo.filters>
    <table class="table">
        <thead><tr><th>N° catégorie</th><th>Catégorie</th><th>Statut</th><th>Utilisée dans</th><th>Créée le</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        @forelse($typeBillets as $tb)
            <tr x-data>
                <td class="font-mono text-ink-muted">{{ $tb->id }}</td>
                <td class="font-semibold">{{ $tb->nom_type }}</td>
                <td>@if($tb->actif)<span class="badge-success">Active</span>@else<span class="badge-muted">Révoquée</span>@endif</td>
                <td>{{ $tb->evenements_count }} événement(s)</td>
                <td class="text-ink-muted">{{ $tb->created_at?->format('d/m/Y') }}</td>
                <td class="text-right">
                    @can('gerer')
                    <div class="inline-flex gap-1">
                        <button class="btn-icon" @click="$dispatch('open-modal', 'edit-{{ $tb->id }}')" title="Modifier"><x-heroicon-o-pencil-square class="h-4 w-4"/></button>
                        <form method="POST" action="{{ route('type_billet.updateStatus', $tb) }}" data-confirm="{{ $tb->actif ? 'Révoquer' : 'Réactiver' }} « {{ $tb->nom_type }} » ?">@csrf @method('PATCH')
                            <input type="hidden" name="actif" value="{{ $tb->actif ? 0 : 1 }}">
                            <button class="btn-icon {{ $tb->actif ? 'hover:text-kimia-text' : 'hover:text-success' }}" title="{{ $tb->actif ? 'Révoquer la catégorie' : 'Réactiver la catégorie' }}">
                                @if($tb->actif)<x-heroicon-o-no-symbol class="h-4 w-4"/>@else<x-heroicon-o-arrow-path class="h-4 w-4"/>@endif
                            </button>
                        </form>
                    </div>
                    <x-bo.modal name="edit-{{ $tb->id }}" title="Renommer la catégorie">
                        <form method="POST" action="{{ route('type_billet.update', $tb) }}" class="space-y-4 text-left">@csrf @method('PUT')
                            <x-bo.field name="nom_type" label="Nom" :value="$tb->nom_type" required/>
                            <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
                        </form>
                    </x-bo.modal>
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="6"><x-bo.empty title="Aucune catégorie" icon="ticket"/></td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $typeBillets->links() }}
</div>
<div class="card mt-6">
    <div class="card-header">
        <div>
            <h2 class="card-title">Historique des créations</h2>
            <p class="text-xs text-ink-muted">Catégories créées, date de l'opération et compte administrateur à l'origine.</p>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>Date</th><th>N° catégorie</th><th>Catégorie créée</th><th>Créée par</th></tr></thead>
            <tbody>
            @forelse($creationHistory as $entry)
                <tr>
                    <td class="whitespace-nowrap text-ink-muted">{{ $entry->created_at?->format('d/m/Y H:i:s') }}</td>
                    <td class="font-mono text-ink-muted">{{ $entry->entity_id ?? '—' }}</td>
                    <td class="font-semibold">{{ $entry->after_values['nom_type'] ?? '—' }}</td>
                    <td>{{ $entry->user?->name ?? 'Compte supprimé' }}</td>
                </tr>
            @empty
                <tr><td colspan="4"><x-bo.empty title="Aucune création enregistrée" icon="clock"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $creationHistory->links() }}
</div>
<x-bo.modal name="create" title="Nouvelle catégorie">
    <form method="POST" action="{{ route('type_billet.store') }}" class="space-y-4">@csrf
        <x-bo.field name="nom_type" label="Nom" required placeholder="Ex. : VIP"/>
        <div class="flex justify-end"><button class="btn-primary">Ajouter</button></div>
    </form>
</x-bo.modal>
@endsection

@push('scripts')
<script>
(() => {
    const table = document.querySelector('.card table.table');
    const firstRow = table?.tBodies[0]?.rows[0];
    if (!table || !firstRow || table.tBodies[0].querySelector('td[colspan]')) return;

    const rowHeight = firstRow.getBoundingClientRect().height;
    const availableHeight = window.innerHeight - table.getBoundingClientRect().top - 180;
    const perPage = Math.max(1, Math.min(6, Math.floor(availableHeight / rowHeight)));
    const currentPerPage = Number(new URLSearchParams(window.location.search).get('per_page') || 6);

    if (perPage !== currentPerPage) {
        const url = new URL(window.location.href);
        url.searchParams.set('per_page', perPage);
        url.searchParams.set('page', 1);
        window.location.replace(url);
    }
})();
</script>
@endpush
