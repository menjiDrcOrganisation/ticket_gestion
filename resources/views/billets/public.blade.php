{{-- Billet mobile : même modèle que le PDF officiel (variantes standard / vip / invitation) --}}
@php
    $v = $ticket['variant'];
    $dark = $v === 'vip';
    $badge = match ($v) { 'vip' => 'bg-white text-kimia-noir', 'invitation' => 'bg-kimia-noir text-white', default => 'bg-[#E10600] text-white' };
    $pay = match ($v) { 'vip' => 'bg-[#1F1F23]', 'invitation' => 'bg-[#FDECEC]', default => 'bg-[#F4F4F6]' };
    $label = $dark ? 'text-[#8C8C93]' : 'text-[#6E6E76]';
    $line = $dark ? 'border-[#2B2B30]' : 'border-[#ECECEF]';
    $annule = $billet->statut === \App\Enums\BilletStatut::ANNULE;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0A0A0B">
    <title>Billet {{ $ticket['event_name'] }} · Kimia Ticket</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/kimia-icon-180.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#EEEFF3]">
<main class="mx-auto max-w-[420px] px-4 py-6">
    <article @class(['relative overflow-hidden rounded-[28px] shadow-pop', 'bg-[#111113] text-white' => $dark, 'bg-white text-kimia-noir' => ! $dark])>
        {{-- En-tête --}}
        <header class="relative aspect-[540/300] bg-cover bg-center text-white" style="background-image: url('{{ asset('brand/billet/header-' . $v . '.png') }}')">
            <div class="absolute inset-x-5 top-5 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2"><img src="{{ asset('brand/kimia-symbole-blanc.png') }}" class="h-6" alt=""><span class="text-[10px] font-bold uppercase tracking-[0.18em]">Billet électronique</span></div>
                <span class="truncate rounded-full border border-white/45 px-3 py-1 text-[10px] font-bold tracking-wider">#{{ $ticket['code'] }}</span>
            </div>
            <div class="absolute inset-x-5 bottom-4">
                <div class="flex items-end justify-between gap-3">
                    <h1 class="font-display text-[26px] font-bold uppercase leading-none">{{ $ticket['event_name'] }}</h1>
                    <span class="shrink-0 rounded-md px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider {{ $badge }}">{{ $ticket['badge'] }}</span>
                </div>
                <p class="mt-2 text-xs font-medium">{{ $ticket['subtitle'] }}</p>
            </div>
        </header>

        {{-- Informations --}}
        <div class="px-5 pt-5">
            <div class="grid grid-cols-3 gap-2 border-b pb-4 {{ $line }}">
                <div><p class="text-[9px] font-semibold uppercase tracking-[0.16em] {{ $label }}">Date</p><p class="mt-1 text-[15px] font-bold">{{ $ticket['date_courte'] }}</p></div>
                <div><p class="text-[9px] font-semibold uppercase tracking-[0.16em] {{ $label }}">Heure</p><p class="mt-1 text-[15px] font-bold">{{ $ticket['event_time'] }}</p></div>
                <div><p class="text-[9px] font-semibold uppercase tracking-[0.16em] {{ $label }}">Places</p><p class="mt-1 text-sm font-semibold">{{ $ticket['places'] }}</p></div>
            </div>
            <div class="border-b py-4 {{ $line }}"><p class="text-[9px] font-semibold uppercase tracking-[0.16em] {{ $label }}">Lieu</p><p class="mt-1 text-sm font-semibold">{{ $ticket['lieu'] }}</p></div>
            <div class="flex justify-between gap-3 py-4">
                <div class="min-w-0"><p class="text-[9px] font-semibold uppercase tracking-[0.16em] {{ $label }}">Titulaire</p><p class="mt-1 truncate text-lg font-bold">{{ $ticket['user_name'] }}</p></div>
                <div class="w-1/3"><p class="text-[9px] font-semibold uppercase tracking-[0.16em] {{ $label }}">Catégorie</p><p class="mt-1 text-sm font-semibold">{{ $ticket['categorie'] }}</p></div>
            </div>
        </div>

        {{-- Perforation --}}
        <p class="text-center text-[8px] font-medium uppercase tracking-[0.2em] {{ $dark ? 'text-[#76767D]' : 'text-[#9A9AA1]' }}">Détachez-moi · Contrôle à l'entrée</p>
        <div class="relative my-3 h-5">
            <span class="absolute -left-2.5 top-0 h-5 w-5 rounded-full bg-[#EEEFF3]"></span>
            <span class="absolute inset-x-5 top-1/2 border-t-2 border-dashed {{ $dark ? 'border-[#3A3A40]' : 'border-[#D9D9DE]' }}"></span>
            <span class="absolute -right-2.5 top-0 h-5 w-5 rounded-full bg-[#EEEFF3]"></span>
        </div>

        {{-- QR --}}
        <div class="flex flex-col items-center px-5">
            @if($annule)
                <div class="w-full rounded-2xl bg-kimia-soft px-4 py-10 text-center font-semibold text-kimia-text">Billet annulé (remboursé).<br>Il n'est plus valable.</div>
            @else
                <div class="rounded-2xl border border-[#E6E6EA] bg-white p-2"><img src="{{ $ticket['qr_logo_url'] }}" alt="QR code du billet" class="h-60 w-60" style="image-rendering: pixelated;"></div>
                <p class="mt-4 text-[11px] font-bold uppercase tracking-[0.16em] text-[#E10600]">Présente ce code à l'entrée</p>
                <p class="mt-1 text-xs {{ $label }}">ID unique : {{ $ticket['code'] }}</p>
                @if($billet->entreesConsommees() > 0)
                    <p class="mt-2 rounded-full bg-warning-soft px-3 py-1 text-xs font-semibold text-warning">{{ $billet->entreesConsommees() }} entrée(s) déjà utilisée(s) sur {{ $billet->quantite }}</p>
                @endif
            @endif
        </div>

        {{-- Paiement --}}
        <div class="mx-3 mt-5 grid grid-cols-3 gap-2 rounded-2xl px-3 py-3 {{ $pay }}">
            <div><p class="text-[8px] font-semibold uppercase tracking-[0.14em] {{ $label }}">Prix payé</p><p class="mt-1 text-xs font-bold">{{ $ticket['prix_paye'] }}</p></div>
            <div><p class="text-[8px] font-semibold uppercase tracking-[0.14em] {{ $label }}">Paiement</p><p class="mt-1 text-xs font-bold">{{ $ticket['paiement'] }}</p></div>
            <div><p class="text-[8px] font-semibold uppercase tracking-[0.14em] {{ $label }}">Acheté le</p><p class="mt-1 text-xs font-bold">{{ $ticket['achete_le'] }}</p></div>
        </div>

        {{-- Pied --}}
        <footer class="flex items-center justify-between gap-3 px-5 pb-5 pt-4">
            <div class="flex items-center gap-2">
                <img src="{{ asset('brand/kimia-symbole-rouge.png') }}" class="h-6" alt="">
                <div><p class="text-[11px] font-bold">Billet sécurisé Kimia Ticket</p><p class="text-[9px] {{ $label }}">Personnel · non transférable</p></div>
            </div>
            <div class="text-right"><p class="text-[11px] font-bold text-[#E10600]">{{ $ticket['site'] }}</p><p class="text-[9px] {{ $label }}">WhatsApp {{ $ticket['whatsapp'] }}</p></div>
        </footer>
    </article>

    <a href="{{ URL::signedRoute('billets.public.pdf', ['code' => $billet->code_billet]) }}" class="btn-primary mt-6 w-full py-3.5 text-base">Télécharger le PDF</a>
    <p class="mt-4 text-center text-xs text-ink-muted">Augmente la luminosité de ton écran au contrôle.</p>
</main>
</body>
</html>
