<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccessPermissionsTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'access_test',
            'database.connections.access_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User(id TEXT PRIMARY KEY, name, email, passwordHash, role, approved INTEGER, counsellorId, permissions TEXT, createdAt TEXT);
            CREATE TABLE Counsellor(id TEXT PRIMARY KEY, name, phone, available INTEGER, createdAt TEXT);
            CREATE TABLE Lead(id TEXT PRIMARY KEY, ownerId TEXT);
            INSERT INTO Counsellor VALUES('c1','Meera','9000000001',1,null),('pc1','Pending','9000000002',0,null),('dc1','DeclineMe','9000000003',1,null),('lc1','HasLeads','9000000004',1,null);
            INSERT INTO Lead VALUES('l1','lc1');
            SQL);
        DB::table('User')->insert([
            ['id' => 'a1', 'name' => 'Admin One', 'email' => 'admin@test.local', 'passwordHash' => 'x', 'role' => 'ADMIN', 'approved' => 1, 'counsellorId' => null, 'permissions' => null, 'createdAt' => now()->toDateTimeString()],
            ['id' => 'u1', 'name' => 'Meera', 'email' => 'meera@test.local', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 1, 'counsellorId' => 'c1', 'permissions' => null, 'createdAt' => now()->toDateTimeString()],
            ['id' => 'p1', 'name' => 'Pending', 'email' => 'pending@test.local', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 0, 'counsellorId' => 'pc1', 'permissions' => null, 'createdAt' => now()->toDateTimeString()],
            ['id' => 'd1', 'name' => 'DeclineMe', 'email' => 'decline@test.local', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 0, 'counsellorId' => 'dc1', 'permissions' => null, 'createdAt' => now()->toDateTimeString()],
            ['id' => 'l1', 'name' => 'HasLeads', 'email' => 'leads@test.local', 'passwordHash' => 'x', 'role' => 'COUNSELLOR', 'approved' => 0, 'counsellorId' => 'lc1', 'permissions' => null, 'createdAt' => now()->toDateTimeString()],
        ]);
        $this->admin = User::query()->findOrFail('a1');
    }

    public function test_ajax_save_custom_counsellor_permissions_strips_locked_key(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/permissions/u1', [
                'role' => 'COUNSELLOR',
                'permissions' => ['desk.leads', 'desk.tasks', 'admin.campaigns', 'admin.permissions'],
            ])
            ->assertOk()
            ->assertJsonPath('user.role', 'COUNSELLOR')
            ->assertJsonPath('user.count', 3)
            ->assertJsonPath('user.extraCount', 1)
            ->assertJsonPath('user.summary', '3 selected · 1 extra')
            ->assertJsonMissingPath('user.keys.'.array_search('admin.permissions', \App\Support\Access::allKeys(), true));

        $stored = json_decode((string) DB::table('User')->where('id', 'u1')->value('permissions'), true);
        $this->assertSame(['admin.campaigns', 'desk.leads', 'desk.tasks'], $stored);
    }

    public function test_ajax_save_defaults_become_null_permissions(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/permissions/u1', [
                'role' => 'COUNSELLOR',
                'permissions' => \App\Support\Access::defaults('COUNSELLOR'),
            ])
            ->assertOk()
            ->assertJsonPath('user.summary', 'Counsellor default (7)');

        $this->assertNull(DB::table('User')->where('id', 'u1')->value('permissions'));
    }

    public function test_ajax_last_admin_cannot_be_demoted(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/permissions/a1', ['role' => 'COUNSELLOR'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Keep at least one admin.');

        $this->assertSame('ADMIN', DB::table('User')->where('id', 'a1')->value('role'));
    }

    public function test_ajax_admin_role_gets_all_permissions(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/permissions/u1', ['role' => 'ADMIN'])
            ->assertOk()
            ->assertJsonPath('user.role', 'ADMIN')
            ->assertJsonPath('user.count', 16)
            ->assertJsonPath('user.summary', 'All 16 permissions');

        $this->assertNull(DB::table('User')->where('id', 'u1')->value('permissions'));
    }

    public function test_ajax_create_counsellor_and_duplicate_email(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/permissions/users', [
                'name' => 'New Counsellor',
                'email' => 'New@Test.local',
                'password' => 'long-password-1',
                'role' => 'COUNSELLOR',
                'phone' => '9000000099',
                'permissions' => ['desk.leads'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'COUNSELLOR')
            ->assertJsonPath('user.summary', '1 selected')
            ->assertJsonPath('user.approved', true);

        $this->assertDatabaseHas('User', ['email' => 'new@test.local', 'role' => 'COUNSELLOR', 'approved' => 1]);
        $this->assertDatabaseHas('Counsellor', ['name' => 'New Counsellor', 'phone' => '9000000099']);

        $this->actingAs($this->admin)
            ->postJson('/admin/permissions/users', [
                'name' => 'Dupe',
                'email' => 'new@test.local',
                'password' => 'long-password-1',
                'role' => 'COUNSELLOR',
                'phone' => '9000000000',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'That email already has a login.');
    }

    public function test_ajax_approve_and_decline(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/employees/p1/approve')
            ->assertOk()
            ->assertJsonPath('user.approved', true)
            ->assertJsonPath('user.id', 'p1');
        $this->assertSame(1, (int) DB::table('User')->where('id', 'p1')->value('approved'));
        $this->assertSame(1, (int) DB::table('Counsellor')->where('id', 'pc1')->value('available'));

        $this->actingAs($this->admin)
            ->postJson('/admin/employees/l1/decline')
            ->assertStatus(422)
            ->assertJsonPath('message', 'HasLeads already has leads, so the request cannot be deleted.');

        $this->actingAs($this->admin)
            ->postJson('/admin/employees/d1/decline')
            ->assertOk()
            ->assertJsonPath('id', 'd1')
            ->assertJsonPath('message', 'Staff request declined.');
        $this->assertDatabaseMissing('User', ['id' => 'd1']);
        $this->assertDatabaseMissing('Counsellor', ['id' => 'dc1']);
    }

    public function test_non_ajax_save_still_redirects(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/permissions/u1', ['role' => 'ADMIN'])
            ->assertRedirect('/admin/permissions?tab=users&edit=u1#edit-u1');
    }
}
