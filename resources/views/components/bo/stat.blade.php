@props(['label', 'value', 'hint' => null, 'icon' => null, 'trend' => null, 'trendUnavailable' => null, 'accent' => false])
<div {{ $attributes->class(['card p-5', 'bg-kimia-noir text-white border-kimia-noir' => $accent]) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p @class(['text-sm font-medium', 'text-white/60' => $accent, 'text-ink-muted' => ! $accent])>{{ $label }}</p>
            <p @class(['kpi-value mt-2 truncate', '!text-white' => $accent])>{{ $value }}</p>
        </div>
        @if($icon)
            <span @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', 'bg-white/10 text-kimia-red' => $accent, 'bg-kimia-soft text-kimia-action' => ! $accent])>
                <x-dynamic-component :component="'heroicon-o-' . $icon" class="h-5 w-5"/>
            </span>
        @endif
    </div>
    @if($hint !== null || $trend !== null || $trendUnavailable !== null)
        <div class="mt-3 flex items-center gap-2 text-xs">
            @if($trend !== null)
                <span @class(['inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold',
                    'bg-success-soft text-success' => $trend >= 0, 'bg-kimia-soft text-kimia-text' => $trend < 0])>
                    @if($trend >= 0)<x-heroicon-m-arrow-trending-up class="h-3.5 w-3.5"/>@else<x-heroicon-m-arrow-trending-down class="h-3.5 w-3.5"/>@endif
                    {{ $trend > 0 ? '+' : '' }}{{ $trend }} %
                </span>
            @elseif($trendUnavailable !== null)
                <span class="text-ink-muted">{{ $trendUnavailable }}</span>
            @endif
            @if($hint)<span @class(['text-white/50' => $accent, 'text-ink-muted' => ! $accent])>{{ $hint }}</span>@endif
        </div>
    @endif
</div>
