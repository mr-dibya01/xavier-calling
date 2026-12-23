@extends('layouts.app')
@php
    $pretty = function (?string $phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '91') && strlen($digits) > 10) {
            $rest = substr($digits, 2);

            return '+91 '.substr($rest, 0, 5).' '.substr($rest, 5);
        }

        return $phone ?: '—';
    };
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
    $from = ! empty($report['from']) ? \Illuminate\Support\Carbon::parse($report['from'])->timezone('Asia/Kolkata') : null;
    $to = ! empty($report['to']) ? \Illuminate\Support\Carbon::parse($report['to'])->timezone('Asia/Kolkata') : null;
    $built = ! empty($report['builtAt']) ? \Illuminate\Support\Carbon::parse($report['builtAt'])->timezone('Asia/Kolkata') : null;
@endphp
@section('top')
    <form method="post" action="/employee/morning">
        @csrf
        <button class="task-add" type="submit">Build report and message the team</button>
    </form>
@endsection
@section('content')
@if (! $report)
    <section class="morn-brief">
        <small>Morning brief</small>
        <h2>No brief yet.</h2>
        <p>Build it once. The desk will say what happened overnight, and only what needs a person.</p>
    </section>
@else
    @php
        $calls = (int) ($report['nightCalls'] ?? 0);
        $answered = (int) ($report['aiAnswered'] ?? 0);
        $hot = (int) ($report['hotLeads'] ?? 0);
        $visits = (int) ($report['visitsToConfirm'] ?? 0);
        $missed = max(0, $calls - $answered);
        if ($calls === 0 && $hot === 0 && $visits === 0) {
            $headline = 'Nothing is waiting.';
            $line = 'No night calls, no hot students, and no visit left without a time.';
        } elseif ($calls === 0) {
            $headline = 'The night line stayed quiet.';
            $line = 'Nobody called. Start with the students already on the desk.';
        } elseif ($missed === 0) {
            $headline = $answered === 1 ? 'One night call. It was answered.' : $answered.' night calls. All of them were answered.';
            $line = 'Open a call below only if the next step is still yours.';
        } else {
            $headline = $missed === 1 ? 'One night call was not answered.' : $missed.' night calls were not answered.';
            $line = $answered.' of '.$calls.' stayed on the line.';
        }
        $needs = collect($report['rows'] ?? [])->filter(function ($row) {
            $status = strtoupper((string) ($row['status'] ?? ''));
            $said = trim((string) ($row['transcript'] ?? ''));
            $next = trim((string) ($row['next'] ?? ''));
            $generic = $next === '' || $next === 'Counsellor reviews the call.';
            $done = in_array($status, ['COMPLETED', 'IN_PROGRESS'], true);

            return ! $done || $said !== '' || ! $generic;
        })->values();
    @endphp
    <section class="morn-brief">
        <small>{{ $from && $to ? $from->format('D, d M · h:i A').' – '.$to->format('h:i A') : 'Overnight' }}</small>
        <h2>{{ $headline }}</h2>
        <p>{{ $line }}</p>
        @if ($hot > 0 || $visits > 0)
            <div class="morn-do">
                @if ($hot > 0)
                    <a href="/employee/leads?score=HOT">
                        <b>{{ $hot }}</b>
                        <span>{{ $hot === 1 ? 'Hot student. Call them first.' : 'Hot students. Call them first.' }}</span>
                    </a>
                @endif
                @if ($visits > 0)
                    <a href="/employee/visits?bucket=requested">
                        <b>{{ $visits }}</b>
                        <span>{{ $visits === 1 ? 'Visit still has no time.' : 'Visits still have no time.' }}</span>
                    </a>
                @endif
            </div>
        @endif
    </section>
    @if ($needs->isNotEmpty())
        <section class="morn-calls">
            <h3>Only these calls need you</h3>
            @foreach ($needs as $row)
                @php
                    $said = trim((string) ($row['transcript'] ?? ''));
                    $next = trim((string) ($row['next'] ?? ''));
                    $note = $said !== '' ? \Illuminate\Support\Str::limit($said, 180) : ($next !== '' ? $next : 'No note from the call.');
                    $status = str_replace('_', ' ', ucfirst(strtolower((string) ($row['status'] ?? 'call'))));
                @endphp
                <article class="morn-call">
                    <div>
                        <i>{{ $initials($row['name'] ?? '') }}</i>
                        <div>
                            <strong>{{ $row['name'] ?? 'Unknown' }}</strong>
                            <small>{{ $pretty($row['phone'] ?? '') }} · {{ $status }}</small>
                        </div>
                    </div>
                    <p>{{ $note }}</p>
                </article>
            @endforeach
        </section>
    @endif
    <p class="morn-foot">
        @if ($built)Built {{ $built->format('d M, h:i A') }} IST. @endif
        Building again also sends this brief on WhatsApp to counsellors who are on duty.
    </p>
@endif
@endsection
