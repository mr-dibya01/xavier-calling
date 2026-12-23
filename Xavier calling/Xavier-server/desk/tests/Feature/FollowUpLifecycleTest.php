<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\FollowUpDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FollowUpLifecycleTest extends TestCase
{
    private User $admin;
    private User $counsellorA;
    private User $counsellorB;
    private User $restricted;
    private Lead $leadA;
    private Lead $leadB;
    private FollowUpDispatcher $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'followup_e2e',
            'database.connections.followup_e2e' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'services.movoice' => ['key' => 'fake', 'agent' => 'test-agent', 'base' => 'https://mock.test'],
        ]);
        Http::preventStrayRequests();
        $_ENV['WAUPER_CHANNEL_TOKEN'] = 'test-token';
        $_ENV['WAUPER_PHONE_ID'] = 'mock-phone';
        $_ENV['WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER'] = 'mock_reminder';

        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'Asia/Kolkata')->utc());

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, passwordHash TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT, apiToken TEXT);
            CREATE TABLE Counsellor (id TEXT PRIMARY KEY, name TEXT, phone TEXT, available INTEGER);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, name TEXT, phone TEXT, email TEXT, city TEXT, stream TEXT, percentage REAL, appearing INTEGER, courseInterest TEXT, studyLevel TEXT, interested INTEGER, entranceExam TEXT, intakeYear TEXT, parentPhone TEXT, bestTime TEXT, language TEXT, source TEXT, consent INTEGER, callbackOk INTEGER, parentDecision TEXT, budgetComfort TEXT, referralCode TEXT, referredByCode TEXT, isTest INTEGER, status TEXT, score TEXT, ownerId TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE Note (id TEXT PRIMARY KEY, leadId TEXT, authorId TEXT, body TEXT, createdAt TEXT);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, dueAt TEXT, autoCall INTEGER, status TEXT, reason TEXT, createdAt TEXT, completedAt TEXT);
            CREATE TABLE DialJob (id TEXT PRIMARY KEY, leadId TEXT, followUpId TEXT, kind TEXT, status TEXT, nextAttemptAt TEXT, attempts INTEGER, lastError TEXT, updatedAt TEXT);
            CREATE TABLE "Call" (id TEXT PRIMARY KEY, leadId TEXT, counsellorId TEXT, direction TEXT, status TEXT, outcome TEXT, summary TEXT, startedAt TEXT, endedAt TEXT, durationSec INTEGER, recordingUrl TEXT);
            CREATE TABLE CampusVisit (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, scheduledAt TEXT, createdAt TEXT);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, toPhone TEXT, template TEXT, body TEXT, sendAt TEXT, createdAt TEXT, status TEXT, lastError TEXT);
            SQL);

        foreach ([
            '2026_12_16_000001_create_movoice_calls_table',
            '2026_12_17_000001_schedule_follow_up_channels',
            '2026_12_22_000001_enhance_follow_ups_workflow',
        ] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }

        DB::table('Setting')->insert([
            ['key' => 'callingStart', 'value' => '9'],
            ['key' => 'callingEnd', 'value' => '20'],
            ['key' => 'collegeName', 'value' => 'Xavier Hotel Management'],
        ]);
        DB::table('Counsellor')->insert([
            ['id' => 'c1', 'name' => 'Meera Das', 'phone' => '+919900000001', 'available' => 1],
            ['id' => 'c2', 'name' => 'Rajesh Rout', 'phone' => '+919900000002', 'available' => 1],
        ]);
        DB::table('User')->insert([
            ['id' => 'u-adm', 'name' => 'Admin Desk', 'email' => 'admin@xchm.in', 'passwordHash' => 'x', 'role' => 'ADMIN', 'approved' => 1, 'counsellorId' => null, 'permissions' => null, 'apiToken' => 'tok-admin'],
            ['id' => 'u-c1', 'name' => 'Meera Das', 'email' => 'meera@xchm.in', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 1, 'counsellorId' => 'c1', 'permissions' => null, 'apiToken' => 'tok-c1'],
            ['id' => 'u-c2', 'name' => 'Rajesh Rout', 'email' => 'rajesh@xchm.in', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 1, 'counsellorId' => 'c2', 'permissions' => null, 'apiToken' => 'tok-c2'],
            ['id' => 'u-no', 'name' => 'Restricted Staff', 'email' => 'no@xchm.in', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 1, 'counsellorId' => 'c1', 'permissions' => json_encode(['desk.leads']), 'apiToken' => 'tok-no'],
        ]);
        DB::table('Lead')->insert([
            ['id' => 'l1', 'name' => 'Ritesh Panda', 'phone' => '+919876543210', 'city' => 'Bhubaneswar', 'courseInterest' => 'BHM', 'language' => 'HI', 'source' => 'website', 'consent' => 1, 'callbackOk' => 1, 'isTest' => 0, 'status' => 'INTERESTED', 'score' => 'HOT', 'ownerId' => 'c1', 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'l2', 'name' => 'Sneha Mohanty', 'phone' => '+919876543211', 'city' => 'Cuttack', 'courseInterest' => 'DHM', 'language' => 'OR', 'source' => 'whatsapp', 'consent' => 1, 'callbackOk' => 1, 'isTest' => 0, 'status' => 'NEW', 'score' => 'WARM', 'ownerId' => 'c2', 'createdAt' => now(), 'updatedAt' => now()],
        ]);
        DB::table('Note')->insert([
            'id' => 'n1', 'leadId' => 'l1', 'authorId' => 'u-c1', 'body' => 'Student asked about hostel & placement fees.', 'createdAt' => now(),
        ]);

        $this->admin = User::findOrFail('u-adm');
        $this->counsellorA = User::findOrFail('u-c1');
        $this->counsellorB = User::findOrFail('u-c2');
        $this->restricted = User::findOrFail('u-no');
        $this->leadA = Lead::findOrFail('l1');
        $this->leadB = Lead::findOrFail('l2');
        $this->worker = app(FollowUpDispatcher::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        unset($_ENV['WAUPER_CHANNEL_TOKEN'], $_ENV['WAUPER_PHONE_ID'], $_ENV['WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER']);
        parent::tearDown();
    }

    public function test_end_to_end_create_due_overdue_reschedule_edit_complete_next_cancel_and_history(): void
    {
        Http::fake([
            '*/messages' => Http::response(['ok' => true]),
            'mock.test/calls' => Http::response(['success' => true, 'data' => ['id' => 'mc-1']]),
        ]);

        // 1. CREATE (12:00 IST today, future relative to 10:00 IST)
        $this->actingAs($this->counsellorA)
            ->post('/employee/follow-ups', [
                'leadId' => $this->leadA->id,
                'dueAt' => '2026-12-22',
                'dueTime' => '12:00',
                'reason' => 'Fee breakdown discussion',
                'note' => 'Call with father joined',
                'autoCall' => '1',
            ])
            ->assertRedirect();

        $f1 = FollowUp::where('leadId', $this->leadA->id)->firstOrFail();
        $this->assertSame(FollowUp::STATUS_PENDING, $f1->status);
        $this->assertSame('Call with father joined', $f1->note);
        $this->assertStringContainsString('hostel & placement fees', (string) $f1->previousContext);

        // Verify visible in Due Today section
        $this->actingAs($this->counsellorA)
            ->get('/employee/follow-ups?bucket=today')
            ->assertOk()
            ->assertSee('Fee breakdown discussion')
            ->assertSee('Call with father joined');

        // Reject exact duplicate on same lead + date/time
        $this->actingAs($this->counsellorA)
            ->post('/employee/follow-ups', [
                'leadId' => $this->leadA->id,
                'dueAt' => '2026-12-22',
                'dueTime' => '12:00',
                'reason' => 'Duplicate entry',
                'autoCall' => '0',
            ])
            ->assertSessionHasErrors('dueAt');

        // 2. DUE -> SCHEDULER REMINDER (15 mins prior = 11:45 IST), ZERO DUPLICATES across multiple ticks
        Carbon::setTestNow(Carbon::parse('2026-12-22 11:45:00', 'Asia/Kolkata')->utc());
        $this->worker->tick();
        $this->worker->tick();
        Http::assertSentCount(1);
        $this->assertSame(1, WhatsAppMessage::where('followUpId', $f1->id)->where('template', 'follow-up-reminder')->count());
        $this->assertNotNull($f1->fresh()->staffReminderSentAt);

        // 3. OVERDUE AUTO-DETECTION (real-time + scheduler transition)
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:10:00', 'Asia/Kolkata')->utc());
        $this->assertTrue($f1->fresh()->isOverdue());
        $this->actingAs($this->counsellorA)
            ->get('/employee/follow-ups?bucket=overdue')
            ->assertOk()
            ->assertSee('Fee breakdown discussion');

        // Scheduler automatically marks status = OVERDUE cleanly
        $f1->update(['voiceState' => 'missed', 'reminderState' => 'sent']); // simulate missed call window for overdue sweep
        $this->worker->tick();
        $this->worker->tick();
        $f1->refresh();
        $this->assertSame(FollowUp::STATUS_OVERDUE, $f1->status);
        $this->assertNotNull($f1->overdueAt);
        $this->assertNotNull($f1->overdueNotifiedAt);

        // 4. RESCHEDULE OVERDUE -> PRESERVES OLD HISTORY + CREATES LINKED NEW ROW
        $this->actingAs($this->counsellorA)
            ->post("/employee/follow-ups/{$f1->id}/reschedule", [
                'dueAt' => '2026-12-23',
                'dueTime' => '15:00',
                'reason' => 'Fee + hostel confirmation',
                'resolutionNote' => 'Student was in college practicals',
                'note' => 'Call at 3 PM sharp',
                'autoCall' => '1',
            ])
            ->assertRedirect();

        $f1->refresh();
        $this->assertSame(FollowUp::STATUS_RESCHEDULED, $f1->status);
        $this->assertSame('Fee breakdown discussion', $f1->reason);
        $this->assertSame('Student was in college practicals', $f1->resolutionNote);
        $this->assertNotNull($f1->rescheduledToId);
        $this->assertNotNull($f1->rescheduledAt);

        $f2 = FollowUp::findOrFail($f1->rescheduledToId);
        $this->assertSame(FollowUp::STATUS_PENDING, $f2->status);
        $this->assertSame($f1->id, $f2->parentFollowUpId);
        $this->assertSame($f1->id, $f2->rootFollowUpId);
        $this->assertSame('Call at 3 PM sharp', $f2->note);
        $this->assertStringContainsString('Student was in college practicals', (string) $f2->previousContext);

        // Old rescheduled item appears in Rescheduled tab & new one in Upcoming tab
        $this->actingAs($this->counsellorA)
            ->get('/employee/follow-ups?bucket=rescheduled')
            ->assertOk()
            ->assertSee('Fee breakdown discussion')
            ->assertSee('Student was in college practicals');

        $this->actingAs($this->counsellorA)
            ->get('/employee/follow-ups?bucket=upcoming')
            ->assertOk()
            ->assertSee('Fee + hostel confirmation');

        // 5. EDIT F2
        $this->actingAs($this->counsellorA)
            ->post("/employee/follow-ups/{$f2->id}", [
                'reason' => 'Fee + hostel + scholarship discussion',
                'dueAt' => '2026-12-23',
                'dueTime' => '15:30',
                'note' => 'Check scholarship eligibility too',
                'autoCall' => '0',
            ])
            ->assertRedirect();

        $f2->refresh();
        $this->assertSame('Fee + hostel + scholarship discussion', $f2->reason);
        $this->assertSame('Check scholarship eligibility too', $f2->note);
        $this->assertFalse($f2->autoCall);

        // 6. COMPLETE + DIRECTLY SCHEDULE NEXT FOLLOW-UP (F3)
        $this->actingAs($this->counsellorA)
            ->post("/employee/follow-ups/{$f2->id}/done", [
                'resolutionNote' => 'Agreed to visit campus with parents',
                'scheduleNext' => '1',
                'nextDueAt' => '2026-12-25',
                'nextDueTime' => '11:00',
                'nextReason' => 'Campus visit confirmation',
                'nextNote' => 'Confirm bus timing',
                'nextAutoCall' => '1',
            ])
            ->assertRedirect();

        $f2->refresh();
        $this->assertSame(FollowUp::STATUS_DONE, $f2->status);
        $this->assertSame('Agreed to visit campus with parents', $f2->resolutionNote);
        $this->assertNotNull($f2->completedAt);

        $f3 = FollowUp::where('parentFollowUpId', $f2->id)->firstOrFail();
        $this->assertSame(FollowUp::STATUS_PENDING, $f3->status);
        $this->assertSame($f1->id, $f3->rootFollowUpId);
        $this->assertSame('Campus visit confirmation', $f3->reason);
        $this->assertStringContainsString('Agreed to visit campus with parents', (string) $f3->previousContext);

        // 7. CANCEL F3 & VERIFY COMPLETE TIMELINE ON LEAD DETAIL
        $this->actingAs($this->counsellorA)
            ->post("/employee/follow-ups/{$f3->id}/cancel", [
                'cancelReason' => 'Student shifted admission plan',
            ])
            ->assertRedirect();

        $f3->refresh();
        $this->assertSame(FollowUp::STATUS_CANCELLED, $f3->status);
        $this->assertSame('Student shifted admission plan', $f3->resolutionNote);
        $this->assertNotNull($f3->cancelledAt);

        // Run scheduler again: cancelled/rescheduled rows must NEVER trigger WhatsApp/calls
        Carbon::setTestNow(Carbon::parse('2026-12-25 10:45:00', 'Asia/Kolkata')->utc());
        $this->worker->tick();
        Http::assertSentCount(1); // Still only the 1 reminder from Step 2!

        // Lead Detail shows complete timeline/history (F1 Rescheduled, F2 Completed, F3 Cancelled)
        $this->actingAs($this->counsellorA)
            ->get("/employee/leads/{$this->leadA->id}")
            ->assertOk()
            ->assertSee('Complete Follow-up Timeline (3)')
            ->assertSee('Fee breakdown discussion')
            ->assertSee('Fee + hostel + scholarship discussion')
            ->assertSee('Campus visit confirmation')
            ->assertSee('Student shifted admission plan');
    }

    public function test_authorization_admin_counsellor_filters_and_api_endpoints(): void
    {
        $fA = FollowUp::create([
            'id' => 'fa1', 'leadId' => 'l1', 'counsellorId' => 'c1',
            'dueAt' => now()->addHours(2), 'reason' => 'Alpha follow up',
            'note' => 'Counsellor A task', 'status' => FollowUp::STATUS_PENDING, 'autoCall' => false, 'createdAt' => now(),
        ]);
        $fB = FollowUp::create([
            'id' => 'fb1', 'leadId' => 'l2', 'counsellorId' => 'c2',
            'dueAt' => now()->addHours(3), 'reason' => 'Beta follow up',
            'note' => 'Counsellor B task', 'status' => FollowUp::STATUS_PENDING, 'autoCall' => false, 'createdAt' => now(),
        ]);

        // Counsellor A cannot mutate Counsellor B's follow-up (404 from scopeLeads)
        $this->actingAs($this->counsellorA)
            ->post("/employee/follow-ups/{$fB->id}/done")
            ->assertNotFound();
        $this->actingAs($this->counsellorA)
            ->post("/employee/follow-ups/{$fB->id}/cancel")
            ->assertNotFound();

        // Restricted user without desk.followups permission is denied (redirect to / on web, 403 on API)
        $this->actingAs($this->restricted)
            ->get('/employee/follow-ups')
            ->assertRedirect('/');
        $this->actingAs($this->restricted)
            ->post('/employee/follow-ups', ['leadId' => 'l1', 'dueAt' => '2026-12-23', 'reason' => 'Test'])
            ->assertRedirect('/');

        // Admin sees all & can filter by specific counsellor
        $this->actingAs($this->admin)
            ->get('/employee/follow-ups')
            ->assertOk()
            ->assertSee('Alpha follow up')
            ->assertSee('Beta follow up');

        $this->actingAs($this->admin)
            ->get('/employee/follow-ups?owner=c2')
            ->assertOk()
            ->assertDontSee('Alpha follow up')
            ->assertSee('Beta follow up');

        // API validation + auth + reschedule/complete/cancel cycle
        $this->withHeader('Authorization', 'Bearer tok-no')
            ->getJson('/api/follow-ups')
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer tok-c1')
            ->getJson('/api/follow-ups')
            ->assertOk()
            ->assertJsonPath('followUps.0.id', 'fa1')
            ->assertJsonPath('followUps.0.note', 'Counsellor A task');

        // Past reschedule rejected
        $this->withHeader('Authorization', 'Bearer tok-c1')
            ->postJson("/api/follow-ups/{$fA->id}/reschedule", ['dueAt' => '2026-12-20', 'dueTime' => '10:00'])
            ->assertStatus(422);

        $rescheduleResp = $this->withHeader('Authorization', 'Bearer tok-c1')
            ->postJson("/api/follow-ups/{$fA->id}/reschedule", [
                'dueAt' => '2026-12-24',
                'dueTime' => '14:30',
                'resolutionNote' => 'Requested afternoon slot',
                'note' => 'Call after lunch',
            ])
            ->assertOk()
            ->assertJsonPath('previousId', 'fa1');

        $nextId = $rescheduleResp->json('nextId');
        $this->withHeader('Authorization', 'Bearer tok-c1')
            ->postJson("/api/follow-ups/{$nextId}/done", [
                'resolutionNote' => 'Done via mobile',
                'scheduleNext' => true,
                'nextDueAt' => '2026-12-26',
                'nextDueTime' => '11:00',
                'nextReason' => 'Document upload check',
            ])
            ->assertOk()
            ->assertJsonPath('completedId', $nextId);
    }
}
