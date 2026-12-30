<?php

namespace Tests\Feature;

use App\Models\CricketSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class AdminDatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_non_admins_cannot_download_database_backup(): void
    {
        $this->get('/admin/database-backup')->assertRedirect('/login');

        $regularUser = User::factory()->create(['is_admin' => false]);
        $this->actingAs($regularUser)
            ->get('/admin/database-backup')
            ->assertForbidden();
    }

    public function test_admin_can_download_valid_restorable_sql_backup(): void
    {
        $admin = User::factory()->create([
            'name' => "O'Brien Admin",
            'email' => 'admin@cricapp.in',
            'is_admin' => true,
        ]);

        CricketSnapshot::saveSnapshot(
            'scorecard:test-uuid',
            'scorecard',
            'test-uuid',
            ['status' => 'success', 'data' => ['batting' => [['name' => 'Virat Kohli', 'runs' => 75]]]],
            'cricapi',
            true,
            'sig1'
        );

        $response = $this->actingAs($admin)->get('/admin/database-backup');

        $response->assertOk();
        $this->assertStringContainsString('application/sql', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.sql', (string) $response->headers->get('Content-Disposition'));

        $sqlContent = $response->streamedContent();
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS', $sqlContent);
        $this->assertStringContainsString('INSERT INTO "users"', $sqlContent);
        $this->assertStringContainsString('INSERT INTO "cricket_snapshots"', $sqlContent);
        $this->assertStringContainsString('Virat Kohli', $sqlContent);

        // Verify the exported SQL cleanly imports into a fresh SQLite database
        $freshPdo = new PDO('sqlite::memory:');
        $freshPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $freshPdo->exec($sqlContent);

        $restoredEmail = $freshPdo->query('SELECT email FROM users WHERE is_admin = 1 LIMIT 1')->fetchColumn();
        $this->assertSame('admin@cricapp.in', $restoredEmail);

        $restoredKey = $freshPdo->query("SELECT snapshot_key FROM cricket_snapshots WHERE match_id = 'test-uuid' LIMIT 1")->fetchColumn();
        $this->assertSame('scorecard:test-uuid', $restoredKey);
    }

    public function test_admin_navigation_shows_database_backup_link_only_for_admins(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($admin)
            ->get('/feed')
            ->assertOk()
            ->assertSee(route('admin.database-backup'), false);

        $this->actingAs($user)
            ->get('/feed')
            ->assertOk()
            ->assertDontSee(route('admin.database-backup'), false);
    }
}
