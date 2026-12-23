@extends('layouts.app')
@section('content')
@php
    $canUseAi = $movoiceCalls !== null && \App\Services\Movoice::ready();
    $statusLabel = [
        'NEW' => 'New', 'CONTACTED' => 'Contacted', 'INTERESTED' => 'Interested', 'FOLLOW_UP' => 'Follow-up',
        'TRANSFERRED' => 'Transferred', 'NOT_INTERESTED' => 'Not interested', 'ENROLLED' => 'Admitted', 'CLOSED' => 'Closed',
    ];
    $scoreLabel = ['HOT' => 'Hot', 'WARM' => 'Warm', 'COLD' => 'Cold', 'UNQUALIFIED' => 'Unqualified'];
    $languageLabel = ['AUTO' => 'Auto', 'OR' => 'Odia', 'HI' => 'Hindi', 'EN' => 'English'];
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
    $classLine = $lead->studyLevel ?: ($lead->appearing ? '12 appearing' : null);
    if ($lead->percentage !== null && $classLine) {
        $classLine .= ' · '.$lead->percentage.'%';
    } elseif ($lead->percentage !== null) {
        $classLine = $lead->percentage.'%';
    }
    $interestLine = $lead->interested === true ? 'Yes' : ($lead->interested === false ? 'No' : null);
    $facts = [
        ['course', 'Course', $lead->courseInterest],
        ['interest', 'Interest', $interestLine],
        ['class', 'Class', $classLine],
        ['stream', 'Stream', $lead->stream],
        ['parents', 'Parents', $lead->parentDecision],
        ['fee', 'Fee talk', $lead->budgetComfort],
        ['intake', 'Intake', $lead->intakeYear],
        ['time', 'Best time', $lead->bestTime],
    ];
    $captured = collect($facts)->filter(fn ($fact) => filled($fact[2]))->count();
    $stepDone = [
        1 => filled($lead->name) && filled($lead->phone),
        2 => filled($lead->courseInterest) || filled($lead->stream) || filled($lead->percentage),
        3 => filled($lead->source),
        4 => $notes->isNotEmpty(),
        5 => $lead->visits->isNotEmpty(),
        6 => $lead->followUps->isNotEmpty(),
    ];
    $stepMeta = [
        1 => ['Contact', 'Name and phone'],
        2 => ['Studies', 'Course and class'],
        3 => ['Desk', 'Status and owner'],
        4 => ['Notes', 'What to remember'],
        5 => ['Visit', 'Campus time'],
        6 => ['Follow-up', 'Next call'],
    ];
    $meta = collect([$lead->city, $lead->courseInterest, \App\Support\Desk::sourceLabel($lead->source), $lead->owner?->name])->filter()->implode(' · ');
