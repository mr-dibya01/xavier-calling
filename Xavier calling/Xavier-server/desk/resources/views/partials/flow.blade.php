@php
    $path = request()->path();
    $active = match (true) {
        $path === 'enquire' || str_starts_with($path, 'admin/import') || $path === 'enquire/qr' => 'arrive',
        str_starts_with($path, 'employee/calls') || str_starts_with($path, 'admin/campaigns') => 'ai',
        str_starts_with($path, 'employee/leads') => 'score',
        $path === 'employee' || str_starts_with($path, 'employee/follow-ups') || str_starts_with($path, 'employee/reminders') || str_starts_with($path, 'employee/morning') || str_starts_with($path, 'employee/messages') => 'work',
        str_starts_with($path, 'employee/history') || str_starts_with($path, 'employee/visits') => 'close',
        str_starts_with($path, 'live') || str_starts_with($path, 'admin') => 'watch',
        default => '',
    };
    $steps = [
        ['id' => 'arrive', 'n' => '1', 'icon' => 'form', 'title' => 'Student arrives', 'hint' => 'Ad call, form, or CSV', 'href' => '/enquire'],
        ['id' => 'ai', 'n' => '2', 'icon' => 'bot', 'title' => 'AI answers', 'hint' => 'Learns the course', 'href' => '/employee/calls'],
        ['id' => 'score', 'n' => '3', 'icon' => 'flame', 'title' => 'File is scored', 'hint' => 'Hot stays in Leads', 'href' => '/employee/leads'],
        ['id' => 'work', 'n' => '4', 'icon' => 'checklist', 'title' => 'Staff follows up', 'hint' => 'Call, visit, or task', 'href' => '/employee'],
        ['id' => 'close', 'n' => '5', 'icon' => 'flag', 'title' => 'Seat or History', 'hint' => 'Admit, or close the file', 'href' => '/employee/history'],
        ['id' => 'watch', 'n' => '6', 'icon' => 'pulse', 'title' => 'Watch it live', 'hint' => 'Calls and 160 seats', 'href' => '/live'],
    ];
@endphp
<nav class="flow" aria-label="Student workflow">
    @foreach ($steps as $step)
        <a class="flow-step {{ $active === $step['id'] ? 'on' : '' }}" href="{{ $step['href'] }}">
            <span class="flow-ico">@include('partials.icon', ['name' => $step['icon']])</span>
            <span class="flow-n">{{ $step['n'] }}</span>
            <strong>{{ $step['title'] }}</strong>
            <small>{{ $step['hint'] }}</small>
        </a>
    @endforeach
</nav>
