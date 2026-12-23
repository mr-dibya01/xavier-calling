@php
    $when = $row->due?->copy()->timezone('Asia/Kolkata');
    $tone = $tones[abs(crc32($row->name)) % count($tones)];
    [$bg, $fg] = explode('|', $tone);
    $digits = preg_replace('/\D+/', '', (string) $row->phone) ?? '';
    $stateLabel = [
        'overdue' => 'Overdue',
        'today' => 'Due Today',
        'upcoming' => 'Upcoming',
        'later' => 'Upcoming',
        'completed' => 'Completed',
        'done' => 'Completed',
        'rescheduled' => 'Rescheduled',
        'cancelled' => 'Cancelled',
    ];
    $defaultNextDate = now('Asia/Kolkata')->addDay()->toDateString();
    $openingHour = sprintf('%02d:00', \App\Services\FollowUpSchedule::hours()[0]);
    $rowCounsellors = $counsellors ?? collect();
@endphp
<article class="fu-row is-{{ $row->bucket }}" data-follow-id="{{ $row->id }}" data-status="{{ $row->effectiveStatus }}">
    <div class="fu-main">
        <div class="fu-top">
            <div class="fu-who">
                <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($row->name) }}</i>
                <div>
                    <a href="/employee/leads/{{ $row->leadId }}"><strong>{{ $row->name }}</strong></a>
                    <small>{{ $pretty($row->phone) }}</small>
                </div>
            </div>
            <div class="fu-badges">
                <b class="fu-kind {{ \Illuminate\Support\Str::slug($row->kind) }}">{{ $row->kind }}</b>
                <b class="fu-state {{ $row->bucket }}">{{ $stateLabel[$row->bucket] ?? $row->effectiveStatus }}</b>
            </div>
        </div>

        <p class="fu-place">
            @if ($row->city)<span>@include('partials.icon', ['name' => 'pin']) {{ $row->city }}</span>@endif
            @if ($row->city && $row->course)<em class="fu-sep">·</em>@endif
            <span>{{ $row->course ?: '—' }}</span>
        </p>

        <p class="fu-reason">{{ $row->reason }}</p>

        @if ($row->note !== '')
            <div class="fu-note-box">
                <strong>Counsellor note:</strong> {{ $row->note }}
            </div>
        @endif

        @if ($row->previousContext !== '')
            <details class="fu-context-box">
                <summary>Previous context</summary>
                <p>{{ $row->previousContext }}</p>
            </details>
        @endif

        @if ($row->parentId || $row->rescheduledToId || $row->resolutionNote !== '')
            <div class="fu-outcome-box">
                @if ($row->parentId)
                    <span class="fu-lineage">Follow-up after {{ $row->parentDue?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'previous step' }}</span>
                @endif
                @if ($row->rescheduledToId)
                    <span class="fu-lineage is-next">Rescheduled to {{ $row->rescheduledToDue?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'next slot' }}</span>
                @endif
                @if ($row->resolutionNote !== '')
                    <p><strong>Outcome:</strong> {{ $row->resolutionNote }}</p>
                @endif
            </div>
        @endif

        <div class="fu-meta">
            <div class="fu-owner">
                @if ($row->owner)
                    <i>{{ $initials($row->owner) }}</i>
                    <span><strong>{{ strtok($row->owner, ' ') }}</strong><small>Assigned to</small></span>
                @else
                    <span class="muted">Unassigned</span>
                @endif
            </div>
            <div class="fu-meta-right">
                <time>{{ $when?->format('d M Y, h:i A') ?? '—' }} IST</time>
                @if ($row->completedAt)
                    <span class="fu-queue">Done {{ $row->completedAt->copy()->timezone('Asia/Kolkata')->format('d M, h:i A') }}</span>
                @elseif ($row->rescheduledAt)
                    <span class="fu-queue">Rescheduled {{ $row->rescheduledAt->copy()->timezone('Asia/Kolkata')->format('d M, h:i A') }}</span>
                @elseif ($row->cancelledAt)
                    <span class="fu-queue">Cancelled {{ $row->cancelledAt->copy()->timezone('Asia/Kolkata')->format('d M, h:i A') }}</span>
                @elseif ($row->dispatchSummary)
                    <span class="fu-queue">{{ $row->dispatchSummary }}</span>
                @endif
            </div>
        </div>
    </div>

    <div class="fu-actions">
        <div class="fu-act-row">
            @if ($row->leadId)
                <form method="post" action="/employee/leads/{{ $row->leadId }}/dial">
                    @csrf
                    <button class="fu-call" type="submit">Call</button>
                </form>
            @endif
            @if ($digits !== '')
                <a class="fu-wa" href="https://wa.me/{{ $digits }}" target="_blank" rel="noopener">WhatsApp</a>
            @endif
            <a class="lead-act" href="/employee/leads/{{ $row->leadId }}" aria-label="Open {{ $row->name }}" title="Open lead timeline">
                <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="6" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="18" cy="12" r="1.4"/></svg>
            </a>
        </div>

        @if ($row->pending)
            <div class="fu-act-row">
                <button class="fu-done fu-panel-toggle" type="button" data-target="fu-complete-{{ $row->id }}">Complete</button>
                <button class="fu-shift fu-panel-toggle" type="button" data-target="fu-edit-{{ $row->id }}">Edit</button>
                <button class="fu-resched-btn fu-panel-toggle" type="button" data-target="fu-resched-{{ $row->id }}">Reschedule</button>
                <button class="fu-cancel-btn fu-panel-toggle" type="button" data-target="fu-cancel-{{ $row->id }}">Cancel</button>
            </div>

            <form id="fu-complete-{{ $row->id }}" class="fu-inline-panel" hidden method="post" action="/employee/follow-ups/{{ $row->id }}/done">
                @csrf
                <strong class="fu-panel-title">Complete follow-up</strong>
                <textarea name="resolutionNote" rows="2" placeholder="Outcome / counsellor completion note (optional)">{{ $row->resolutionNote }}</textarea>
                <label class="check">
                    <input type="checkbox" name="scheduleNext" value="1" class="fu-next-check">
                    Schedule next follow-up directly
                </label>
                <div class="fu-next-fields" hidden>
                    <div class="fu-pair">
                        <input type="date" name="nextDueAt" value="{{ $defaultNextDate }}" min="{{ now('Asia/Kolkata')->toDateString() }}">
                        <input type="time" name="nextDueTime" value="{{ $openingHour }}">
                    </div>
                    <input name="nextReason" placeholder="Next follow-up reason">
                    <textarea name="nextNote" rows="2" placeholder="Counsellor note for next follow-up"></textarea>
                    <input type="hidden" name="nextAutoCall" value="0">
                    <label class="check"><input type="checkbox" name="nextAutoCall" value="1"> AI call + WhatsApp reminder</label>
                </div>
                <button class="task-add" type="submit">Mark Completed</button>
            </form>

            <form id="fu-edit-{{ $row->id }}" class="fu-inline-panel" hidden method="post" action="/employee/follow-ups/{{ $row->id }}">
                @csrf
                <strong class="fu-panel-title">Edit follow-up</strong>
                <input name="reason" value="{{ $row->reason }}" required placeholder="Follow-up reason">
                <textarea name="note" rows="2" placeholder="Counsellor note">{{ $row->note }}</textarea>
                <div class="fu-pair">
                    <input type="date" name="dueAt" value="{{ $when?->format('Y-m-d') }}" required>
                    <input type="time" name="dueTime" value="{{ $when?->format('H:i') }}" required>
                </div>
                @if (auth()->user()->isAdmin() && $rowCounsellors->isNotEmpty())
                    <select name="counsellorId" aria-label="Assigned counsellor">
                        <option value="">Default lead owner</option>
                        @foreach ($rowCounsellors as $c)
                            <option value="{{ $c->id }}" @selected($row->ownerId === $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                @endif
                <input type="hidden" name="autoCall" value="0">
                <label class="check"><input type="checkbox" name="autoCall" value="1" @checked($row->autoCall)> AI call + WhatsApp reminder</label>
                <button class="task-add" type="submit">Save Changes</button>
            </form>

            <form id="fu-resched-{{ $row->id }}" class="fu-inline-panel" hidden method="post" action="/employee/follow-ups/{{ $row->id }}/reschedule">
                @csrf
                <strong class="fu-panel-title">Reschedule (preserves old record)</strong>
                <div class="fu-pair">
                    <input type="date" name="dueAt" value="{{ $defaultNextDate }}" min="{{ now('Asia/Kolkata')->toDateString() }}" required>
                    <input type="time" name="dueTime" value="{{ $when?->format('H:i') ?? $openingHour }}" required>
                </div>
                <input name="reason" value="{{ $row->reason }}" placeholder="Reason for rescheduled call">
                <textarea name="resolutionNote" rows="2" placeholder="Why rescheduled? (kept on old record)"></textarea>
                <textarea name="note" rows="2" placeholder="Note for the new follow-up">{{ $row->note }}</textarea>
                <input type="hidden" name="autoCall" value="0">
                <label class="check"><input type="checkbox" name="autoCall" value="1" @checked($row->autoCall)> AI call + WhatsApp reminder</label>
                <button class="task-add" type="submit">Confirm Reschedule</button>
            </form>

            <form id="fu-cancel-{{ $row->id }}" class="fu-inline-panel" hidden method="post" action="/employee/follow-ups/{{ $row->id }}/cancel">
                @csrf
                <strong class="fu-panel-title">Cancel follow-up</strong>
                <input name="cancelReason" placeholder="Reason for cancelling (optional)">
                <button class="fu-done fu-del" type="submit">Confirm Cancel</button>
            </form>
        @else
            <div class="fu-act-row">
                <a class="fu-shift" href="/employee/leads/{{ $row->leadId }}#student-file">View Timeline</a>
            </div>
        @endif
    </div>
</article>
