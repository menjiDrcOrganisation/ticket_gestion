{{-- Badge pour n'importe quel enum exposant label() et tone() --}}
@props(['value'])
@if($value instanceof \UnitEnum)
    <span {{ $attributes->class('badge-' . $value->tone()) }}>{{ $value->label() }}</span>
@else
    <span {{ $attributes->class('badge-neutral') }}>{{ $value ?: '—' }}</span>
@endif
