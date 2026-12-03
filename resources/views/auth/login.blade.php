@extends('layouts.guest')
@section('title', 'Connexion')
@section('content')
    <h1 class="font-display text-3xl font-bold tracking-tight">Connexion</h1>
    <p class="mt-2 text-ink-muted">Accédez à votre espace de gestion Kimia Ticket.</p>

    @if(session('status'))
        <div class="mt-6 rounded-xl bg-success-soft px-4 py-3 text-sm font-medium text-success">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5" x-data="{ show: false }">
        @csrf
        <x-bo.field name="email" type="email" label="Adresse email" required autofocus autocomplete="username" placeholder="vous@exemple.com"/>
        <div>
            <div class="mb-1.5 flex items-center justify-between">
                <label for="f-password" class="label mb-0">Mot de passe</label>
                <a href="{{ route('password.request') }}" class="text-sm font-medium text-kimia-text hover:underline">Mot de passe oublié ?</a>
            </div>
            <div class="relative">
                <input id="f-password" :type="show ? 'text' : 'password'" name="password" required autocomplete="current-password" class="input pr-11">
                <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-muted hover:text-ink" aria-label="Afficher le mot de passe">
                    <x-heroicon-o-eye class="h-5 w-5"/>
                </button>
            </div>
            @error('password')<p class="error">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 text-sm text-ink-muted">
            <input type="checkbox" name="remember" class="rounded border-line text-kimia-action focus:ring-kimia-action/30"> Rester connecté
        </label>
        <button class="btn-primary w-full py-3 text-base">Se connecter</button>
    </form>
    <p class="mt-8 text-center text-xs text-ink-muted">Vous organisez un événement ? Les accès sont créés par l'équipe Kimia Ticket.</p>
@endsection
