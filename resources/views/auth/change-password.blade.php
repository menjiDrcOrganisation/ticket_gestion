@extends('layouts.guest')
@section('title', 'Nouveau mot de passe')
@section('content')
    <h1 class="font-display text-3xl font-bold tracking-tight">Choisissez votre mot de passe</h1>
    <p class="mt-2 text-ink-muted">Vous êtes connecté avec un mot de passe temporaire. Remplacez-le pour accéder à votre espace.</p>

    <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5">
        @csrf @method('PUT')
        <div>
            <label for="current_password" class="label">Mot de passe temporaire</label>
            <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="input @error('current_password', 'updatePassword') input-error @enderror">
            @error('current_password', 'updatePassword')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="label">Nouveau mot de passe</label>
            <input id="password" name="password" type="password" required autocomplete="new-password" class="input @error('password', 'updatePassword') input-error @enderror">
            <p class="help">8 caractères minimum, avec des lettres et des chiffres, différent du mot de passe temporaire.</p>
            @error('password', 'updatePassword')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="label">Confirmation</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
        </div>
        <button class="btn-primary w-full py-3">Enregistrer et continuer</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button class="text-sm text-ink-muted hover:text-ink">Se déconnecter</button>
    </form>
@endsection
