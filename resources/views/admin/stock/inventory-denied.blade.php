@extends('admin.layouts.app')

@section('title', 'Inventaires')
@section('heading', 'Inventaires')
@section('subheading', 'Fonctionnalité réservée')

@section('content')
<section class="card" role="alert">
    <div class="empty" style="padding: 40px 20px; text-align: center">
        <h2 style="margin: 0 0 10px">Accès non autorisé</h2>
        <p style="margin: 0 0 6px">Vos ressources ne vous permettent pas d’accéder à cette fonctionnalité.</p>
        <p style="margin: 0">Contactez l’administrateur : <a class="link" href="mailto:{{ $owner }}"><b>{{ $owner }}</b></a></p>
        <p style="margin: 20px 0 0"><a href="{{ route('admin.stock.index') }}" class="btn btn-light">Retour au stock</a></p>
    </div>
</section>
@endsection
