@extends('layouts.app')
@section('content')
<main class="guest">
    <section class="guest-card reveal tone-indigo">
        <span class="story-ico">@include('partials.icon', ['name' => 'qr'])</span>
        <div class="kicker">School seminar</div>
        <h1>Enquiry QR</h1>
        <p class="muted">Students scan this for the 2026-27 form. It is the same enquiry, marked as a seminar.</p>
        <div class="qr-box">{!! $svg !!}</div>
        <p><a href="{{ $url }}">{{ $url }}</a></p>
    </section>
</main>
@endsection