@endphp
<div class="lf">
    <a class="lf-back" href="/employee/leads">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M15 18l-6-6 6-6"/></svg>
        Back to leads
    </a>

    <header class="lf-hero">
        <div class="lf-who">
            <i class="lf-ava">{{ $initials($lead->name) }}</i>
            <div>
                <h2>{{ $lead->name }}</h2>
                <p>{{ $pretty($lead->phone) }}{{ $meta ? ' · '.$meta : '' }}</p>
                <div class="lf-chips">
                    <span class="lead-state {{ strtolower((string) $lead->status) }}">{{ $statusLabel[$lead->status] ?? $lead->status }}</span>
                    <span class="lead-score {{ strtolower((string) $lead->score) }}">{{ $scoreLabel[$lead->score] ?? $lead->score }}</span>
                    <span class="lf-chip">{{ $languageLabel[$lead->language] ?? $lead->language }}</span>
                    @if ($lead->consent)
                        <span class="lf-chip ok">Consent to call</span>
                    @else
                        <span class="lf-chip">No call consent</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="lf-tools">
            <div class="lf-tools-row">
                <form class="lf-dial" method="post" action="/employee/leads/{{ $lead->id }}/movoice"
                      onsubmit="if (!confirm('Start a Movoice AI call to this student now?')) return false; this.querySelector('button').disabled = true">
                    @csrf
                    <button class="lf-btn lf-btn-ai" type="submit" @disabled(! $canUseAi || ! $lead->consent)>
                        @include('partials.icon', ['name' => 'bot']) Call with AI
                    </button>
                </form>
                <form class="lf-dial" method="post" action="/employee/leads/{{ $lead->id }}/dial">
                    @csrf
                    <button class="lf-btn lf-btn-phone" type="submit">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.5 2.1L8 9.6a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2z"/></svg>
                        Call phone
                    </button>
                </form>
                <a class="lf-btn lf-btn-edit" href="#student-file">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4 11.5-11.5z"/></svg>
                    Edit file
                </a>
            </div>
            <div class="lf-tools-row lf-tools-row-2">
                @if (auth()->user()->isAdmin())
                    <form class="lf-assign" method="post" action="/employee/leads/{{ $lead->id }}/assign">
                        @csrf
                        <select name="ownerId" aria-label="Assign lead to counsellor" onchange="this.form.submit()">
                            <option value="">Unassigned</option>
                            @foreach ($counsellors as $counsellor)
                                <option value="{{ $counsellor->id }}" @selected($lead->ownerId === $counsellor->id)>{{ $counsellor->name }}</option>
                            @endforeach
                        </select>
                    </form>
                @endif
                <form method="post" action="/employee/leads/{{ $lead->id }}/delete" onsubmit="return confirm('Delete this lead? Notes, visits and follow-ups go with it.')">
                    @csrf
                    <button class="lf-btn lf-btn-del" type="submit" aria-label="Delete lead" title="Delete lead">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M8 7l1 12h6l1-12"/></svg>
                    </button>
                </form>
            </div>
            <small class="lf-tools-note">{{ ! $lead->consent ? 'Consent required' : ($canUseAi ? 'Movoice · Test' : 'Movoice setup pending') }} · One staff call. Not a campaign.</small>
        </div>
    </header>

    @include('employee.movoice-calls')
    <nav class="lf-rail" aria-label="Lead steps">
        @foreach ($stepMeta as $number => [$title, $hint])
            <button class="lf-rail-step {{ $number === 1 ? 'on' : '' }}" type="button" data-go="{{ $number }}">
                <i class="{{ $stepDone[$number] ? 'done' : '' }}">{{ $stepDone[$number] ? '✓' : $number }}</i>
                <span><strong>Step {{ $number }}</strong><em>{{ $title }}</em><small>{{ $hint }}</small></span>
            </button>
        @endforeach
    </nav>

    <div class="lf-quote">
        <div class="lf-editor">
            <form class="lf-file" id="student-file" method="post" action="/employee/leads/{{ $lead->id }}">
                @csrf
                <section class="lf-pane on" data-step="1">
                <header class="lf-pane-h">
                    <div><p>Step 1</p><h3>Contact</h3></div>
                    <button class="task-add" type="submit">Save file</button>
                </header>
                <div class="lf-fields">
                    <label>Name<input name="name" value="{{ old('name', $lead->name) }}" required></label>
                    <label>Phone<input name="phone" value="{{ old('phone', $lead->phone) }}" required></label>
                    <label>Email<input name="email" value="{{ old('email', $lead->email) }}" placeholder="Optional"></label>
                    <label>City<input name="city" value="{{ old('city', $lead->city) }}"></label>
                    <label>Parent phone<input name="parentPhone" value="{{ old('parentPhone', $lead->parentPhone) }}"></label>
                    <label>Language
                        <select name="language">
                            @foreach ($languageLabel as $code => $label)
                                <option value="{{ $code }}" @selected(old('language', $lead->language) === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <footer class="lf-pane-foot">
                    <small>Updated {{ \App\Support\Desk::ago($lead->updatedAt) }} · Fill studies &amp; desk tabs next</small>
                    <div class="lf-jump-group">
                        <button class="lf-jump" type="button" data-jump="2">Next: Studies →</button>
                    </div>
                </footer>
                </section>
                <section class="lf-pane" data-step="2" hidden>
                <header class="lf-pane-h">
                    <div><p>Step 2</p><h3>Studies</h3></div>
                    <button class="task-add" type="submit">Save file</button>
                </header>
                <div class="lf-fields">
                    <label>Course<input name="courseInterest" value="{{ old('courseInterest', $lead->courseInterest) }}"></label>
                    <label>Class<input name="studyLevel" value="{{ old('studyLevel', $lead->studyLevel) }}" placeholder="12th stream"></label>
                    <label>Stream<input name="stream" value="{{ old('stream', $lead->stream) }}"></label>
                    <label>Interest
                        <select name="interested">
                            <option value="" @selected(old('interested', $lead->interested === null ? '' : ($lead->interested ? '1' : '0')) === '')>Not yet</option>
                            <option value="1" @selected(old('interested', $lead->interested === null ? '' : ($lead->interested ? '1' : '0')) === '1')>Yes</option>
                            <option value="0" @selected(old('interested', $lead->interested === null ? '' : ($lead->interested ? '1' : '0')) === '0')>No</option>
                        </select>
                    </label>
                    <label>Parents<input name="parentDecision" value="{{ old('parentDecision', $lead->parentDecision) }}"></label>
                    <label>Fee talk<input name="budgetComfort" value="{{ old('budgetComfort', $lead->budgetComfort) }}"></label>
                    <label>Percentage<input name="percentage" type="number" step="0.01" min="0" max="100" value="{{ old('percentage', $lead->percentage) }}"></label>
                    <label>Entrance<input name="entranceExam" value="{{ old('entranceExam', $lead->entranceExam) }}"></label>
                    <label>Intake<input name="intakeYear" value="{{ old('intakeYear', $lead->intakeYear) }}"></label>
                    <label>Best time<input name="bestTime" value="{{ old('bestTime', $lead->bestTime) }}"></label>
                </div>
                <footer class="lf-pane-foot">
                    <small>Saved changes update the preview immediately</small>
                    <div class="lf-jump-group">
                        <button class="lf-jump" type="button" data-jump="1">← Contact</button>
                        <button class="lf-jump" type="button" data-jump="3">Next: Desk →</button>
                    </div>
                </footer>
                </section>
                <section class="lf-pane" data-step="3" hidden>
                <header class="lf-pane-h">
                    <div><p>Step 3</p><h3>Desk</h3></div>
                    <button class="task-add" type="submit">Save file</button>
                </header>
                <div class="lf-fields">
                    <label>Source<input name="source" value="{{ old('source', $lead->source) }}" required></label>
                    <label>Status
                        <select name="status">
                            @foreach ($statusLabel as $code => $label)
                                <option value="{{ $code }}" @selected(old('status', $lead->status) === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Score
                        <select name="score">
                            @foreach ($scoreLabel as $code => $label)
                                <option value="{{ $code }}" @selected(old('score', $lead->score) === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if (auth()->user()->isAdmin())
                        <label>Owner
                            <select name="ownerId">
                                <option value="">Unassigned</option>
                                @foreach ($counsellors as $counsellor)
                                    <option value="{{ $counsellor->id }}" @selected(old('ownerId', $lead->ownerId) === $counsellor->id)>{{ $counsellor->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                </div>
                <div class="lf-foot">
                    <label class="check"><input type="checkbox" name="appearing" value="1" @checked(old('appearing', $lead->appearing))> Class 12 appearing</label>
                    <label class="check"><input type="checkbox" name="consent" value="1" @checked(old('consent', $lead->consent))> Consent to call</label>
                </div>
                <footer class="lf-pane-foot">
                    <small>Manage notes, campus visits &amp; follow-ups in Steps 4–6</small>
                    <div class="lf-jump-group">
                        <button class="lf-jump" type="button" data-jump="2">← Studies</button>
                        <button class="lf-jump" type="button" data-jump="6">Follow-ups →</button>
                    </div>
                </footer>
                </section>
            </form>

            <section class="lf-pane lf-card" data-step="4" hidden>
                <div class="lf-card-h"><h3>Notes</h3></div>
                <form class="lf-side-form" method="post" action="/employee/leads/{{ $lead->id }}/notes">
                    @csrf
                    <label>Add a note<textarea name="body" required placeholder="What should the next person know?"></textarea></label>
                    <button class="task-add" type="submit">Save note</button>
                </form>
                <div class="lf-scroll">
                @forelse ($notes as $note)
                    <article class="lf-item">
                        <p class="lf-item-h"><strong>{{ $note->author->name ?? 'Desk' }}</strong><time>{{ \App\Support\Desk::ist($note->createdAt) }}</time></p>
                        <p class="lf-note">{{ $note->body }}</p>
                        <div class="lf-row-acts">
                            <details>
                                <summary>Edit</summary>
                                <form method="post" action="/employee/leads/{{ $lead->id }}/notes/{{ $note->id }}">
                                    @csrf
                                    <textarea name="body" required>{{ $note->body }}</textarea>
                                    <button class="task-add" type="submit">Save note</button>
                                </form>
                            </details>
                            <form method="post" action="/employee/leads/{{ $lead->id }}/notes/{{ $note->id }}/delete" onsubmit="return confirm('Delete this note?')">
                                @csrf
                                <button class="lf-del" type="submit">Delete</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <p class="lf-empty">No notes yet.</p>
                @endforelse
                </div>
            </section>

            <section class="lf-pane lf-card" data-step="5" hidden>
                <div class="lf-card-h"><h3>Campus visit</h3></div>
                <form class="lf-side-form" method="post" action="/employee/leads/{{ $lead->id }}/visit">
                    @csrf
                    <label>Visit time<input type="datetime-local" name="scheduledAt" required></label>
                    <button class="task-add" type="submit">Book visit</button>
                </form>
                @forelse ($lead->visits as $visit)
                    <article class="lf-item">
                        <p class="lf-item-h"><span class="lf-chip">{{ $visit->status }}</span><time>{{ $visit->scheduledAt ? \App\Support\Desk::ist($visit->scheduledAt) : 'Time not set' }}</time></p>
                        <div class="lf-row-acts">
                            <details>
                                <summary>Edit</summary>
                                <form method="post" action="/employee/visits/{{ $visit->id }}">
                                    @csrf
                                    <input type="datetime-local" name="scheduledAt" value="{{ $visit->scheduledAt?->timezone('Asia/Kolkata')->format('Y-m-d\TH:i') }}" required>
                                    <button class="task-add" type="submit">Save visit</button>
                                </form>
                            </details>
                            <form method="post" action="/employee/visits/{{ $visit->id }}/delete" onsubmit="return confirm('Delete this visit?')">
                                @csrf
                                <button class="lf-del" type="submit">Delete</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <p class="lf-empty">No visit booked yet.</p>
                @endforelse
                @if ($lead->status === 'ENROLLED')
                    <div class="lf-admit">
                        <strong>Seat confirmed</strong>
                        <p>Referral code <b>{{ $lead->referralCode }}</b></p>
                        <a href="{{ url('/r/'.$lead->referralCode) }}" target="_blank" rel="noopener">{{ url('/r/'.$lead->referralCode) }}</a>
                    </div>
                @else
                    <form method="post" action="/employee/leads/{{ $lead->id }}/admit">
                        @csrf
                        <button class="lf-quiet" type="submit">Mark admitted</button>
                    </form>
                @endif
            </section>

            <section class="lf-pane lf-card" data-step="6" hidden>
                <div class="lf-card-h"><h3>Follow-ups &amp; History</h3></div>
                @if (auth()->user()->canAccess('desk.followups'))
                    <form class="lf-side-form" method="post" action="/employee/follow-ups">
                        @csrf
                        <input type="hidden" name="leadId" value="{{ $lead->id }}">
                        <label>Follow-up reason<input name="reason" required placeholder="Why call again (e.g. Fee breakdown, Campus visit)"></label>
                        <label>Counsellor note<textarea name="note" rows="2" placeholder="Important context or action note for the call">{{ old('note') }}</textarea></label>
                        <label>Previous context<textarea name="previousContext" rows="2" placeholder="Previous discussion / call summary">{{ old('previousContext', $leadContextPreview ?? '') }}</textarea></label>
                        @include('partials.follow-up-slot')
                        <button class="task-add" type="submit">Schedule follow-up</button>
                    </form>
                @endif

                @php
                    $nowIst = \Illuminate\Support\Carbon::now('Asia/Kolkata');
                    $nowUtc = \Illuminate\Support\Carbon::now();
                    $openFollows = $lead->followUps->filter(fn ($item) => $item->isOpen())->sortBy('dueAt')->values();
                    $timelineFollows = $lead->followUps->sortByDesc(fn ($item) => $item->dueAt?->getTimestamp() ?? 0)->values();
                    $defaultNextDate = $nowIst->copy()->addDay()->toDateString();
                    $openingHour = sprintf('%02d:00', \App\Services\FollowUpSchedule::hours()[0]);
                @endphp

                @if ($openFollows->isNotEmpty())
                    <h4 class="lf-subhead">Open Follow-ups ({{ $openFollows->count() }})</h4>
                    <div class="lf-scroll">
                        @foreach ($openFollows as $item)
                            @php
                                $whenIst = $item->dueAt?->copy()->timezone('Asia/Kolkata');
                                $eff = $item->effectiveStatus($nowUtc);
                                $badgeClass = $item->sectionBucket($nowIst);
                            @endphp
                            <article class="lf-item lf-item-{{ $badgeClass }}">
                                <p class="lf-item-h">
                                    <span class="fu-state {{ $badgeClass }}">{{ $eff === 'OVERDUE' ? 'Overdue' : ($badgeClass === 'today' ? 'Due Today' : 'Pending') }}</span>
                                    <time>{{ \App\Support\Desk::ist($item->dueAt) }} IST</time>
                                </p>
                                <p class="lf-note"><strong>{{ $item->reason }}</strong></p>
                                @if (filled($item->note ?? null))
                                    <p class="fu-note-box"><strong>Note:</strong> {{ $item->note }}</p>
                                @endif
                                @if (filled($item->previousContext ?? null))
                                    <p class="fu-context-inline"><strong>Context:</strong> {{ $item->previousContext }}</p>
                                @endif
                                <small>{{ \App\Services\FollowUpSchedule::summary($item) }}@if($item->counsellor) · {{ $item->counsellor->name }}@endif</small>

                                @if (auth()->user()->canAccess('desk.followups'))
                                    <div class="lf-row-acts">
                                        <details>
                                            <summary>Complete</summary>
                                            <form method="post" action="/employee/follow-ups/{{ $item->id }}/done">
                                                @csrf
                                                <textarea name="resolutionNote" rows="2" placeholder="Completion / outcome note"></textarea>
                                                <label class="check" style="margin:6px 0;"><input type="checkbox" name="scheduleNext" value="1" class="lf-next-check"> Schedule next follow-up</label>
                                                <div class="lf-next-box" hidden>
                                                    <input type="date" name="nextDueAt" value="{{ $defaultNextDate }}" min="{{ $nowIst->toDateString() }}">
                                                    <input type="time" name="nextDueTime" value="{{ $openingHour }}">
                                                    <input name="nextReason" placeholder="Next follow-up reason">
                                                    <textarea name="nextNote" rows="2" placeholder="Note for next follow-up"></textarea>
                                                    <input type="hidden" name="nextAutoCall" value="0">
                                                    <label class="check"><input type="checkbox" name="nextAutoCall" value="1"> AI call + WhatsApp reminder</label>
                                                </div>
                                                <button class="task-add" type="submit">Mark Completed</button>
                                            </form>
                                        </details>
                                        <details>
                                            <summary>Edit</summary>
                                            <form method="post" action="/employee/follow-ups/{{ $item->id }}">
                                                @csrf
                                                <input name="reason" value="{{ $item->reason }}" required>
                                                <textarea name="note" rows="2" placeholder="Counsellor note">{{ $item->note }}</textarea>
                                                <input type="date" name="dueAt" value="{{ $whenIst?->format('Y-m-d') }}" required>
                                                <input type="time" name="dueTime" value="{{ $whenIst?->format('H:i') }}" required>
                                                <input type="hidden" name="autoCall" value="0">
                                                <label class="check"><input type="checkbox" name="autoCall" value="1" @checked($item->autoCall)> AI call + WhatsApp reminder</label>
                                                <button class="task-add" type="submit">Save Changes</button>
                                            </form>
                                        </details>
                                        <details>
                                            <summary>Reschedule</summary>
                                            <form method="post" action="/employee/follow-ups/{{ $item->id }}/reschedule">
                                                @csrf
                                                <input type="date" name="dueAt" value="{{ $defaultNextDate }}" min="{{ $nowIst->toDateString() }}" required>
                                                <input type="time" name="dueTime" value="{{ $whenIst?->format('H:i') ?? $openingHour }}" required>
                                                <input name="reason" value="{{ $item->reason }}" placeholder="Reason">
                                                <textarea name="resolutionNote" rows="2" placeholder="Why rescheduled?"></textarea>
                                                <textarea name="note" rows="2" placeholder="New counsellor note">{{ $item->note }}</textarea>
                                                <input type="hidden" name="autoCall" value="0">
                                                <label class="check"><input type="checkbox" name="autoCall" value="1" @checked($item->autoCall)> AI call + WhatsApp reminder</label>
                                                <button class="task-add" type="submit">Reschedule</button>
                                            </form>
                                        </details>
                                        <details>
                                            <summary style="color:#be123c;">Cancel</summary>
                                            <form method="post" action="/employee/follow-ups/{{ $item->id }}/cancel">
                                                @csrf
                                                <input name="cancelReason" placeholder="Reason for cancelling">
                                                <button class="lf-del" type="submit">Confirm Cancel</button>
                                            </form>
                                        </details>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @else
                    <p class="lf-empty">No open follow-ups.</p>
                @endif

                <h4 class="lf-subhead">Complete Follow-up Timeline ({{ $timelineFollows->count() }})</h4>
                <div class="lf-timeline">
                    @forelse ($timelineFollows as $tl)
                        @php
                            $tlBucket = $tl->sectionBucket($nowIst);
                            $tlEff = $tl->effectiveStatus($nowUtc);
                        @endphp
                        <article class="lf-tl-item is-{{ $tlBucket }}">
                            <header>
                                <span class="fu-state {{ $tlBucket }}">{{ $tlEff }}</span>
                                <time>Due {{ \App\Support\Desk::ist($tl->dueAt) }} IST</time>
                            </header>
                            <strong>{{ $tl->reason }}</strong>
                            @if (filled($tl->note ?? null))
                                <p class="lf-tl-note"><b>Counsellor note:</b> {{ $tl->note }}</p>
                            @endif
                            @if (filled($tl->previousContext ?? null))
                                <p class="lf-tl-ctx"><b>Previous context:</b> {{ $tl->previousContext }}</p>
                            @endif
                            @if (filled($tl->resolutionNote ?? null))
                                <p class="lf-tl-res"><b>Outcome:</b> {{ $tl->resolutionNote }}</p>
                            @endif
                            <footer>
                                <small>
                                    Counsellor: {{ $tl->counsellor->name ?? 'Unassigned' }}
                                    @if ($tl->parent) · From: {{ \App\Support\Desk::ist($tl->parent->dueAt) }}@endif
                                    @if ($tl->rescheduledTo) · Rescheduled to: {{ \App\Support\Desk::ist($tl->rescheduledTo->dueAt) }}@endif
                                    @if ($tl->completedAt) · Completed: {{ \App\Support\Desk::ist($tl->completedAt) }}@endif
                                    @if ($tl->rescheduledAt) · Rescheduled: {{ \App\Support\Desk::ist($tl->rescheduledAt) }}@endif
                                    @if ($tl->cancelledAt) · Cancelled: {{ \App\Support\Desk::ist($tl->cancelledAt) }}@endif
                                </small>
                            </footer>
                        </article>
                    @empty
                        <p class="lf-empty">No follow-up history recorded for this student yet.</p>
                    @endforelse
                </div>
            </section>

        </div>

        <aside class="lf-review" id="lf-preview">
            <header class="lf-review-top">
                <p id="lf-step-label">Step 1 · Live preview</p>
                <h3>Student review</h3>
                <strong>{{ $lead->name }}</strong>
                <small>{{ $pretty($lead->phone) }}@if ($lead->city) · {{ $lead->city }}@endif</small>
            </header>
            <div class="lf-review-body">
                @php($leadSummaryNote = \App\Services\CallSummary::forLead($lead, $movoiceCalls ?? null, $messages ?? null))
                <div class="lf-summary-note" style="background:#f0f7ff;border-left:3px solid #2563eb;padding:10px 12px;border-radius:8px;margin-bottom:12px;font-size:13px;line-height:1.45;color:#0f172a;">
                    <strong style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#1d4ed8;margin-bottom:4px;">Call &amp; Lead Summary</strong>
                    <span>{{ $leadSummaryNote }}</span>
                </div>
                @foreach ($facts as [$key, $label, $value])
                    <div class="lf-review-row {{ filled($value) ? 'filled' : '' }}" data-fact="{{ $key }}">
                        <span>{{ $label }}</span>
                        <b class="{{ filled($value) ? '' : 'empty' }}">{{ filled($value) ? $value : 'Not yet' }}</b>
                    </div>
                @endforeach
                <p class="lf-review-mins">First 5 minutes</p>
                <ol class="lf-mini">
                    @foreach ($minute0 as $item)
                        <li class="{{ $item['tone'] }}"><i>{{ $loop->iteration }}</i><span>{{ $item['label'] }}</span><b>{{ $item['status'] }}</b></li>
                    @endforeach
                    <li class="{{ $firstDial['tone'] }}"><i>5</i><span>Voice call</span><b>{{ $firstDial['label'] }}</b></li>
                </ol>
            </div>
            <footer class="lf-review-foot">
                <span>Captured</span>
                <strong id="lf-captured">{{ $captured }} of {{ count($facts) }}</strong>
            </footer>
        </aside>
    </div>
</div>
@endsection
@section('scripts')
<script>
(function () {
    var form = document.getElementById('student-file');
    var preview = document.getElementById('lf-preview');
    if (!form || !preview) return;
    function field(name) {
        var el = form.elements[name];
        if (!el) return '';
        if (el.tagName === 'SELECT') {
            var option = el.options[el.selectedIndex];
            return option ? option.text.trim() : '';
        }
        return String(el.value || '').trim();
    }
    function paint(key, value) {
        var card = preview.querySelector('[data-fact="' + key + '"]');
        if (!card) return;
        var label = card.querySelector('b');
        var empty = !value;
        card.classList.toggle('filled', !empty);
        card.classList.toggle('empty', empty);
        label.classList.toggle('empty', empty);
        label.textContent = empty ? 'Not yet' : value;
    }
    function refresh() {
        paint('course', field('courseInterest'));
        var level = field('studyLevel');
        var pct = field('percentage');
        var klass = level;
        if (pct && klass) klass += ' · ' + pct + '%';
        else if (pct) klass = pct + '%';
        if (!klass && form.elements.appearing && form.elements.appearing.checked) klass = '12 appearing';
        paint('class', klass);
        var interest = form.elements.interested;
        paint('interest', interest && interest.value !== '' ? field('interested') : '');
        paint('stream', field('stream'));
        paint('parents', field('parentDecision'));
        paint('fee', field('budgetComfort'));
        paint('intake', field('intakeYear'));
        paint('time', field('bestTime'));
        var count = preview.querySelectorAll('.lf-review-row.filled').length;
        var total = preview.querySelectorAll('.lf-review-row').length;
        var cap = document.getElementById('lf-captured');
        if (cap) cap.textContent = count + ' of ' + total + ' captured';
    }
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
})();
(function () {
    function show(step) {
        document.querySelectorAll('.lf-editor [data-step]').forEach(function (pane) {
            var on = pane.getAttribute('data-step') === String(step);
            pane.hidden = !on;
            pane.classList.toggle('on', on);
        });
        document.querySelectorAll('[data-go]').forEach(function (button) {
            button.classList.toggle('on', button.getAttribute('data-go') === String(step));
        });
        var label = document.getElementById('lf-step-label');
        if (label) label.textContent = 'Step ' + step + ' · Live preview';
    }
    document.querySelectorAll('[data-go], [data-jump]').forEach(function (button) {
        button.addEventListener('click', function () {
            show(button.getAttribute('data-go') || button.getAttribute('data-jump'));
        });
    });
})();
</script>
<script>
(function () {
    var box = document.getElementById('lf-player');
    if (!box) return;
    var dataNode = document.getElementById('lf-player-data');
    var calls = [];
    try { calls = JSON.parse(dataNode.textContent || '[]'); } catch (e) { calls = []; }
    var pick = box.querySelector('.lf-pick');
    var button = box.querySelector('.lf-play');
    var state = box.querySelector('.lf-listen-state');
    var audio = null;
    var token = 0;
    function current() {
        var id = pick ? pick.value : (calls[0] && calls[0].id);
        return calls.find(function (call) { return call.id === id; }) || calls[0];
    }
    function stop() {
        token += 1;
        if (audio) { audio.pause(); audio = null; }
        if (window.speechSynthesis) window.speechSynthesis.cancel();
        box.classList.remove('on');
        if (state) state.textContent = 'Tap once. The words stay hidden.';
    }
    function speak(call, mark) {
        if (!window.speechSynthesis) {
            if (state) state.textContent = 'Listening is not available in this browser';
            box.classList.remove('on');
            return;
        }
        var index = 0;
        var next = function () {
            if (mark !== token) return;
            var lines = call.lines || [];
            if (index >= lines.length) { stop(); return; }
            var text = String(lines[index++] || '');
            var utter = new SpeechSynthesisUtterance(text);
            utter.lang = /[\u0B00-\u0B7F]/.test(text) ? 'or-IN' : (/[\u0900-\u097F]/.test(text) ? 'hi-IN' : 'en-IN');
            utter.rate = 1;
            utter.onend = next;
            utter.onerror = stop;
            window.speechSynthesis.speak(utter);
        };
        next();
    }
    button.addEventListener('click', function () {
        if (box.classList.contains('on')) { stop(); return; }
        var call = current();
        if (!call) return;
        stop();
        token += 1;
        var mark = token;
        box.classList.add('on');
        if (call.src) {
            if (state) state.textContent = 'Playing the recording';
            audio = new Audio(call.src);
            audio.addEventListener('ended', stop);
            audio.play().catch(function () {
                if (state) state.textContent = 'This recording could not play';
                box.classList.remove('on');
            });
            return;
        }
        if (state) state.textContent = 'Playing';
        speak(call, mark);
    });
    pick?.addEventListener('change', stop);
})();
document.querySelectorAll('.lf-next-check').forEach(function (checkbox) {
    checkbox.addEventListener('change', function () {
        var box = checkbox.closest('form')?.querySelector('.lf-next-box');
        if (!box) return;
        box.hidden = !checkbox.checked;
        box.querySelectorAll('input[name="nextDueAt"], input[name="nextReason"]').forEach(function (inp) {
            inp.required = checkbox.checked;
        });
    });
});
</script>
@endsection

