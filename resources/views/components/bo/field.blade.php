{{-- Champ de formulaire : <x-bo.field name="nom" label="Nom" required /> --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'errorKey' => null])
@php($key = $errorKey ?? str_replace(['[', ']'], ['.', ''], $name))
<div {{ $attributes->only('class')->merge(['class' => '']) }}>
    @if($label)<label for="f-{{ $key }}" class="label">{{ $label }} @if($attributes->has('required'))<span class="text-kimia-text">*</span>@endif</label>@endif
    @if($type === 'textarea')
        <textarea id="f-{{ $key }}" name="{{ $name }}" rows="3" {{ $attributes->except('class')->class(['input', 'input-error' => $errors->has($key)]) }}>{{ old($key, $value) }}</textarea>
    @else
        <input id="f-{{ $key }}" type="{{ $type }}" name="{{ $name }}" @if($type !== 'file' && $type !== 'password') value="{{ old($key, $value) }}" @endif {{ $attributes->except('class')->class(['input', 'input-error' => $errors->has($key)]) }}>
    @endif
    @if($help)<p class="help">{{ $help }}</p>@endif
    @error($key)<p class="error">{{ $message }}</p>@enderror
</div>
