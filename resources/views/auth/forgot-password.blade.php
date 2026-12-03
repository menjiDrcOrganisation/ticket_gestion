@extends('layouts.guest')
@section('title', 'Mot de passe oublié')
@section('content')
    <a href="{{ route('login') }}" class="mb-6 inline-flex items-center gap-1.5 text-sm text-ink-muted hover:text-ink"><x-heroicon-o-arrow-left class="h-4 w-4"/> Connexion</a>
    <h1 class="font-display text-3xl font-bold tracking-tight">Mot de passe oublié</h1>
    <p class="mt-2 text-ink-muted">Indiquez votre adresse : nous vous envoyons un lien pour en choisir un nouveau.</p>
    @if(session('status'))
        <div class="mt-6 rounded-xl bg-success-soft px-4 py-3 text-sm font-medium text-success">{{ session('status') }}</div>
    @endif
    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
        @csrf
        <x-bo.field name="email" type="email" label="Adresse email" required autofocus/>
        <button class="btn-primary w-full py-3">Envoyer le lien</button>
    </form>
@endsection
