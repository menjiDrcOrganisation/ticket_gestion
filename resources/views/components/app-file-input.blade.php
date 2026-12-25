{{-- Sélecteur de fichier aux règles partagées avec la validation serveur (config/uploads.php, branche dev),
     avec aperçu d'image et contrôle côté navigateur du format et de la taille. --}}
@props(['name' => null, 'id' => null, 'type' => null, 'label' => null, 'required' => false, 'disabled' => false, 'accept' => null, 'preview' => null])
@php
    $fileId = $id ?? $name;
    $typeFichier = $type ? \App\Support\TypeFichier::get($type) : ($name ? \App\Support\TypeFichier::pourChamp($name) : null);
    $accept ??= $typeFichier?->accept();
    $estImage = $typeFichier && collect($typeFichier->extensions)->every(fn ($e) => in_array($e, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true));
@endphp
<div {{ $attributes->only('class') }} x-data="{ apercu: @js($preview), erreur: '' }">
    @if($label)<label for="{{ $fileId }}" class="label">{{ $label }} @if($required)<span class="text-kimia-text">*</span>@endif</label>@endif
    <label class="flex cursor-pointer items-center gap-4 rounded-xl border border-dashed p-4 transition hover:border-ink/30" :class="erreur ? 'border-kimia-text' : 'border-line'">
        @if($estImage)
            <template x-if="apercu"><img :src="apercu" data-event-image class="h-20 w-20 rounded-lg object-cover" alt="Aperçu"></template>
            <span x-show="!apercu" class="flex h-20 w-20 shrink-0 items-center justify-center rounded-lg bg-surface-raised"><x-heroicon-o-camera class="h-7 w-7 text-ink-muted"/></span>
        @else
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-surface-raised"><x-heroicon-o-paper-clip class="h-6 w-6 text-ink-muted"/></span>
        @endif
        <span class="text-sm text-ink-muted">
            @if($typeFichier)Formats acceptés : {{ $typeFichier->formatsLisibles() }} — {{ $typeFichier->tailleLisible() }} maximum.@endif
            <br><span class="font-medium text-kimia-text">Choisir un fichier</span>
        </span>
        <input type="file" class="sr-only"
            @if($fileId) id="{{ $fileId }}" @endif
            @if($name) name="{{ $name }}" @endif
            @if($accept) accept="{{ $accept }}" @endif
            @if($typeFichier)
                data-extensions="{{ implode(',', $typeFichier->extensions) }}"
                data-max-octets="{{ $typeFichier->maxOctets }}"
                data-message-format="{{ $typeFichier->messageFormat() }}"
                data-message-taille="{{ $typeFichier->messageTaille() }}"
            @endif
            @required($required) @disabled($disabled)
            @change="
                const f = $event.target.files[0], d = $event.target.dataset; erreur = '';
                if (f && d.extensions) {
                    const ext = f.name.includes('.') ? f.name.split('.').pop().toLowerCase() : '';
                    if (!d.extensions.split(',').includes(ext)) erreur = d.messageFormat;
                    else if (f.size > Number(d.maxOctets)) erreur = d.messageTaille;
                }
                if (erreur) { $event.target.value = ''; apercu = @js($preview); return; }
                apercu = f ? URL.createObjectURL(f) : @js($preview);
            ">
    </label>
    <p class="error" x-show="erreur" x-text="erreur" x-cloak role="alert"></p>
    @if($name)@error($name)<p class="error">{{ $message }}</p>@enderror @endif
</div>
