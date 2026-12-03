@extends('errors.layout')
@section('code', '503')
@section('title', "Maintenance")
@section('message', $exception?->getMessage() && in_array(503, [403]) && $exception->getMessage() !== '' ? $exception->getMessage() : "Kimia Ticket revient dans quelques minutes.")
