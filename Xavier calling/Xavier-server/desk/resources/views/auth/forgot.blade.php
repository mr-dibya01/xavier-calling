@extends('layouts.gate')
@section('card')
<p class="gate-kicker-label">Password help</p>
<h2>Reset a password</h2>
<p class="gate-kicker">This desk does not send reset emails. Ask an admin on Team to create a new login or set a new password for you.</p>
<a class="gate-btn" href="/login">
    <span class="gate-btn-label">Back to sign in</span>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
</a>
@endsection
