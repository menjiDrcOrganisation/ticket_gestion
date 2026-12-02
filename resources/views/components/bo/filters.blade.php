{{-- Barre de filtres en GET --}}
@props(['action' => null])
<form method="GET" action="{{ $action ?? url()->current() }}" {{ $attributes->merge(['class' => 'flex flex-wrap items-end gap-3 border-b border-line px-5 py-4']) }}>
    {{ $slot }}
    <div class="flex gap-2">
        <button class="btn-dark btn-sm h-[42px] px-4"><x-heroicon-o-funnel class="h-4 w-4"/> Filtrer</button>
        @if(count(request()->except('page')))
            <a href="{{ $action ?? url()->current() }}" class="btn-ghost btn-sm h-[42px]">Effacer</a>
        @endif
    </div>
</form>
