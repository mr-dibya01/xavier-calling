@if (request()->attributes->has('deskAdmin'))
    <form class="staff-view" method="post" action="/account/return">
        @csrf
        <span>Using staff account · <strong>{{ auth()->user()->name }}</strong></span>
        <button type="submit">← Back to Admin</button>
    </form>
@endif
