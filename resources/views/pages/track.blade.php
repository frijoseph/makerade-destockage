@extends('layouts.app')
@section('title', 'Suivi de commande')

@section('content')
@php $title = 'Suivre ma commande'; $sub = 'Saisissez votre numéro de commande ou le téléphone utilisé lors de l’achat pour suivre ou régler vos commandes.'; @endphp
@include('partials.page-head')
<section class="container section tight">
    <form class="cform track reveal" id="trackForm" novalidate>
        <div class="row2">
            <label>Numéro de commande <em>(ou téléphone)</em><input name="number" placeholder="{{ \App\Models\Order::exampleNumber() }}" autocomplete="off"></label>
            <label>Téléphone <em>(ou numéro de commande)</em> <x-phone-input name="phone" /></label>
        </div>
        <p class="checkout-err" data-form-error role="alert" hidden></p>
        <button class="btn btn-primary btn-lg">Suivre la commande</button>
    </form>
    <div class="track-result" id="trackResult" hidden>
    </div>
</section>
@endsection
