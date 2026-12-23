<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CsvImportPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        config([
            'app.env' => 'testing',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'database.default' => 'import_test',
            'database.connections.import_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Http::preventStrayRequests();

        DB::connection()->getPdo()->exec(<<<'SQL'
            CREATE TABLE User (id TEXT PRIMARY KEY, name TEXT, email TEXT, role TEXT, approved INTEGER, counsellorId TEXT, permissions TEXT);
            CREATE TABLE Lead (id TEXT PRIMARY KEY, phone TEXT, name TEXT, source TEXT, status TEXT, score TEXT, createdAt TEXT, updatedAt TEXT);
            CREATE TABLE FollowUp (id TEXT PRIMARY KEY, leadId TEXT, status TEXT, dueAt TEXT);
            CREATE TABLE WhatsAppMessage (id TEXT PRIMARY KEY, leadId TEXT, status TEXT);
            CREATE TABLE Setting (key TEXT PRIMARY KEY, value TEXT);
            SQL);

        DB::table('Lead')->insert([
            'id' => 'l1',
            'phone' => '+919999888877',
            'name' => 'Existing Student',
            'source' => 'shiksha',
            'status' => 'NEW',
            'score' => 'WARM',
            'createdAt' => now()->toDateTimeString(),
            'updatedAt' => now()->toDateTimeString(),
        ]);
    }

    private function admin(): User
    {
        $u = new User();
        $u->forceFill([
            'id' => 'u_admin',
            'name' => 'Admission Admin',
            'email' => 'admin@xavier.local',
            'role' => 'ADMIN',
            'approved' => true,
            'counsellorId' => null,
            'permissions' => null,
        ]);

        return $u;
    }

    public function test_import_page_renders_studio_layout_and_portal_counts(): void
    {
        $res = $this->actingAs($this->admin())->get('/admin/import');

        $res->assertOk();
        $res->assertSee('imp-studio', false);
        $res->assertSee('Shiksha');
        $res->assertSee('CollegeDunia');
        $res->assertSee('CollegeDekho');
        $res->assertSee('1 on desk');
        $res->assertSee('Expected columns');
        $res->assertSee('Download sample CSV');
        $res->assertSee('Import CSV');
        $res->assertSee('live.css?v=123', false);
    }

    public function test_scan_import_classifies_rows_accurately(): void
    {
        $csv = implode("\n", [
            'name,phone,city,course,stream,percentage,consent',
            'Ravi Kumar,9876543210,Bhubaneswar,Bachelor of Hotel Management,Science,78,yes',
            'Anita Das,9123456789,Cuttack,Diploma in Hotel Management,Arts,64,no',
            'Dup Ravi,9876543210,Puri,Bachelor of Hotel Management,Commerce,70,yes',
            'Existing,9999888877,Cuttack,Master of Hotel Management,Arts,62,yes',
            'Bad Phone,123,Puri,BHM,Science,55,yes',
        ]);
        $file = UploadedFile::fake()->createWithContent('shiksha.csv', $csv);

        $res = $this->actingAs($this->admin())->post('/admin/import/scan', [
            'file' => $file,
            'source' => 'shiksha',
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJson([
                'total' => 5,
                'canImport' => true,
                'missing' => [],
                'counts' => [
                    'ready' => 1,
                    'quiet' => 1,
                    'already' => 1,
                    'duplicate' => 1,
                    'bad' => 1,
                ],
            ]);
    }
}
