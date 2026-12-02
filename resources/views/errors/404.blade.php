@extends('errors.layout')
@section('code', '404')
@section('title', "Page introuvable")
@section('message', $exception?->getMessage() && in_array(404, [403]) && $exception->getMessage() !== '' ? $exception->getMessage() : "Ce lien ne mène nulle part, ou l'élément a été supprimé.")
