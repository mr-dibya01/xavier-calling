@extends('layouts.gate')
@section('card')

<h2>Welcome back</h2>
<p class="gate-kicker">Sign in to your Xavier staff account.</p>
<form class="gate-form" method="post" action="/login">
    @csrf
    <label class="field-label" for="email">Work email</label>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg>
        <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="name@college.local" required autocomplete="username" inputmode="email" spellcheck="false">
        <button class="field-clear" type="button" hidden aria-label="Clear email">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <p class="field-hint" id="email-hint" hidden>Enter a full email, like name@college.local.</p>

    <div class="field-head">
        <label class="field-label" for="password">Password</label>
        <a href="/forgot">Forgot password?</a>
    </div>
    <div class="field">
        <svg class="field-ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        <input id="password" name="password" type="password" placeholder="Enter your password" required autocomplete="current-password">
        <button class="field-eye" type="button" aria-label="Show password" aria-pressed="false" aria-controls="password">
            <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="eye-shut" viewBox="0 0 24 24" aria-hidden="true" hidden><path d="M3 3l18 18"/><path d="M10.6 6.2A10 10 0 0 1 12 6c6 0 10 6 10 6a18 18 0 0 1-3.2 3.6"/><path d="M6.1 6.7C3.6 8.4 2 12 2 12a18 18 0 0 0 7.2 5.4"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
        </button>
    </div>
    <p class="field-hint caps" id="caps-hint" hidden>Caps Lock is on.</p>

    <button class="gate-btn" type="submit" data-pending="Signing in…">
        <span class="gate-btn-label">Sign in</span>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
    </button>

</form>
<p class="gate-switch">New to Xavier? <a href="/register">Create a staff account</a></p>
@endsection
@section('scripts')
<script>
(() => {
  const email = document.getElementById('email');
  const password = document.getElementById('password');
  const hint = document.getElementById('email-hint');
  const caps = document.getElementById('caps-hint');
  const clear = document.querySelector('.field-clear');
  const eye = document.querySelector('.field-eye');
  const open = eye.querySelector('.eye-open');
  const shut = eye.querySelector('.eye-shut');

  const syncClear = () => { clear.hidden = email.value.length === 0; };
  email.addEventListener('input', () => {
    syncClear();
    const bad = email.value.length > 0 && !email.checkValidity();
    hint.hidden = !bad;
    email.closest('.field').classList.toggle('bad', bad);
  });
  clear.addEventListener('click', () => {
    email.value = '';
    hint.hidden = true;
    email.closest('.field').classList.remove('bad');
    syncClear();
    email.focus();
  });

  eye.addEventListener('click', () => {
    const show = password.type === 'password';
    password.type = show ? 'text' : 'password';
    eye.setAttribute('aria-pressed', show ? 'true' : 'false');
    eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    open.hidden = show;
    shut.hidden = !show;
    password.focus();
  });

  const capsOn = (event) => {
    if (!event.getModifierState) return;
    caps.hidden = !event.getModifierState('CapsLock');
  };
  password.addEventListener('keyup', capsOn);
  password.addEventListener('keydown', capsOn);
  password.addEventListener('blur', () => { caps.hidden = true; });
  syncClear();
})();
</script>
@endsection

