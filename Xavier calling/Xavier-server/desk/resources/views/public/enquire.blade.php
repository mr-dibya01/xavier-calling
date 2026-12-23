@extends('layouts.app')
@section('content')
<main class="guest">
    <section class="guest-card reveal">
        <div class="kicker">Xavier Hotel Management · Bhubaneswar</div>
        <h1>2026-27 enquiry</h1>
        <p class="muted">Bachelor, Master, Diploma and PG in Hotel Management. 210 seats. This form does not take a fee.</p>
        <div class="guest-actions">
            @if (!empty($callTel))
                <a class="btn" href="tel:+{{ $callTel }}">Call</a>
            @endif
            <a class="btn ghost" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">WhatsApp</a>
        </div>
        <ol class="login-path">
            <li><span>@include('partials.icon', ['name' => 'form'])</span> You send this form, or tap Call or WhatsApp</li>
            <li><span>@include('partials.icon', ['name' => 'bot'])</span> The AI talks only after you tap</li>
            <li><span>@include('partials.icon', ['name' => 'pin'])</span> A counsellor may book a campus visit</li>
        </ol>
        @if (!empty($referrer))
            <p class="muted">Referred by {{ $referrer }}.</p>
        @endif
        @if ($errors->any())
            <div class="errors">{{ $errors->first() }}</div>
        @endif
        <form class="form" method="post" action="/enquire">
            @csrf
            <input type="hidden" name="source" value="{{ $source }}">
            <input type="hidden" name="referredByCode" value="{{ $referredByCode }}">
            <label>Name<input name="name" value="{{ old('name') }}" required></label>
            <label>Mobile<input name="phone" value="{{ old('phone') }}" required></label>
            <label>City<input name="city" value="{{ old('city') }}"></label>
            <label>Course<input name="course" value="{{ old('course', 'Bachelor of Hotel Management') }}"></label>
            <label>12th stream<input name="stream" value="{{ old('stream') }}"></label>
            <label>Language
                <select name="language">
                    <option value="AUTO" {{ old('language', 'AUTO') === 'AUTO' ? 'selected' : '' }}>Auto-detect (Odia / Hindi / English)</option>
                    <option value="OR" {{ old('language') === 'OR' ? 'selected' : '' }}>Odia (ଓଡ଼ିଆ)</option>
                    <option value="HI" {{ old('language') === 'HI' ? 'selected' : '' }}>Hindi (हिन्दी)</option>
                    <option value="EN" {{ old('language') === 'EN' ? 'selected' : '' }}>English</option>
                </select>
            </label>
            <label class="check"><input type="checkbox" name="appearing" value="1"> 12th appearing</label>
            <label class="check"><input type="checkbox" name="parents" value="1"> Parents are part of this decision</label>
            <label class="check consent"><input type="checkbox" name="consent" value="1" required> I agree to a call and WhatsApp from Xavier Hotel Management about the 2026-27 admission. This is not a payment.</label>
            <button class="btn" type="submit">Send enquiry</button>
            <p class="muted" style="margin-top:10px;font-size:12px;text-align:center;">
                <a href="/privacy-policy" target="_blank" rel="noopener">Privacy Policy</a> ·
                <a href="/terms-and-conditions" target="_blank" rel="noopener">Terms &amp; Conditions</a>
            </p>
        </form>
    </section>
</main>
@endsection
