@props(['title' => 'Rien à afficher', 'icon' => 'inbox-arrow-down'])
<div class="flex flex-col items-center justify-center px-6 py-14 text-center">
    <span class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-surface-raised text-ink-muted">
        <x-dynamic-component :component="'heroicon-o-' . $icon" class="h-7 w-7"/>
    </span>
    <p class="font-display font-semibold text-ink">{{ $title }}</p>
    @if(trim($slot))<p class="mt-1 max-w-sm text-sm text-ink-muted">{{ $slot }}</p>@endif
</div>
