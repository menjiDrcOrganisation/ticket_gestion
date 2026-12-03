@extends('errors.layout')
@section('code', '413')
@section('title', 'Fichier trop volumineux')
@section('message', $message ?? 'Le fichier envoyé dépasse la taille autorisée.')
