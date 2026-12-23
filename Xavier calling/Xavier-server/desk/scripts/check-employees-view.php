<?php

use App\Models\Call;
use App\Models\Counsellor;
use App\Models\User;
use Illuminate\Http\Request;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Request::create('/admin/employees', 'GET'));
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$counsellors = Counsellor::query()->orderBy('name')->get();
$lastActive = $counsellors->isEmpty()
    ? collect()
    : Call::query()
        ->whereIn('counsellorId', $counsellors->pluck('id'))
        ->selectRaw('counsellorId, MAX(startedAt) as lastAt')
        ->groupBy('counsellorId')
        ->pluck('lastAt', 'counsellorId');
$html = view('admin.employees', [
    'pending' => User::query()->with('counsellor')->where('approved', false)->orderByDesc('createdAt')->get(),
    'users' => User::query()->with('counsellor')->where('approved', true)->orderBy('name')->get(),
    'counsellors' => $counsellors,
    'lastActive' => $lastActive,
])->render();
$need = ['New Login', 'Waiting for access', 'No one is waiting for access', 'Counsellors', 'Logins', 'Need a decision'];
foreach ($need as $bit) {
    if (! str_contains($html, $bit)) {
        fwrite(STDERR, "missing $bit\n");
        exit(1);
    }
}
echo 'ok counsellors='.$counsellors->count().' logins='.User::query()->where('approved', true)->count().PHP_EOL;
