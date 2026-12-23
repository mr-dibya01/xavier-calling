@props(['kicker' => '', 'icon' => 'spark', 'tone' => 'leaf', 'title'])
<header {{ $attributes->merge(['class' => 'page-banner tone-'.$tone]) }}>
    <span class="badge">@include('partials.icon', ['name' => $icon])</span>
    <div class="banner-copy">
        @if ($kicker !== '')<div class="kicker">{{ $kicker }}</div>@endif
        <h1>{{ $title }}</h1>
        @isset($blurb)<p class="muted">{{ $blurb }}</p>@endisset
    </div>
    @isset($actions)<div class="banner-actions">{{ $actions }}</div>@endisset
</header>
