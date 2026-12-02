@extends('errors.layout')
@section('code', '419')
@section('title', "Session expirée")
@section('message', $exception?->getMessage() && in_array(419, [403]) && $exception->getMessage() !== '' ? $exception->getMessage() : "Pour votre sécurité, la page a expiré. Rechargez-la puis recommencez.")
