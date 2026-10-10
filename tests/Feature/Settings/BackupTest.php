<?php

namespace Tests\Feature\Settings;

use App\Models\Business;
use App\Models\DatabaseBackup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_downloads_a_full_sql_dump_and_it_is_recorded(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Pemilik Toko']);

        $response = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backup.download'));

        $response->assertOk();
        $this->assertStringContainsString('attachment; filename=primapos-backup-', (string) $response->headers->get('Content-Disposition'));
        $sql = $response->streamedContent();
        $this->assertStringContainsString('DROP TABLE IF EXISTS "users";', $sql);
        $this->assertMatchesRegularExpression('/create table "products"/i', $sql);
        $this->assertStringContainsString("'Pemilik Toko'", $sql);
        $this->assertStringContainsString($admin->password, $sql);
        $this->assertStringNotContainsString('INSERT INTO "sessions"', $sql);
        $this->assertStringEndsWith("COMMIT;\n", $sql);

        $backup = DatabaseBackup::query()->sole();
        $this->assertNotNull($backup->completed_at);
        $this->assertSame(strlen($sql), $backup->size_bytes);
        $this->assertGreaterThan(0, $backup->row_count);

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Backup')
                ->where('unavailableReason', null)
                ->where('backups.data.0.status_label', 'Selesai')
                ->where('backups.data.0.created_by', 'Pemilik Toko'));
    }

    public function test_dump_restores_into_an_empty_database(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Pemilik Toko']);
        $sql = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backup.download'))
            ->streamedContent();

        $restored = new \PDO('sqlite::memory:');
        $restored->exec($sql);

        $this->assertSame('Pemilik Toko', $restored->query("select name from users where id = {$admin->id}")->fetchColumn());
        $this->assertSame($admin->password, $restored->query("select password from users where id = {$admin->id}")->fetchColumn());
    }

    public function test_full_dump_is_refused_when_the_database_holds_several_businesses(): void
    {
        $admin = User::factory()->admin()->create();
        Business::query()->create(['name' => 'Toko Lain', 'slug' => 'toko-lain-backup', 'status' => Business::STATUS_ACTIVE]);

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backup.download'))
            ->assertRedirect(route('backup.index'));
        $this->assertSame(0, DatabaseBackup::query()->count());

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backup.index'))
            ->assertInertia(fn (Assert $page) => $page->whereType('unavailableReason', 'string'));
    }

    public function test_only_admin_can_back_up(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('backup.download'))
            ->assertForbidden();
    }

    public function test_backup_requires_a_confirmed_password(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('backup.download'))->assertRedirect(route('password.confirm'));
        $this->assertSame(0, DatabaseBackup::query()->count());
    }
}
