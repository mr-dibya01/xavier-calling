<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\Course;
use App\Models\FollowUp;
use App\Models\MovoiceCall;
use App\Models\Note;
use App\Services\Intake;
use App\Services\Movoice;
use App\Support\Desk;
use App\Support\LeadJson;
use App\Support\VoiceGrant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DeskApiController extends Controller
{
    public function home(Request $request)
    {
        $user = $request->user();
        $leads = $user->scopeLeads()->active();
        $history = $user->scopeLeads()->history();
        $leadIds = $user->scopeLeads()->pluck('id');
        $now = Carbon::now();
        $todayStart = Carbon::today();
        $todayEnd = Carbon::today()->endOfDay();

        $pendingFollowUps = FollowUp::query()
            ->whereIn('leadId', $leadIds)
            ->open();

        $aiCalls = Call::query()->whereIn('leadId', $leadIds)->count();
        if (Schema::hasTable('movoice_calls')) {
            $aiCalls += MovoiceCall::query()->whereIn('lead_id', $leadIds)->count();
        }

        $nextFollowUps = (clone $pendingFollowUps)
            ->with('lead')
            ->orderBy('dueAt')
            ->limit(3)
            ->get()
            ->map(fn (FollowUp $item) => [
                'id' => $item->id,
                'leadId' => $item->leadId,
                'name' => $item->lead->name ?? '',
                'phone' => $item->lead->phone ?? '',
                'city' => $item->lead->city ?? '',
                'course' => $item->lead->courseInterest ?? '',
                'hot' => ($item->lead->score ?? '') === 'HOT',
                'consent' => (bool) ($item->lead->consent ?? false),
                'reason' => $item->reason,
                'note' => $item->note ?? null,
                'effectiveStatus' => $item->effectiveStatus($now),
                'dueAt' => Desk::ist($item->dueAt),
                'overdue' => $item->isOverdue($now),
            ])
            ->values();

        return response()->json([
            'name' => $user->name,
            'avatarUrl' => $user->avatarUrl,
            'hot' => (clone $leads)->where('score', 'HOT')->count(),
            'warm' => (clone $leads)->where('score', 'WARM')->count(),
            'openLeads' => (clone $leads)->count(),
            'history' => (clone $history)->count(),
            'followUps' => (clone $pendingFollowUps)->count(),
            'overdue' => (clone $pendingFollowUps)->where('dueAt', '<', $now)->count(),
            'dueToday' => (clone $pendingFollowUps)->whereBetween('dueAt', [$todayStart, $todayEnd])->count(),
            'aiCalls' => $aiCalls,
            'nextFollowUps' => $nextFollowUps,
            'fresh' => $user->scopeLeads()->active()->where('status', 'NEW')->with('owner')->orderByDesc('createdAt')->limit(6)->get()->map(fn ($lead) => LeadJson::card($lead, $user)),
            'recentLeads' => $user->scopeLeads()->active()->with('owner')->orderByDesc('updatedAt')->limit(5)->get()->map(fn ($lead) => LeadJson::card($lead, $user)),
        ]);
    }

    public function leads(Request $request)
    {
        return response()->json(['leads' => $this->filtered($request, true)]);
    }

    public function history(Request $request)
    {
        return response()->json(['leads' => $this->filtered($request, false)]);
    }

    public function storeLead(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:80'],
            'course' => ['nullable', 'string', 'max:120'],
            'consent' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $result = Intake::receive([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'city' => $data['city'] ?? null,
            'course' => $data['course'] ?? null,
            'source' => 'walk-in',
            'consent' => (bool) ($data['consent'] ?? false),
            'ownerId' => $user->isAdmin() ? Intake::ownerId() : ($user->counsellorId ?: Intake::ownerId()),
        ]);
        if (! $result['ok']) {
            return response()->json(['error' => $result['error']], 422);
        }
        if (! $result['created']) {
            return response()->json(['error' => 'That phone is already on the desk.'], 422);
        }

        return response()->json(['lead' => LeadJson::card($result['lead']->load('owner'), $user)], 201);
    }

    public function courses()
    {
        $names = Course::query()->orderBy('name')->pluck('name')->filter()->values();
        if ($names->isEmpty()) {
            $names = collect([
                'Bachelor of Hotel Management',
                'Master of Hotel Management',
                'Diploma in Hotel Management',
                'PG in Hotel Management',
            ]);
        }

        return response()->json(['courses' => $names]);
    }

    public function showLead(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->with([
            'owner',
            'followUps' => fn ($q) => $q->with('counsellor')->orderByDesc('dueAt'),
            'calls' => fn ($q) => $q->orderByDesc('startedAt'),
            'notes' => fn ($q) => $q->orderByDesc('createdAt'),
        ])->findOrFail($id);

        return response()->json(['lead' => LeadJson::full($lead, $request->user())]);
    }

    public function storeNote(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $note = Note::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'authorId' => $request->user()->id,
            'body' => $data['body'],
            'createdAt' => Carbon::now(),
        ]);

        return response()->json([
            'note' => [
                'id' => $note->id,
                'body' => $note->body,
                'when' => Desk::ist($note->createdAt),
            ],
        ], 201);
    }

    public function dial(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        try {
            $grant = VoiceGrant::sign('dial', $request->user()->id, $lead->id, 60);
        } catch (\Throwable) {
            return response()->json(['error' => 'Voice server is not configured.'], 503);
        }
        try {
            $response = Http::withToken($grant)
                ->timeout(20)
                ->acceptJson()
                ->post(rtrim((string) config('services.voice.internal_url'), '/').'/dial', [
                    'leadId' => $lead->id,
                ]);
        } catch (\Throwable) {
            return response()->json(['error' => 'Voice server is not reachable.'], 503);
        }
        if (! $response->successful()) {
            return response()->json(['error' => $response->json('error') ?: 'The call could not be placed.'], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function aiCall(Request $request, string $id, Movoice $client)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        if (! $lead->consent) {
            return response()->json(['error' => 'Call consent is required for AI calls.'], 422);
        }
        if (! Movoice::ready() || ! Schema::hasTable('movoice_calls')) {
            return response()->json(['error' => 'Movoice AI setup is incomplete.'], 503);
        }
        $lock = Cache::lock('movoice-dial:'.$id, 300);
        if (! $lock->get()) {
            return response()->json(['error' => 'An AI call request is already in progress.'], 429);
        }
        try {
            if (MovoiceCall::where('lead_id', $id)->where('status', 'initiated')->where('created_at', '>', now()->subMinutes(2))->exists()) {
                return response()->json(['error' => 'AI call already initiated. Refresh call logs shortly.'], 429);
            }
            try {
                $data = $client->startCall($lead);
            } catch (RuntimeException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
            try {
                MovoiceCall::record($data, initiated: true);
            } catch (\Throwable) {
                return response()->json(['error' => 'AI call may have started. Check call history before retrying.'], 500);
            }

            return response()->json([
                'ok' => true,
                'callId' => $data['id'] ?? ($data['call_id'] ?? null),
                'message' => 'AI call started.',
            ]);
        } finally {
            $lock->release();
        }
    }

    public function followUps(Request $request)
    {
        abort_unless($request->user()->canAccess('desk.followups'), 403);
        $user = $request->user();
        $leadIdsSub = $user->scopeLeads()->select('id');
        $bucket = (string) $request->query('bucket', '');
        $now = Carbon::now();
        $nowIst = Carbon::now('Asia/Kolkata');
        $start = $nowIst->copy()->startOfDay()->utc();
        $end = $nowIst->copy()->endOfDay()->utc();

        $query = FollowUp::query()->with(['lead', 'counsellor'])->whereIn('leadId', $leadIdsSub);
        if ($user->isAdmin() && $request->filled('owner')) {
            $ownerId = (string) $request->query('owner');
            $ownerId === 'none'
                ? $query->whereNull('counsellorId')
                : $query->where('counsellorId', $ownerId);
        }
        if ($bucket === 'overdue') {
            $query->overdue($now)->orderBy('dueAt');
        } elseif ($bucket === 'today') {
            $query->dueToday($start, $end, $now)->orderBy('dueAt');
        } elseif ($bucket === 'upcoming') {
            $query->upcoming($end)->orderBy('dueAt');
        } elseif ($bucket === 'completed') {
            $query->where('status', FollowUp::STATUS_DONE)->orderByDesc('completedAt');
        } elseif ($bucket === 'rescheduled') {
            $query->where('status', FollowUp::STATUS_RESCHEDULED)->orderByDesc('rescheduledAt');
        } elseif ($bucket === 'cancelled') {
            $query->where('status', FollowUp::STATUS_CANCELLED)->orderByDesc('cancelledAt');
        } else {
            $query->open()->orderBy('dueAt');
        }

        $items = $query->limit(150)->get();

        return response()->json([
            'followUps' => $items->map(fn (FollowUp $item) => [
                'id' => $item->id,
                'leadId' => $item->leadId,
                'name' => $item->lead->name ?? '',
                'phone' => $item->lead->phone ?? '',
                'status' => $item->lead->status ?? '',
                'followStatus' => $item->status,
                'effectiveStatus' => $item->effectiveStatus($now),
                'section' => $item->sectionBucket($nowIst),
                'course' => $item->lead->courseInterest ?? '',
                'reason' => $item->reason,
                'note' => $item->note ?? null,
                'previousContext' => $item->previousContext ?? null,
                'resolutionNote' => $item->resolutionNote ?? null,
                'counsellor' => $item->counsellor->name ?? null,
                'dueAt' => Desk::ist($item->dueAt),
                'autoCall' => (bool) $item->autoCall,
            ]),
        ]);
    }

    public function storeFollowUp(Request $request, string $id)
    {
        abort_unless($request->user()->canAccess('desk.followups'), 403);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:240'],
            'dueAt' => ['required', 'date'],
            'dueTime' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:2000'],
            'previousContext' => ['nullable', 'string', 'max:2000'],
        ]);
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        $when = \App\Services\FollowUpSchedule::parseWhen($data['dueAt'], $data['dueTime'] ?? null);
        $follow = \App\Services\FollowUpSchedule::save($lead, $when, $data['reason'], $request->boolean('autoCall', true), null, [
            'note' => $data['note'] ?? null,
            'previousContext' => $data['previousContext'] ?? null,
            'userId' => $request->user()->id,
        ]);

        return response()->json(['ok' => true, 'id' => $follow->id, 'status' => $follow->effectiveStatus()]);
    }

    public function completeFollowUp(Request $request, string $id)
    {
        abort_unless($request->user()->canAccess('desk.followups'), 403);
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $follow = FollowUp::query()->whereIn('leadId', $leadIds)->findOrFail($id);
        $data = $request->validate([
            'resolutionNote' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'scheduleNext' => ['nullable', 'boolean'],
            'nextDueAt' => ['required_if:scheduleNext,1', 'nullable', 'date'],
            'nextDueTime' => ['nullable', 'date_format:H:i'],
            'nextReason' => ['required_if:scheduleNext,1', 'nullable', 'string', 'min:2', 'max:240'],
            'nextNote' => ['nullable', 'string', 'max:2000'],
            'nextAutoCall' => ['nullable', 'boolean'],
        ]);

        $nextData = null;
        if ($request->boolean('scheduleNext')) {
            $nextData = [
                'when' => \App\Services\FollowUpSchedule::parseWhen((string) $data['nextDueAt'], $data['nextDueTime'] ?? null),
                'reason' => (string) $data['nextReason'],
                'note' => $data['nextNote'] ?? null,
                'autoCall' => $request->boolean('nextAutoCall', false),
            ];
        }

        $result = \App\Services\FollowUpSchedule::complete($follow, [
            'resolutionNote' => $data['resolutionNote'] ?? $data['note'] ?? null,
            'userId' => $request->user()->id,
        ], $nextData);

        return response()->json([
            'ok' => true,
            'completedId' => $result['completed']->id,
            'nextFollowUpId' => $result['next']?->id,
        ]);
    }

    public function updateFollowUp(Request $request, string $id)
    {
        abort_unless($request->user()->canAccess('desk.followups'), 403);
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $follow = FollowUp::query()->whereIn('leadId', $leadIds)->findOrFail($id);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:240'],
            'dueAt' => ['required', 'date'],
            'dueTime' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $when = \App\Services\FollowUpSchedule::parseWhen($data['dueAt'], $data['dueTime'] ?? null);
        $updated = \App\Services\FollowUpSchedule::save($follow->lead, $when, $data['reason'], $request->boolean('autoCall'), $follow, [
            'note' => $data['note'] ?? null,
            'userId' => $request->user()->id,
        ]);

        return response()->json(['ok' => true, 'id' => $updated->id]);
    }

    public function rescheduleFollowUp(Request $request, string $id)
    {
        abort_unless($request->user()->canAccess('desk.followups'), 403);
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $follow = FollowUp::query()->whereIn('leadId', $leadIds)->findOrFail($id);
        $data = $request->validate([
            'dueAt' => ['required', 'date'],
            'dueTime' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'min:2', 'max:240'],
            'note' => ['nullable', 'string', 'max:2000'],
            'resolutionNote' => ['nullable', 'string', 'max:500'],
        ]);
        $when = \App\Services\FollowUpSchedule::parseWhen($data['dueAt'], $data['dueTime'] ?? null);
        $next = \App\Services\FollowUpSchedule::reschedule(
            $follow,
            $when,
            $data['reason'] ?? null,
            $request->has('autoCall') ? $request->boolean('autoCall') : (bool) $follow->autoCall,
            [
                'note' => $request->has('note') ? ($data['note'] ?? null) : $follow->note,
                'resolutionNote' => $data['resolutionNote'] ?? null,
                'userId' => $request->user()->id,
            ]
        );

        return response()->json(['ok' => true, 'previousId' => $follow->id, 'nextId' => $next->id]);
    }

    public function cancelFollowUp(Request $request, string $id)
    {
        abort_unless($request->user()->canAccess('desk.followups'), 403);
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $follow = FollowUp::query()->whereIn('leadId', $leadIds)->findOrFail($id);
        $data = $request->validate(['cancelReason' => ['nullable', 'string', 'max:500']]);
        $cancelled = \App\Services\FollowUpSchedule::cancel($follow, $data['cancelReason'] ?? null, $request->user()->id);

        return response()->json(['ok' => true, 'id' => $cancelled->id, 'status' => $cancelled->status]);
    }

    public function calls(Request $request)
    {
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $calls = Call::query()->with('lead')->whereIn('leadId', $leadIds)->orderByDesc('startedAt')->limit(80)->get();

        return response()->json([
            'calls' => $calls->map(fn (Call $call) => [
                'id' => $call->id,
                'leadId' => $call->leadId,
                'name' => $call->lead->name ?? 'Unknown',
                'phone' => $call->lead->phone ?? '',
                'direction' => $call->direction,
                'status' => $call->status,
                'outcome' => $call->outcome,
                'when' => Desk::ist($call->startedAt),
            ]),
        ]);
    }

    public function setAvailability(Request $request)
    {
        $data = $request->validate(['available' => ['required', 'boolean']]);
        $counsellor = $request->user()->counsellor;
        if (! $counsellor) {
            return response()->json(['error' => 'No counsellor profile linked to this account.'], 422);
        }
        $counsellor->update(['available' => (bool) $data['available']]);

        return response()->json([
            'ok' => true,
            'available' => (bool) $counsellor->available,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['nullable', 'string', 'max:24'],
        ]);

        $user = $request->user();
        $name = trim($data['name']);
        $phone = isset($data['phone']) ? trim((string) $data['phone']) : null;

        $user->update(['name' => $name]);
        $counsellor = $user->counsellor;
        if ($counsellor) {
            $update = ['name' => $name];
            if ($phone !== null && $phone !== '') {
                $update['phone'] = $phone;
            }
            $counsellor->update($update);
            $counsellor->refresh();
        }

        return response()->json([
            'ok' => true,
            'name' => $user->name,
            'phone' => $counsellor?->phone,
        ]);
    }

    public function uploadPhoto(Request $request)
    {
        $user = $request->user();
        $ext = 'jpg';

        if ($request->hasFile('photo')) {
            $request->validate(['photo' => ['required', 'file', 'image', 'max:3072']]);
            $file = $request->file('photo');
            $ext = strtolower($file->guessExtension() ?: 'jpg');
            $bytes = file_get_contents($file->getRealPath());
            if ($bytes === false || $bytes === '') {
                return response()->json(['message' => 'Could not read uploaded photo'], 422);
            }
        } else {
            $data = $request->validate([
                'photo' => ['required', 'string'],
            ]);
            $raw = trim($data['photo']);
            if (preg_match('/^data:image\/(png|jpe?g|webp);base64,(.+)$/is', $raw, $matches)) {
                $raw = $matches[2];
            }
            $bytes = base64_decode($raw, true);
            if ($bytes === false || $bytes === '') {
                return response()->json(['message' => 'Invalid image data'], 422);
            }
            if (strlen($bytes) > 3 * 1024 * 1024) {
                return response()->json(['message' => 'Photo must be under 3 MB'], 422);
            }
            $info = @getimagesizefromstring($bytes);
            if (!$info || empty($info['mime']) || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return response()->json(['message' => 'Only JPG, PNG, or WebP photos are allowed'], 422);
            }
            $ext = match ($info['mime']) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'jpg',
            };
        }

        $dir = public_path('uploads/avatars');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return response()->json(['message' => 'Could not prepare avatar storage'], 500);
        }

        $this->deleteOldAvatarFile($user->avatarUrl);
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $user->id) ?: 'staff';
        $filename = $safeId . '_' . time() . '.' . $ext;
        if (file_put_contents($dir . DIRECTORY_SEPARATOR . $filename, $bytes) === false) {
            return response()->json(['message' => 'Failed to save photo'], 500);
        }

        $avatarUrl = '/api/avatars/' . $filename;
        $user->update(['avatarUrl' => $avatarUrl]);

        return response()->json([
            'ok' => true,
            'avatarUrl' => $avatarUrl,
        ]);
    }

    public function removePhoto(Request $request)
    {
        $user = $request->user();
        $this->deleteOldAvatarFile($user->avatarUrl);
        $user->update(['avatarUrl' => null]);

        return response()->json([
            'ok' => true,
            'avatarUrl' => null,
        ]);
    }

    public function serveAvatar(string $filename)
    {
        $clean = basename($filename);
        if ($clean === '' || !preg_match('/^[a-zA-Z0-9_.-]+$/', $clean)) {
            abort(404);
        }
        $path = public_path('uploads/avatars') . DIRECTORY_SEPARATOR . $clean;
        if (!is_file($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    private function deleteOldAvatarFile(?string $avatarUrl): void
    {
        if (!$avatarUrl) {
            return;
        }
        if (!str_starts_with($avatarUrl, '/uploads/avatars/') && !str_starts_with($avatarUrl, '/api/avatars/')) {
            return;
        }
        $file = public_path('uploads/avatars') . DIRECTORY_SEPARATOR . basename($avatarUrl);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function filtered(Request $request, bool $active)
    {
        $query = $active ? $request->user()->scopeLeads()->active() : $request->user()->scopeLeads()->history();
        $query->with('owner')->orderByDesc('updatedAt');
        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $user = $request->user();

        return $query->limit(200)->get()->map(fn ($lead) => LeadJson::card($lead, $user))->values();
    }
}

