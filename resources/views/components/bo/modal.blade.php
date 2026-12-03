{{-- Modale Alpine. Ouverture : $dispatch('open-modal', 'nom') --}}
@props(['name', 'title', 'maxWidth' => 'max-w-lg', 'show' => false])
<div x-data="{ open: @js((bool) $show) }"
     x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true"
     x-on:close-modal.window="if ($event.detail === '{{ $name }}') open = false"
     x-on:keydown.escape.window="open = false"
     x-show="open" x-cloak class="fixed inset-0 z-9999 overflow-y-auto" role="dialog" aria-modal="true">
    <div x-show="open" x-transition.opacity class="fixed inset-0 bg-kimia-noir/60" @click="open = false"></div>
    <div class="relative flex min-h-full items-end justify-center p-4 sm:items-center">
        <div x-show="open" x-transition class="relative w-full {{ $maxWidth }} rounded-2xl bg-white shadow-pop">
            <div class="flex items-center justify-between border-b border-line px-5 py-4">
                <h3 class="font-display text-lg font-semibold">{{ $title }}</h3>
                <button type="button" class="btn-icon" @click="open = false" aria-label="Fermer"><x-heroicon-o-x-mark class="h-5 w-5"/></button>
            </div>
            <div class="p-5">{{ $slot }}</div>
        </div>
    </div>
</div>
