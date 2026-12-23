@php
    $opening = sprintf('%02d:00', \App\Services\FollowUpSchedule::hours()[0]);
@endphp
<div style="display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:10px">
    <label>Date<input type="date" name="dueAt" min="{{ now('Asia/Kolkata')->toDateString() }}" value="{{ old('dueAt') }}" required style="width:100%;min-width:0"></label>
    <label>Time · IST<input type="time" name="dueTime" value="{{ old('dueTime', $opening) }}" style="width:100%;min-width:0"></label>
</div>
<input type="hidden" name="autoCall" value="0">
<label style="display:flex;gap:10px;align-items:flex-start;padding:12px;border:1px solid #cfe7df;border-radius:12px;background:#f2fbf7;cursor:pointer">
    <input type="checkbox" name="autoCall" value="1" @checked(old('autoCall', '1')) style="width:17px;height:17px;flex:none;accent-color:#087759">
    <span style="color:#075942;font-weight:700">AI call + WhatsApp reminder
        <small style="display:block;color:#44566a;line-height:1.5;font-weight:500;margin-top:4px">
            WhatsApp 15 minutes before the call. Calls outside {{ \App\Support\Desk::callingWindow() }} move to the next opening. Only use with consent for both channels. Uncheck for a staff task.
        </small>
    </span>
</label>
@if(! \Illuminate\Support\Facades\Cache::has('xavier-follow-up-heartbeat'))
    <small style="color:#92400e">Scheduler offline or starting. Keep the follow-up worker running for automatic delivery.</small>
@endif
@if(blank(env('WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER')))
    <small style="color:#92400e">WhatsApp may reject reminders outside an active chat until an approved template is connected.</small>
@endif
