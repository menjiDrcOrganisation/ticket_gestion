@extends('layouts.backoffice')
@section('title', 'Mon profil')
@section('content')
<x-bo.page-header title="Mon profil" :subtitle="$user->roleLabel()"/>
<div class="grid gap-6 lg:grid-cols-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Informations</h2></div>
        <form method="POST" action="{{ route('profile.update') }}" class="card-body space-y-4">
            @csrf @method('PATCH')
            <x-bo.field name="name" label="Nom" :value="$user->name" required/>
            <x-bo.field name="email" type="email" label="Email" :value="$user->email" required/>
            <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
        </form>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Mot de passe</h2></div>
        <form method="POST" action="{{ route('password.update') }}" class="card-body space-y-4">
            @csrf @method('PUT')
            <x-bo.field name="current_password" type="password" label="Mot de passe actuel" error-key="updatePassword.current_password" required autocomplete="current-password"/>
            @error('current_password', 'updatePassword')<p class="error -mt-3">{{ $message }}</p>@enderror
            <x-bo.field name="password" type="password" label="Nouveau mot de passe" required autocomplete="new-password"/>
            @error('password', 'updatePassword')<p class="error -mt-3">{{ $message }}</p>@enderror
            <x-bo.field name="password_confirmation" type="password" label="Confirmation" required autocomplete="new-password"/>
            @if(session('status') === 'password-updated')<p class="text-sm font-medium text-success">Mot de passe modifié.</p>@endif
            <div class="flex justify-end"><button class="btn-dark">Changer le mot de passe</button></div>
        </form>
    </div>
</div>
@endsection
