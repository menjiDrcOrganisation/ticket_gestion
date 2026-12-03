@extends('errors.layout')
@section('code', '429')
@section('title', "Trop de requêtes")
@section('message', $exception?->getMessage() && in_array(429, [403]) && $exception->getMessage() !== '' ? $exception->getMessage() : "Patientez quelques instants avant de réessayer.")
