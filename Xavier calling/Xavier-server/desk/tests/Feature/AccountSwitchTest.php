<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountSwitchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'switch_test',
            'database.connections.switch_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User(id TEXT PRIMARY KEY, name, email, role, approved INTEGER, counsellorId);
            INSERT INTO User VALUES
                ('a','Admin','admin@test.local','ADMIN',1,NULL),
                ('b','Meera','meera@test.local','COUNSELLOR',1,'m'),
                ('c','Raj','raj@test.local','COUNSELLOR',1,'r'),
                ('p','Pending','pending@test.local','COUNSELLOR',0,NULL);
            CREATE TABLE Lead(id TEXT, name, phone, city, status, email, courseInterest, updatedAt, ownerId);
            INSERT INTO Lead(id,name,ownerId) VALUES ('1','Test One','m'), ('2','Test Two','r');
            SQL);
    }

    public function test_admin_can_only_open_approved_staff_and_return(): void
    {
        $this->actingAs(User::findOrFail('a'));
        $this->view('partials.desk-tools')->assertSee('Meera')->assertSee('Raj')->assertDontSee('pending@test.local');
        $this->post('/account/staff/p')->assertNotFound();
        $this->post('/account/staff/a')->assertNotFound();
        $this->post('/account/staff/b')->assertRedirect('/')->assertSessionHas('staff_view.staff', 'b');
        $this->get('/search?q=Test')->assertJsonCount(1, 'leads')->assertJsonPath('leads.0.id', '1');
        $this->get('/admin/permissions')->assertRedirect('/employee');
        $this->post('/account/staff/c')->assertRedirect('/');
        $this->get('/search?q=Test')->assertJsonCount(1, 'leads')->assertJsonPath('leads.0.id', '2');
        $this->post('/account/return')->assertRedirect('/')->assertSessionMissing('staff_view');
        $this->get('/search?q=Test')->assertJsonCount(2, 'leads');
    }

    public function test_staff_and_guests_cannot_switch(): void
    {
        $this->post('/account/staff/b')->assertRedirect('/login');
        $this->actingAs(User::findOrFail('b'));
        $this->view('partials.desk-tools')->assertDontSee('raj@test.local')->assertDontSee('/account/staff/');
        $this->post('/account/staff/c')->assertRedirect('/employee')->assertSessionMissing('staff_view');
        $this->post('/account/return')->assertRedirect('/employee');
        $this->get('/search?q=Test')->assertJsonCount(1, 'leads');
    }

    public function test_revoked_staff_access_stops_the_next_request(): void
    {
        $this->actingAs(User::findOrFail('a'))->post('/account/staff/b')->assertRedirect('/');
        User::whereKey('b')->update(['approved' => false]);
        $this->get('/search?q=Test')->assertRedirect('/')->assertSessionMissing('staff_view');
    }
}
