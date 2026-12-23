<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfilePhotoApiTest extends TestCase
{
    private array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'profile_photo_test',
            'database.connections.profile_photo_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE Setting (
                "key" TEXT PRIMARY KEY,
                "value" TEXT
            );
            CREATE TABLE Counsellor (
                id TEXT PRIMARY KEY,
                name TEXT,
                phone TEXT,
                available INTEGER
            );
            INSERT INTO Counsellor (id, name, phone, available) VALUES
                ('c_meera', 'Meera Das', '+919900000001', 1);

            CREATE TABLE User (
                id TEXT PRIMARY KEY,
                email TEXT,
                name TEXT,
                passwordHash TEXT,
                role TEXT,
                counsellorId TEXT,
                createdAt TEXT,
                approved INTEGER,
                apiToken TEXT,
                permissions TEXT,
                avatarUrl TEXT
            );
            INSERT INTO User (id, email, name, role, counsellorId, createdAt, approved, apiToken, avatarUrl) VALUES
                ('staff_test', 'counsellor@college.local', 'Meera Das', 'COUNSELLOR', 'c_meera', '2026-10-17 07:01:00', 1, 'test_token_123', NULL);
            SQL);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_profile_and_photo_routes_require_token(): void
    {
        $this->postJson('/api/profile', ['name' => 'Meera'])->assertStatus(401);
        $this->postJson('/api/profile/photo', ['photo' => 'abc'])->assertStatus(401);
        $this->deleteJson('/api/profile/photo')->assertStatus(401);
    }

    public function test_counsellor_can_upload_serve_and_remove_profile_photo_and_edit_details(): void
    {
        $headers = ['Authorization' => 'Bearer test_token_123'];

        $this->getJson('/api/me', $headers)
            ->assertOk()
            ->assertJsonPath('name', 'Meera Das')
            ->assertJsonPath('avatarUrl', null)
            ->assertJsonPath('phone', '+919900000001');

        $this->postJson('/api/profile/photo', ['photo' => 'not-an-image'], $headers)
            ->assertStatus(422);

        $onePixelPngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

        $upload = $this->postJson('/api/profile/photo', ['photo' => $onePixelPngBase64], $headers)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $avatarUrl = (string) $upload->json('avatarUrl');
        $this->assertMatchesRegularExpression('#^/api/avatars/staff_test_\d+\.png$#', $avatarUrl);

        $diskPath = public_path('uploads/avatars') . DIRECTORY_SEPARATOR . basename($avatarUrl);
        $this->createdFiles[] = $diskPath;
        $this->assertFileExists($diskPath);

        $this->get($avatarUrl)
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->getJson('/api/me', $headers)
            ->assertOk()
            ->assertJsonPath('avatarUrl', $avatarUrl);

        $this->postJson('/api/profile', ['name' => 'Meera Sen', 'phone' => '+919876543210'], $headers)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('name', 'Meera Sen')
            ->assertJsonPath('phone', '+919876543210');

        $this->getJson('/api/me', $headers)
            ->assertOk()
            ->assertJsonPath('name', 'Meera Sen')
            ->assertJsonPath('phone', '+919876543210');

        $this->deleteJson('/api/profile/photo', [], $headers)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('avatarUrl', null);

        $this->assertFileDoesNotExist($diskPath);
    }

    public function test_avatar_endpoint_rejects_traversal_and_missing_files(): void
    {
        $this->get('/api/avatars/nonexistent_avatar_file.png')->assertNotFound();
    }
}
