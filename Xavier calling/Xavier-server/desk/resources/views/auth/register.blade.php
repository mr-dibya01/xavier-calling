@extends('layouts.gate')
@section('card')
<p class="gate-kicker-label">Staff account</p>
<h2>Create a staff account</h2>
<p class="gate-kicker">Counsellor access only. An admin must approve you before you can sign in. This is not a student enquiry.</p>
<form class="gate-form" method="post" action="/register">
    @csrf
    <label class="field-label" for="name">Full name</label>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.2"/><path d="M5 19.2c1.4-3 3.8-4.4 7-4.4s5.6 1.4 7 4.4"/></svg>
        <input id="name" name="name" value="{{ old('name') }}" required maxlength="80" autocomplete="name" placeholder="Your name">
    </div>

    <label class="field-label" for="email">Email address</label>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="120" autocomplete="username" placeholder="you@college.local" inputmode="email" spellcheck="false">
    </div>

    <label class="field-label" for="phone">Phone</label>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M11 18h2"/></svg>
        <input id="phone" name="phone" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" placeholder="10-digit mobile">
    </div>

    <label class="field-label" for="password">Password</label>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password" placeholder="At least 12 characters">
    </div>

    <label class="field-label" for="password_confirmation">Confirm password</label>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        <input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" placeholder="Repeat the password">
    </div>

    <button class="gate-btn" type="submit" data-pending="Creating account…">
        <span class="gate-btn-label">Create account</span>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
    </button>
</form>
<p class="gate-switch">Already have an account? <a href="/login">Sign in</a></p>
@endsection
