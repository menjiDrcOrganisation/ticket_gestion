@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => null, 'errorKey' => null])
@php($key = $errorKey ?? str_replace(['[', ']'], ['.', ''], $name))
@php($current = (string) old($key, $value instanceof \BackedEnum ? $value->value : $value))
<div {{ $attributes->only('class') }}>
    @if($label)<label for="f-{{ $key }}" class="label">{{ $label }} @if($attributes->has('required'))<span class="text-kimia-text">*</span>@endif</label>@endif
    <select id="f-{{ $key }}" name="{{ $name }}" {{ $attributes->except('class')->class(['input pr-9', 'input-error' => $errors->has($key)]) }}>
        @if($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach($options as $v => $l)
            <option value="{{ $v }}" @selected($current === (string) $v)>{{ $l }}</option>
        @endforeach
        {{ $slot }}
    </select>
    @error($key)<p class="error">{{ $message }}</p>@enderror
</div>
