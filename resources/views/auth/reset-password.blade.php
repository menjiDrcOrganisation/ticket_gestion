@extends('layouts.guest')
@section('title', 'Nouveau mot de passe')
@section('content')
    <h1 class="font-display text-3xl font-bold tracking-tight">Nouveau mot de passe</h1>
    <p class="mt-2 text-ink-muted">8 caractères minimum, avec des lettres et des chiffres.</p>
    <form method="POST" action="{{ route('password.store') }}" class="mt-8 space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-bo.field name="email" type="email" label="Adresse email" :value="$request->email" required/>
        <x-bo.field name="password" type="password" label="Nouveau mot de passe" required autocomplete="new-password"/>
        <x-bo.field name="password_confirmation" type="password" label="Confirmation" required autocomplete="new-password"/>
        <button class="btn-primary w-full py-3">Enregistrer</button>
    </form>
@endsection
