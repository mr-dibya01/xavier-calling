@php
use App\Support\Desk;
use App\Services\FollowUpSchedule;
use App\Models\MovoiceCall;
$link = fn($params)=>'/counsellor?'.http_build_query($params);
$list = request()->only('view','q','page');
$label = fn($s)=>ucfirst(strtolower(str_replace('_',' ',(string)$s)));
$initial = fn($s)=>mb_strtoupper(mb_substr(trim($s ?: '?'),0,1));
$min = $now->format('Y-m-d\TH:i');
@endphp
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#162a40"><title>Xavier Connect · Counsellor</title>
<link rel="manifest" href="/connect.webmanifest"><link rel="icon" href="/connect.svg">
<link rel="stylesheet" href="/connect.css">
</head><body class="{{ request()->filled('student') ? 'focused' : '' }}">
<header><a href="/counsellor" class="brand"><img src="/connect.svg" alt="" width="36">Xavier <b>Connect</b></a>
<span class="grow"></span><span class="date">{{ $now->format('D, j M Y') }} &nbsp; · &nbsp; IST</span>
<details class="profile"><summary><i>{{ $initial($user->name) }}</i><span>{{ $user->name }}<small>Counsellor</small></span>⌄</summary>
<div><a href="/employee/leads">Open CRM</a><form method="post" action="/logout">@csrf<button>Sign out</button></form></div></details></header>
<main>
<section class="overview"><div><small class="kicker">ADMISSIONS &nbsp; / &nbsp; MY WORKSPACE</small><h1>Calling desk</h1></div>
<a class="button" href="/employee/leads">Manage leads ↗</a></section>
<nav aria-label="Filter students">
@foreach($queues as $key=>[$title,$icon,$builder])
<a href="{{ $link(['view'=>$key]) }}" @if($key===$filter) aria-current="page" @endif>
@include('partials.icon',['name'=>$icon]) <span>{{ $title }}</span><b>{{ $builder->count() }}</b></a>
@endforeach
</nav>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="workspace">
<aside>
<div class="pad"><div class="line"><h2>{{ $queues[$filter][0] }}</h2><small>{{ $rows->total() }} {{ $rows->total()===1 ? "student" : "students" }}</small></div>
<form class="find" action="/counsellor"><input type="hidden" name="view" value="{{ $filter }}"><input type="search" placeholder="Name, phone or course" aria-label="Find students" name="q" maxlength="100" value="{{ $search }}"><button aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button></form>
@if($search !== '')<a href="{{ $link(['view'=>$filter]) }}">Clear search ×</a>@endif</div>
@forelse($rows as $row)
<a class="student {{ $row->id===$lead?->id ? 'selected' : '' }}" href="{{ $link($list+['student'=>$row->id]) }}">
<i>{{ $initial($row->name) }}</i><div class="grow"><div class="line"><strong>{{ $row->name ?: 'Name pending' }}</strong>
@if($row->score==='HOT')<em class="hot">Hot</em>@endif</div>
<small>{{ $row->courseInterest ?: $row->phone }}</small>
<div class="metadata">{{ $label($row->status) }}
@if($row->next_due)<span class="{{ $row->next_due < now()->toDateTimeString() ? 'late' : '' }}">{{ \Illuminate\Support\Carbon::parse($row->next_due)->timezone('Asia/Kolkata')->format('j M · g:i A') }}</span>@endif
</div></div></a>
@empty<div class="empty">No students in this view.<br><a href="/counsellor?view=all">See all assigned students</a></div>@endforelse
@if($rows->hasPages())<footer class="line">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">← Previous</a>@endif Page {{ $rows->currentPage() }} @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next →</a>@endif</footer>@endif
</aside>
<article>
@if($lead)
@php
$path='/counsellor/'.$lead->id;
$eligible=FollowUpSchedule::eligible($lead);
$phone=\App\Services\Intake::phone($lead->phone);
@endphp
<a class="back" href="{{ $link($list) }}">← {{ $queues[$filter][0] }}</a>
<div class="identity"><div class="line"><i>{{ $initial($lead->name) }}</i>
<div class="grow"><h2>{{ $lead->name ?: 'Name pending' }}</h2><small>{{ $lead->phone }} · {{ $label($lead->status) }}</small></div>
<a href="/employee/leads/{{ $lead->id }}">Student file ↗</a></div>
<div class="facts">
@foreach(['Course'=>$lead->courseInterest,'City'=>$lead->city,'Language'=>['HI'=>'Hindi','OR'=>'Odia','EN'=>'English','AUTO'=>'Auto'][$lead->language] ?? null,'Best time'=>$lead->bestTime] as $key=>$value)
<div><small>{{ $key }}</small>{{ $value ?: '—' }}</div>
@endforeach</div>
@if($eligible)
<div class="actions">
@if($calls)<a class="primary button" href="tel:{{ $phone }}">@include('partials.icon',['name'=>'phone']) Call student</a>@endif
@if($chat)<a class="wa button" href="https://wa.me/{{ ltrim($phone,'+') }}" target="_blank" rel="noreferrer">@include('partials.icon',['name'=>'chat']) WhatsApp</a>@endif
@if($calls && \App\Services\Movoice::ready())
<form action="{{ $path }}/ai" method="post" onsubmit="return confirm('Start a live AI call to this student now?')">@csrf<button>@include('partials.icon',['name'=>'spark']) AI call</button></form>
@endif
</div>
@else<small>Calling and messaging require an active enquiry, a valid number and consent.</small>@endif
</div>
@if($tasks)
@foreach($lead->followUps as $task)
<div class="task"><div class="line"><div><strong>{{ $task->reason }}</strong>
<small class="{{ $task->dueAt->isPast()?'late':'' }}">{{ Desk::ist($task->dueAt) }} IST · {{ FollowUpSchedule::summary($task) }}</small></div>
<form method="post" action="/counsellor/reminders/{{ $task->id }}/done">@csrf<button>Done</button></form></div>
<details><summary>Reschedule</summary><form class="line" action="/counsellor/reminders/{{ $task->id }}/move" method="post">@csrf<input type="datetime-local" name="dueAt" aria-label="New time IST" min="{{ $min }}" required><button>Move {{ $task->autoCall?'auto call':'task' }}</button></form></details></div>
@endforeach
@endif
@if($nextStudent = $rows->getCollection()->after(fn($item)=>$item->id===$lead->id))
<a class="advance" href="{{ $link($list+['student'=>$nextStudent->id]) }}">Next student &nbsp; →</a>
@elseif($rows->hasMorePages())
<a class="advance" href="{{ $rows->nextPageUrl() }}">Next page &nbsp; →</a>
@endif
<div class="panels">
@if($calls && $eligible)
<details open><summary>Log a call</summary>
<form action="{{ $path }}/log" method="post">@csrf
<label>Call outcome<select name="outcome" required onchange="this.form.querySelector('.when').hidden=this.value!=='CALLBACK';this.form.dueAt.required=this.value==='CALLBACK'">
<option value="">Select outcome</option>
@foreach(['INTERESTED','CALLBACK','NO_ANSWER','BUSY','INCOMPLETE','NOT_INTERESTED','WRONG_NUMBER'] as $result)
@if($tasks || $result!=='CALLBACK')<option @selected(old('outcome')===$result) value="{{ $result }}">{{ $label($result) }}{{ $result==='WRONG_NUMBER'?' · revoke consent':'' }}</option>@endif
@endforeach</select></label>
<label class="when" @if(old('outcome')!=='CALLBACK') hidden @endif>Personal callback · IST<input type="datetime-local" min="{{ $min }}" name="dueAt" value="{{ old('dueAt') }}"></label>
<label>Call notes<textarea name="summary" rows="2" maxlength="1000" placeholder="What did the student ask? What did you agree on?">{{ old('summary') }}</textarea></label>
<div class="line"><small>Logged at the time you save</small><button class="primary">Save call</button></div></form></details>
@endif
@if($tasks)
<details><summary>Add a personal reminder</summary><form method="post" action="/counsellor/reminders">@csrf<input type="hidden" name="leadId" value="{{ $lead->id }}">
<label>Reason<input name="reason" required maxlength="240"></label><label>Remind me · IST<input type="datetime-local" name="dueAt" required min="{{ $min }}"></label><button>Save reminder</button></form></details>
@endif
<details><summary>Student notes</summary><form method="post" action="{{ $path }}/note">@csrf<textarea aria-label="Student note" required maxlength="4000" name="body">{{ old('body') }}</textarea><button>Save note</button></form>
@foreach($lead->notes as $note)<p>{{ $note->body }}<small>{{ Desk::ist($note->createdAt) }}</small></p>@endforeach</details>
@if($visits)
<details><summary>Campus visit</summary>
@foreach($lead->visits as $visit)<p>{{ $label($visit->status) }} · {{ Desk::ist($visit->scheduledAt) }}</p>@endforeach
@if(!$lead->isHistory())<form method="post" action="{{ $path }}/visit">@csrf<label>Appointment · IST<input type="datetime-local" name="scheduledAt" required min="{{ $min }}"></label>
<small>Booking marks the lead hot and can queue a staff alert.</small><button>Book or update visit</button></form>@endif</details>
@endif
@if($calls)
<details id="ai-calls"><summary>Call history & recordings</summary>
@forelse($lead->calls->concat($ai ? $ai->items() : [])->sortByDesc(fn($c)=>$c->startedAt ?? $c->started_at ?? $c->created_at) as $call)
<p>{{ $call instanceof MovoiceCall ? 'MoVoice' : $label($call->direction) }} · {{ $label($call->outcome ?: $call->status) }}
<small>{{ Desk::ist($call->startedAt ?? $call->started_at ?? $call->created_at) }}</small>{{ $call->summary }}
@if($url=MovoiceCall::recordingUrl(['recordingUrl'=>$call instanceof MovoiceCall ? $call->recording_url : $call->recordingUrl]))<audio controls preload="none" src="{{ $url }}"></audio>@endif
@if(!($call instanceof MovoiceCall))<a href="/employee/calls/{{ $call->id }}">Call details ↗</a>@endif</p>
@empty<p>No calls logged yet.</p>@endforelse
<a href="/employee/leads/{{ $lead->id }}#ai-calls">Full student history ↗</a></details>
@endif
@if($chat)<details><summary>WhatsApp history</summary>
@forelse($lead->messages as $message)<p>{{ $message->body }}<small>{{ $label($message->status) }} · {{ Desk::ist($message->createdAt) }}</small></p>@empty<p>No messages recorded for this number.</p>@endforelse</details>@endif
</div>
@else<div class="empty">Select a student to begin.</div>@endif
</article></div></main></body></html>


