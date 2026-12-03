{{-- Boutons de transition de statut d'un événement (issue #40) --}}
@props(['evenement', 'compact' => false])
@php
    $user = auth()->user();
    $transitions = match (true) {
        $user->cannot('changeStatus', $evenement) => [],
        $user->isAdmin() => $evenement->statut->allowedTransitions(),
        default => $evenement->statut->organiserTransitions(),
    };
    if (! $evenement->estAttribue()) {
        $transitions = array_values(array_filter($transitions, fn ($t) => $t !== \App\Enums\EvenementStatut::OUVERT));
    }
    $icons = ['ouvert' => 'play-circle', 'suspendu' => 'pause-circle', 'ferme' => 'lock-closed', 'archive' => 'archive-box', 'brouillon' => 'pencil-square'];
@endphp
@if(count($transitions))
    <div x-data="{ target: null }" class="flex flex-wrap gap-2">
        @foreach($transitions as $t)
            <button type="button"
                    @click="target = '{{ $t->value }}'; $dispatch('open-modal', 'statut-{{ $evenement->id }}')"
                    @class(['btn-sm', 'btn-primary' => $t->value === 'ouvert', 'btn-outline' => $t->value !== 'ouvert'])>
                <x-dynamic-component :component="'heroicon-o-' . ($icons[$t->value] ?? 'arrow-path')" class="h-4 w-4"/>
                {{ $compact ? $t->label() : $t->actionLabel() }}
            </button>
        @endforeach

        <x-bo.modal name="statut-{{ $evenement->id }}" title="Changer le statut">
            <form method="POST" action="{{ route('evenements.updateStatus', $evenement) }}" class="space-y-4">
                @csrf @method('PATCH')
                <input type="hidden" name="statut" :value="target">
                <p class="text-sm text-ink-muted">
                    <span class="font-semibold text-ink">{{ $evenement->nom }}</span> passera de
                    <x-bo.status :value="$evenement->statut"/> à
                    @foreach($transitions as $t)
                        <span x-show="target === '{{ $t->value }}'"><x-bo.status :value="$t"/> <span class="block pt-2">{{ $t->description() }}.</span></span>
                    @endforeach
                </p>
                <div x-show="target === 'suspendu'" class="rounded-xl bg-warning-soft p-3 text-sm text-warning">La vente s'arrête immédiatement. Les billets déjà vendus restent valables au scan, rien n'est supprimé.</div>
                <div x-show="target === 'ferme'" class="rounded-xl bg-surface-raised p-3 text-sm text-ink-muted">La vente est terminée définitivement. Le scan reste possible le jour J.</div>
                <div x-show="target === 'archive'" class="rounded-xl bg-surface-raised p-3 text-sm text-ink-muted">L'événement disparaît du site et le scan est désactivé. L'historique financier est conservé.</div>
                <x-bo.field name="motif" type="textarea" label="Motif (facultatif)" placeholder="Ex. : changement de salle, report…"/>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-outline" @click="$dispatch('close-modal', 'statut-{{ $evenement->id }}')">Annuler</button>
                    <button class="btn-primary">Confirmer</button>
                </div>
            </form>
        </x-bo.modal>
    </div>
@endif
