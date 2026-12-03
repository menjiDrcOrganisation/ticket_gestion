<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('code') · Kimia Ticket</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-kimia-noir p-6 text-white">
    <div class="max-w-md text-center">
        <img src="{{ asset('brand/kimia-symbole-rouge.png') }}" class="mx-auto h-16" alt="">
        <p class="mt-8 font-display text-7xl font-extrabold">@yield('code')</p>
        <h1 class="mt-2 font-display text-2xl font-semibold">@yield('title')</h1>
        <p class="mt-3 text-white/60">@yield('message')</p>
        <a href="{{ auth()->check() ? auth()->user()->homeRoute() : route('login') }}" class="btn-primary mt-8">Retour à l'accueil</a>
    </div>
</body>
</html>
