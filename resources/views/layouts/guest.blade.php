<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0A0A0B">
    <title>@yield('title', 'Connexion') · Kimia Ticket</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('brand/kimia-icon-180.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white">
<div class="grid min-h-screen lg:grid-cols-2">
    <div class="relative hidden overflow-hidden bg-kimia-noir lg:flex lg:flex-col lg:justify-between lg:p-12">
        {{-- Arcs de construction : filets blancs fins, un arc rouge (charte §05) --}}
        <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 600 800" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <g fill="none" stroke="#FFFFFF" stroke-opacity="0.08" stroke-width="1">
                <circle cx="90" cy="120" r="220"/><circle cx="90" cy="120" r="320"/><circle cx="90" cy="120" r="440"/>
                <line x1="0" y1="560" x2="600" y2="160"/><line x1="0" y1="700" x2="600" y2="300"/>
            </g>
            <path d="M 90 -320 A 440 440 0 0 1 530 120" fill="none" stroke="#FF0000" stroke-width="3"/>
        </svg>
        <img src="{{ asset('brand/kimia-ticket-negatif.png') }}" alt="Kimia Ticket" class="relative h-24 w-auto self-start">
        <div class="relative">
            <p class="font-display text-5xl font-extrabold leading-[1.05] text-white">SCANNE.<br>ENTRE.<br><span class="text-kimia-red">VIBRE.</span></p>
            <p class="mt-6 max-w-sm text-white/60">Back-office de la billetterie Kimia Ticket : événements, ventes, paiements Mobile Money et contrôle d'accès.</p>
        </div>
        <p class="relative text-xs text-white/30">© {{ date('Y') }} Kimia Ticket · Menji DRC × JOEL II TRAVELS · Kinshasa</p>
    </div>
    <div class="flex items-center justify-center p-6 sm:p-12">
        <div class="w-full max-w-md">
            <img src="{{ asset('brand/kimia-ticket-couleur.png') }}" alt="Kimia Ticket" class="mb-10 h-20 w-auto lg:hidden">
            @yield('content')
        </div>
    </div>
</div>
</body>
</html>
