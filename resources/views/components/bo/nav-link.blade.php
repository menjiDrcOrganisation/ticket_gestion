@props(['route', 'match' => null, 'icon' => 'squares-2x2'])
@php($active = request()->routeIs(...(array) ($match ?? $route)))
<a href="{{ route($route) }}" @class(['nav-link group mb-1', 'active' => $active]) @if($active) aria-current="page" @endif>
    <x-dynamic-component :component="'heroicon-o-' . $icon" @class(['h-5 w-5 shrink-0', 'text-kimia-red' => $active, 'text-white/50 group-hover:text-white' => ! $active]) />
    <span>{{ $slot }}</span>
</a>
