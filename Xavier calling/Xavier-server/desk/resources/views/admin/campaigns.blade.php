@extends('layouts.app')
@php
    $running = $campaigns->where('status', 'RUNNING')->count();
    $paused = $campaigns->where('status', 'PAUSED')->count();
@endphp
@section('content')
<div class="camp-board">
    <section class="col-hero">
        <div>
            <small>Calling</small>
            <h2>Campaigns on the college line</h2>
            <p>Start or pause a campaign here. Pending, dialing, and failed jobs sit in the queue. Test numbers and leads without consent stay off the outbound line.</p>
        </div>
        <div class="col-hero-side">
            <b>{{ $running }}</b>
            <span>{{ $running === 1 ? 'campaign running' : 'campaigns running' }}</span>
            <em>{{ $jobs->count() }} jobs still in the queue</em>
        </div>
    </section>

    <section class="camp-stats">
        <article class="rem-stat blue"><span>@include('partials.icon', ['name' => 'megaphone'])</span><div><small>Campaigns</small><b>{{ $campaigns->count() }}</b><em>On the desk</em></div></article>
        <article class="rem-stat green"><span>@include('partials.icon', ['name' => 'phone'])</span><div><small>Running</small><b>{{ $running }}</b><em>Can queue calls</em></div></article>
        <article class="rem-stat amber"><span>@include('partials.icon', ['name' => 'clock'])</span><div><small>Paused</small><b>{{ $paused }}</b><em>Not dialing</em></div></article>
        <article class="rem-stat rose"><span>@include('partials.icon', ['name' => 'pulse'])</span><div><small>Queue</small><b>{{ $jobs->count() }}</b><em>Pending, dialing, or failed</em></div></article>
    </section>

    <div class="camp-list">
        @forelse ($campaigns as $campaign)
            @php $live = $campaign->status === 'RUNNING'; @endphp
            <article class="camp-card {{ strtolower((string) $campaign->status) }}">
                <div>
                    <b class="lead-state {{ strtolower((string) $campaign->status) }}">{{ ucfirst(strtolower((string) $campaign->status)) }}</b>
                    <strong>{{ $campaign->name }}</strong>
                    <p>{{ $campaign->audience }} · {{ $campaign->concurrency }} at a time</p>
                </div>
                <form method="post" action="/admin/campaigns/{{ $campaign->id }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ $live ? 'PAUSED' : 'RUNNING' }}">
                    <button class="{{ $live ? 'camp-pause' : 'camp-start' }}" type="submit">{{ $live ? 'Pause' : 'Start' }}</button>
                </form>
            </article>
        @empty
            <article class="camp-empty">
                <span>@include('partials.icon', ['name' => 'megaphone'])</span>
                <div>
                    <strong>No campaign on the line</strong>
                    <p>A campaign shows here once it exists. Start sends calls only between 9:00 and 20:00, and only when the student agreed.</p>
                </div>
            </article>
        @endforelse
    </div>

    <section class="camp-sheet">
        <header>
            <h2>Dial queue</h2>
            <p>{{ $jobs->count() }} {{ $jobs->count() === 1 ? 'job' : 'jobs' }} waiting, dialing, or stuck.</p>
        </header>
        <div class="camp-jobs">
            @forelse ($jobs as $job)
                @php
                    $state = strtolower((string) $job->status);
                    $name = $job->lead->name ?? 'Unknown';
                    $parts = preg_split('/\s+/', trim($name)) ?: [];
                    $initials = strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
                    $kind = ['CAMPAIGN' => 'Campaign', 'FOLLOW_UP' => 'Follow-up', 'MANUAL' => 'Manual'][$job->kind] ?? $job->kind;
                @endphp
                <article class="camp-job {{ $state }}">
                    <i>{{ $initials }}</i>
                    <div>
                        <strong>{{ $name }}</strong>
                        <p>{{ $kind }}@if ($job->campaign) · {{ $job->campaign->name }}@endif</p>
                    </div>
                    <b class="lead-state {{ $state }}">{{ ucfirst($state) }}</b>
                    <em>{{ $job->attempts }} {{ $job->attempts === 1 ? 'try' : 'tries' }}</em>
                    <small>{{ \App\Support\Desk::dialNote($job->lastError) ?: 'Ready for the next attempt' }}</small>
                </article>
            @empty
                <article class="camp-empty quiet">
                    <span>@include('partials.icon', ['name' => 'check'])</span>
                    <div>
                        <strong>Queue is clear</strong>
                        <p>Nothing is waiting to dial.</p>
                    </div>
                </article>
            @endforelse
        </div>
    </section>
</div>
@endsection
