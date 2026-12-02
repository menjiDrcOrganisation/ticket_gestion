@extends('errors.layout')
@section('code', '403')
@section('title', "Accès refusé")
@section('message', $exception?->getMessage() && in_array(403, [403]) && $exception->getMessage() !== '' ? $exception->getMessage() : "Vous n'avez pas les droits pour cette page. Si c'est une erreur, contactez l'administration.")
