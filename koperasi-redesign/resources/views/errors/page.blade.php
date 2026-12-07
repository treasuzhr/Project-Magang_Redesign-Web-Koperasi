@extends('layouts.public')

@section('title', $heading.' | Primkop Pullahta Hankam')

@section('content')
<main class="public-error-page page-width">
    <p class="section-eyebrow">{{ $code }}</p>
    <h1>{{ $heading }}</h1>
    <p>{{ $message }}</p>
    <div class="public-error-page__actions">
        <a class="button button--primary" href="{{ route('home') }}">Kembali ke beranda</a>
        @if ($showLogin ?? false)
            <a class="button button--secondary" href="{{ route('login') }}">Masuk</a>
        @endif
    </div>
</main>
@endsection
