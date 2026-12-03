@php($messages = collect(['success' => session('success'), 'error' => session('error'), 'warning' => session('warning'), 'info' => session('info')])->filter())
@foreach($messages as $type => $msg)
    <div x-data="{ show: true }" x-show="show" x-transition
         @class([
            'mb-5 flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm',
            'border-success/20 bg-success-soft text-success' => $type === 'success',
            'border-kimia-action/20 bg-kimia-soft text-kimia-pressed' => $type === 'error',
            'border-warning/20 bg-warning-soft text-warning' => $type === 'warning',
            'border-line bg-white text-ink' => $type === 'info',
         ]) role="status">
        @switch($type)
            @case('success') <x-heroicon-o-check-circle class="mt-0.5 h-5 w-5 shrink-0"/> @break
            @case('error') <x-heroicon-o-x-circle class="mt-0.5 h-5 w-5 shrink-0"/> @break
            @case('warning') <x-heroicon-o-exclamation-triangle class="mt-0.5 h-5 w-5 shrink-0"/> @break
            @default <x-heroicon-o-information-circle class="mt-0.5 h-5 w-5 shrink-0"/>
        @endswitch
        <div class="flex-1 font-medium">{{ $msg }}</div>
        <button @click="show = false" class="opacity-60 hover:opacity-100" aria-label="Fermer"><x-heroicon-o-x-mark class="h-4 w-4"/></button>
    </div>
@endforeach
@if($errors->any() && ! ($noErrorSummary ?? false))
    <div class="mb-5 rounded-2xl border border-kimia-action/20 bg-kimia-soft px-4 py-3 text-sm text-kimia-pressed">
        <div class="flex items-center gap-2 font-semibold"><x-heroicon-o-exclamation-triangle class="h-5 w-5"/> Merci de corriger les points suivants :</div>
        <ul class="ml-7 mt-1 list-disc space-y-0.5">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif
