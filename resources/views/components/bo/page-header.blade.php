@props(['title', 'subtitle' => null, 'back' => null])
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        @if($back)
            <a href="{{ $back }}" class="mb-2 inline-flex items-center gap-1.5 text-sm text-ink-muted hover:text-ink"><x-heroicon-o-arrow-left class="h-4 w-4"/> Retour</a>
        @endif
        <h1 class="truncate font-display text-2xl font-bold tracking-tight text-ink md:text-[28px]">{{ $title }}</h1>
        @if($subtitle)<p class="mt-1 text-sm text-ink-muted">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
