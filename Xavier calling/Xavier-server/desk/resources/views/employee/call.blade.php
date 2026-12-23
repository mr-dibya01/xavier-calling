@extends('layouts.app')
@section('content')
<p><a class="btn ghost" href="/employee/calls">Back to calls</a></p>
<section class="panel stack">
    @include('partials.transcript-reader', ['turns' => $call->turns, 'isMovoice' => false, 'recording' => $call->recordingUrl])
</section>
@endsection

