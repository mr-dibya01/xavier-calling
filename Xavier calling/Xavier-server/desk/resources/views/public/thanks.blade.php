@extends('layouts.app')
@section('content')
<main class="guest">
    <section class="guest-card reveal tone-leaf">
        <span class="story-ico">@include('partials.icon', ['name' => 'check'])</span>
        <div class="kicker">Xavier Hotel Management</div>
        <h1>{{ $created ? 'Enquiry received' : 'We already have this number' }}</h1>
        <p class="muted">If you opted in, the welcome, brochure, placement video, and fee note are queued. A call is placed only between 9:00 and 20:00 IST. The college does not collect a fee on this page.</p>
        <p><a class="btn" href="/enquire">Send another enquiry</a></p>
    </section>
</main>
@endsection
