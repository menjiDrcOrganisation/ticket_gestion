{{-- Contrôle d'accès — thème nuit (charte §06 : « thème sombre pour le mode scan à l'entrée ») --}}
<!DOCTYPE html>
<html lang="fr" class="bg-surface-night">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0A0A0B">
    <title>Scanner · Kimia Ticket</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/kimia-icon-180.png') }}">
    @vite(['resources/css/app.css', 'resources/js/scanner.js'])
    <style>
        #qr-reader { border: 0 !important; }
        #qr-reader video { object-fit: cover; border-radius: 24px; }
        #qr-reader__dashboard, #qr-reader__header_message { display: none !important; }
    </style>
</head>
<body class="min-h-screen bg-surface-night text-[#F5F3F0]">
<div class="mx-auto flex min-h-screen max-w-md flex-col px-4 pb-6 pt-4"
     x-data="kimiaScanner({ eventId: {{ $selectedEventId ?: 'null' }}, previewUrl: '{{ route('scanneur.previewScanne') }}', consumeUrl: '{{ route('scanneur.processScan') }}', csrf: '{{ csrf_token() }}', stats: @js($stats ?? ['entrees' => 0, 'refus' => 0]) })">

    <header class="flex items-center justify-between">
        <img src="{{ asset('brand/kimia-ticket-negatif.png') }}" alt="Kimia Ticket" class="h-[72px] w-auto">
        <div class="flex items-center gap-2">
            <a href="{{ route('scanneur.historique', $selectedEventId ? ['event_id' => $selectedEventId] : []) }}" class="flex h-10 w-10 items-center justify-center rounded-xl bg-surface-night-raised text-[#A3A3A3]" title="Historique"><x-heroicon-o-clock class="h-5 w-5"/></a>
            @if(auth()->user()->isScanneur())
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="flex h-10 w-10 items-center justify-center rounded-xl bg-surface-night-raised text-[#A3A3A3]" title="Déconnexion"><x-heroicon-o-arrow-right-on-rectangle class="h-5 w-5"/></button></form>
            @else
                <a href="{{ auth()->user()->homeRoute() }}" class="flex h-10 items-center gap-1.5 rounded-xl bg-surface-night-raised px-3 text-sm text-[#A3A3A3]"><x-heroicon-o-arrow-left class="h-4 w-4"/> Quitter</a>
            @endif
        </div>
    </header>

    @if($evenements->count() > 1)
        <form method="GET" class="mt-4">
            <select name="event_id" onchange="this.form.submit()" class="w-full rounded-xl border-line-night bg-surface-night-raised py-3 text-sm text-[#F5F3F0] focus:border-kimia-red focus:ring-kimia-red/30">
                @foreach($evenements as $e)<option value="{{ $e->id }}" @selected($selectedEventId === $e->id)>{{ $e->nom }} — {{ $e->statut->label() }}</option>@endforeach
            </select>
        </form>
    @endif

    @if(! $evenement)
        <div class="mt-16 text-center">
            <p class="font-display text-xl font-semibold">Aucun événement attribué</p>
            <p class="mt-2 text-sm text-[#A3A3A3]">Contactez l'organisateur pour obtenir un accès.</p>
        </div>
    @else
        <div class="mt-4 flex items-center justify-between gap-3 rounded-2xl bg-surface-night-raised p-4">
            <div class="min-w-0">
                <p class="truncate font-display font-semibold">{{ $evenement->nom }}</p>
                <p class="text-xs text-[#A3A3A3]">{{ $evenement->date_debut?->translatedFormat('d M Y') }} · {{ $evenement->statut->label() }}</p>
            </div>
            <div class="flex shrink-0 gap-4 text-center">
                <div><p class="font-display text-xl font-bold text-success-night" x-text="stats.entrees"></p><p class="text-[10px] uppercase tracking-wider text-[#A3A3A3]">entrées</p></div>
                <div><p class="font-display text-xl font-bold text-[#FF4D4D]" x-text="stats.refus"></p><p class="text-[10px] uppercase tracking-wider text-[#A3A3A3]">refus</p></div>
            </div>
        </div>

        @unless($evenement->statut->canScan())
            <div class="mt-4 rounded-2xl bg-[#3A0A0A] p-4 text-sm text-[#FF4D4D]">Contrôle désactivé : l'événement est {{ mb_strtolower($evenement->statut->label()) }}.</div>
        @endunless

        {{-- Zone caméra --}}
        <div class="relative mt-4 aspect-square w-full overflow-hidden rounded-ticket bg-black" x-show="state === 'scanning' || state === 'idle' || state === 'loading'">
            <div id="qr-reader" class="h-full w-full"></div>
            <div x-show="state === 'scanning'" class="pointer-events-none absolute inset-[14%] rounded-3xl border-2 border-white/80">
                <span class="absolute inset-x-6 top-1/2 h-0.5 animate-pulse bg-kimia-red"></span>
            </div>
            <div x-show="state === 'idle'" class="absolute inset-0 flex flex-col items-center justify-center gap-4 p-6 text-center">
                <img src="{{ asset('brand/kimia-symbole-rouge.png') }}" class="h-14 opacity-90" alt="">
                <p class="text-sm text-[#A3A3A3]" x-text="cameraError || 'Pointe la caméra vers le QR code du billet.'"></p>
                <button class="btn-primary px-6 py-3 text-base" @click="start()"><x-heroicon-o-camera class="h-5 w-5"/> Scanner</button>
            </div>
            <div x-show="state === 'loading'" class="absolute inset-0 flex items-center justify-center bg-black/70">
                <x-heroicon-o-arrow-path class="h-10 w-10 animate-spin text-white"/>
            </div>
        </div>

        {{-- Aperçu : plusieurs entrées restantes --}}
        <div x-show="state === 'preview'" x-cloak class="mt-4 rounded-ticket bg-surface-night-raised p-6">
            <p class="text-xs font-semibold uppercase tracking-wider text-success-night">Billet valide</p>
            <p class="mt-1 font-display text-2xl font-bold" x-text="result?.billet?.nom"></p>
            <p class="text-sm text-[#A3A3A3]"><span x-text="result?.billet?.categorie"></span> · <span class="font-mono" x-text="result?.billet?.code"></span></p>
            <p class="mt-4 text-sm"><span class="font-display text-3xl font-bold" x-text="result?.billet?.restant"></span> <span class="text-[#A3A3A3]">entrées restantes sur <span x-text="result?.billet?.quantite"></span></span></p>
            <p class="mt-5 text-sm text-[#A3A3A3]">Combien de personnes entrent maintenant ?</p>
            <div class="mt-2 flex items-center gap-3">
                <button class="h-14 w-14 rounded-2xl bg-surface-night text-2xl font-bold" @click="quantite = Math.max(1, quantite - 1)">−</button>
                <div class="flex-1 text-center font-display text-4xl font-bold" x-text="quantite"></div>
                <button class="h-14 w-14 rounded-2xl bg-surface-night text-2xl font-bold" @click="quantite = Math.min(result?.billet?.restant || 1, quantite + 1)">+</button>
            </div>
            <div class="mt-5 grid grid-cols-3 gap-2">
                <button class="btn col-span-1 bg-surface-night py-4 text-[#A3A3A3]" @click="next()">Annuler</button>
                <button class="btn-primary col-span-2 py-4 text-base" @click="consume()">Valider <span x-text="quantite"></span> entrée<span x-show="quantite > 1">s</span></button>
            </div>
        </div>

        {{-- Résultat --}}
        <div x-show="state === 'result'" x-cloak class="mt-4 overflow-hidden rounded-ticket" :class="result?.valid ? 'bg-success-night text-surface-night' : 'bg-kimia-action text-white'">
            <div class="flex flex-col items-center px-6 py-10 text-center">
                <template x-if="result?.valid"><x-heroicon-o-check-circle class="h-20 w-20"/></template>
                <template x-if="!result?.valid"><x-heroicon-o-x-circle class="h-20 w-20"/></template>
                <p class="mt-3 font-display text-3xl font-extrabold" x-text="result?.valid ? 'ENTRÉE OK' : 'REFUSÉ'"></p>
                <p class="mt-2 text-lg font-semibold" x-text="result?.message"></p>
                <p class="mt-1 opacity-80" x-show="result?.billet" x-text="(result?.billet?.nom || '') + ' · ' + (result?.billet?.categorie || '')"></p>
                <p class="mt-1 text-sm opacity-80" x-show="result?.valid && result?.billet?.restant > 0" x-text="result?.billet?.restant + ' entrée(s) encore disponible(s)'"></p>
            </div>
            <button class="w-full bg-black/15 py-5 font-display text-lg font-bold" @click="next()">Scanner le suivant</button>
        </div>

        <form class="mt-4 flex gap-2" @submit.prevent="submitManual()" x-show="state !== 'preview'">
            <input x-model="manualCode" placeholder="Saisir le code (KT-…)" autocapitalize="characters" class="flex-1 rounded-xl border-line-night bg-surface-night-raised py-3 font-mono text-sm uppercase text-[#F5F3F0] placeholder:normal-case placeholder:text-[#A3A3A3] focus:border-kimia-red focus:ring-kimia-red/30">
            <button class="btn bg-surface-night-raised px-4 text-[#F5F3F0]">Vérifier</button>
        </form>

        <div class="mt-5 space-y-2" x-show="history.length" x-cloak>
            <p class="text-xs font-semibold uppercase tracking-wider text-[#A3A3A3]">Session</p>
            <template x-for="(h, i) in history" :key="i">
                <div class="flex items-center gap-3 rounded-xl bg-surface-night-raised px-3 py-2.5 text-sm">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="h.ok ? 'bg-success-night' : 'bg-[#FF4D4D]'"></span>
                    <span class="min-w-0 flex-1 truncate"><span class="font-medium" x-text="h.nom"></span> · <span class="text-[#A3A3A3]" x-text="h.message"></span></span>
                    <span class="text-xs text-[#A3A3A3]" x-text="h.at"></span>
                </div>
            </template>
        </div>
    @endif
</div>
</body>
</html>
