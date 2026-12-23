<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConnectTest extends TestCase
{
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config(['app.env' => 'testing', 'cache.default' => 'array', 'session.driver' => 'array', 'database.default' => 'connecttest',
            'database.connections.connecttest' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        Http::preventStrayRequests();
        DB::connection()->getPdo()->exec("
            CREATE TABLE Counsellor(id TEXT);
            INSERT INTO Counsellor VALUES('one');
            CREATE TABLE Setting(key,value);
            CREATE TABLE Lead(id TEXT PRIMARY KEY, ownerId TEXT, name,phone,courseInterest,city,language,status,score,consent,isTest,updatedAt,interested,callbackOk);
            INSERT INTO Lead VALUES('a','one','Ananya Sen','+919000000000','Hotel Management','Cuttack','HI','NEW','HOT',1,0,null,null,1),
            ('b','two','Other Student','+919000000001',null,null,'HI','NEW','HOT',1,0,null,null,1);
            CREATE TABLE Note(id,leadId,authorId,body,createdAt);
            CREATE TABLE WhatsAppMessage(leadId,toPhone,createdAt,template,status,lastError);
            CREATE TABLE CampusVisit(leadId,scheduledAt,status);
            CREATE TABLE DialJob(followUpId,status,updatedAt,leadId,lastError);
            CREATE TABLE FollowUp(id TEXT PRIMARY KEY, leadId,counsellorId,createdAt,dueAt,reason,status,completedAt,autoCall,dispatchKey,scheduledPhone,voiceState,reminderState,remindAt,providerCallId);
            CREATE TABLE Call(id,leadId,counsellorId,direction,toNumber,status,outcome,summary,startedAt,endedAt,createdAt);
        ");
        $this->staff = new User(['id' => 'u', 'role' => 'COUNSELLOR', 'approved' => true, 'counsellorId' => 'one', 'name' => 'Counsellor']);
    }

    public function test_only_approved_linked_counsellors(): void
    {
        $this->get('/counsellor')->assertRedirect('/login');
        foreach ([['role' => 'ADMIN'], ['approved' => false], ['counsellorId' => 'missing'], ['permissions' => []]] as $changes) {
            $this->actingAs((clone $this->staff)->fill($changes))->get('/counsellor')->assertForbidden();
        }
    }

    public function test_scope_and_permissions(): void
    {
        $this->actingAs($this->staff);
        $this->get('/counsellor')->assertOk()->assertSee('Ananya Sen')->assertDontSee('Other Student');
        $this->get('/counsellor?student=b')->assertNotFound();
        $this->post('/counsellor/b/log', ['outcome' => 'BUSY'])->assertNotFound();
        $this->post('/counsellor/b/ai')->assertNotFound();
        $this->post('/counsellor/b/note', ['body' => 'Private'])->assertNotFound();
        $this->staff->permissions = ['desk.leads'];
        $this->get('/counsellor')->assertOk()->assertDontSee('Call student')->assertDontSee('WhatsApp')->assertDontSee('Campus visit');
        $this->post('/counsellor/a/log', ['outcome' => 'BUSY'])->assertRedirect('/');
        $this->assertDatabaseCount('Call', 0);
    }

    public function test_wrong_number_blocks_outreach(): void
    {
        $this->actingAs($this->staff);
        DB::table('DialJob')->insert(['leadId' => 'a', 'status' => 'PENDING']);
        DB::table('WhatsAppMessage')->insert(['leadId' => 'a', 'toPhone' => '+919000000000', 'status' => 'QUEUED']);
        $this->post('/counsellor/a/log', ['outcome' => 'WRONG_NUMBER'])->assertRedirect();
        $this->assertDatabaseHas('Lead', ['id' => 'a', 'consent' => 0]);
        $this->assertDatabaseHas('DialJob', ['status' => 'CANCELLED']);
        $this->assertDatabaseHas('WhatsAppMessage', ['status' => 'SKIPPED']);
        $this->post('/counsellor/a/ai')->assertForbidden();
    }

    public function test_workflow(): void
    {
        $this->actingAs($this->staff);
        $this->post('/counsellor/a/log', ['outcome' => 'CALLBACK'])->assertSessionHasErrors('dueAt');
        $this->assertDatabaseCount('Call', 0);
        $date = now('Asia/Kolkata')->addDays(2)->setTime(9, 0);
        $this->post('/counsellor/a/log', ['outcome' => 'CALLBACK', 'dueAt' => $date->format('Y-m-d\TH:i'), 'summary' => 'Fees'])->assertRedirect();
        $this->assertDatabaseHas('Call', ['outcome' => 'CALLBACK', 'counsellorId' => 'one']);
        $this->assertDatabaseHas('FollowUp', ['autoCall' => 0, 'dueAt' => $date->utc()->toDateTimeString()]);
        $this->get('/counsellor?view=later&student=a')->assertOk()->assertSee('Fees');
        $this->post('/counsellor/reminders/'.DB::table('FollowUp')->value('id').'/done')->assertRedirect();
        $this->assertDatabaseHas('FollowUp', ['status' => 'DONE']);
        $this->post('/counsellor/a/log', ['outcome' => 'INTERESTED'])->assertRedirect();
        $this->assertDatabaseHas('Lead', ['status' => 'INTERESTED']);
        Http::assertNothingSent();
    }
}
