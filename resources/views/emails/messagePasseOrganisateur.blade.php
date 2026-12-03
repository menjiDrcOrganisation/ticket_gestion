@extends('emails.layouts.base')

@section('title', 'Vos accès Kimia Ticket')
@section('heading', 'Votre espace organisateur est prêt')
@section('greeting', 'Bonjour '.$nom_client.',')

@section('content')
    @if($mot_de_passe)
        <p>Votre compte organisateur a été créé. Voici vos identifiants :</p>
        <ul>
            <li><strong>Adresse e-mail :</strong> {{ $email }}</li>
            <li><strong>Mot de passe temporaire :</strong> <span style="font-family:monospace; font-size:15px;">{{ $mot_de_passe }}</span></li>
        </ul>
        <p style="background:#FFE8E8; border-radius:12px; padding:12px 14px; color:#A80000;"><strong>Important :</strong> ce mot de passe temporaire doit être changé lors de votre première connexion.</p>
    @else
        <p>Un événement vous a été attribué. Connectez-vous avec vos identifiants habituels ({{ $email }}).</p>
    @endif

    <p style="text-align:center; margin:22px 0;">
        <a href="{{ route('login') }}" style="display:inline-block; background:#D10000; color:#FFFFFF; text-decoration:none; padding:14px 28px; border-radius:14px;">Se connecter</a>
    </p>

    @include('emails.partials.evenement-scanneur')

    <p>Vos prochains événements seront rattachés à ce même compte.</p>
@endsection
