@extends('errors.layout')
@section('code', '500')
@section('title', "Erreur serveur")
@section('message', $exception?->getMessage() && in_array(500, [403]) && $exception->getMessage() !== '' ? $exception->getMessage() : "Un incident technique est survenu. L'équipe est prévenue.")
