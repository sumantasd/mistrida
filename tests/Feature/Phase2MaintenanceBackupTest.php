<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Maintenance\Index as MaintenanceIndex;
use App\Models\ActivityLog;
use App\Models\BackupRecord;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class Phase2MaintenanceBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9198888'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_permissions_backup_creation_checksum_verification_and_delete_safety(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        // Seed a public file and a private KYC file to verify file backup scope
        Storage::disk('public')->put('cms/media/logo.png', 'png-data');
        Storage::disk('local')->put('kyc/secret_id.pdf', 'private-kyc');

        $superAdmin = $this->makeUser('super_admin', '00001');
        $admin = $this->makeUser('admin', '00002');
        $staff = $this->makeUser('staff', '00003');
        $customer = $this->makeUser('customer', '00004');

        $this->actingAs($customer, 'web')->get('/admin/maintenance')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/maintenance')->assertForbidden();
        $this->actingAs($admin, 'web')->get('/admin/maintenance')->assertOk();
        $this->actingAs($superAdmin, 'web')->get('/admin/maintenance')->assertOk();

        // Admin has view permissions only, not create/delete/restore/download
        Sanctum::actingAs($admin, ['admin']);
        $this->getJson('/api/v1/admin/maintenance/health')->assertOk();
        $this->getJson('/api/v1/admin/maintenance/backups')->assertOk();
        $this->postJson('/api/v1/admin/maintenance/backups/database')->assertForbidden();

        // Super Admin creates DB backup & File backup
        Sanctum::actingAs($superAdmin, ['super_admin']);
        $dbResp = $this->postJson('/api/v1/admin/maintenance/backups/database')->assertStatus(201);
        $dbId = (int) $dbResp->json('data.id');
        $dbNumber = (string) $dbResp->json('data.backup_number');
        $this->assertTrue((bool) $dbResp->json('data.is_verified'));
        $this->assertNotEmpty($dbResp->json('data.checksum_sha256'));
        $this->assertArrayNotHasKey('file_path', $dbResp->json('data'));

        $fileResp = $this->postJson('/api/v1/admin/maintenance/backups/files')->assertStatus(201);
        $fileId = (int) $fileResp->json('data.id');

        // Verify ZipArchive contains public file and EXCLUDES private KYC
        $fileRec = BackupRecord::query()->findOrFail($fileId);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('local')->path($fileRec->file_path)) === true);
        $this->assertNotFalse($zip->locateName('public/cms/media/logo.png'));
        $this->assertFalse($zip->locateName('kyc/secret_id.pdf'));
        $zip->close();

        // Latest successful backup cannot be deleted
        $this->deleteJson("/api/v1/admin/maintenance/backups/{$dbId}")->assertUnprocessable();

        // Download authorized for super_admin, forbidden for admin
        Sanctum::actingAs($admin, ['admin']);
        $this->get("/api/v1/admin/maintenance/backups/{$dbId}/download")->assertForbidden();
        Sanctum::actingAs($superAdmin, ['super_admin']);
        $this->get("/api/v1/admin/maintenance/backups/{$dbId}/download")->assertOk();

        // Restore requires exact typed confirmation phrase & creates pre_restore backup
        $this->postJson("/api/v1/admin/maintenance/backups/{$dbId}/restore", [
            'confirmation_phrase' => 'WRONG PHRASE',
        ])->assertUnprocessable();

        $this->postJson("/api/v1/admin/maintenance/backups/{$dbId}/restore", [
            'confirmation_phrase' => "RESTORE DATABASE {$dbNumber}",
        ])->assertOk();

        $this->assertSame(1, BackupRecord::query()->where('trigger_source', 'pre_restore')->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'backup.restore_staged']);

        // Tampering with a backup file causes verification_failed
        $dbRec = BackupRecord::query()->findOrFail($dbId);
        Storage::disk('local')->put($dbRec->file_path, 'tampered-content');
        $this->postJson("/api/v1/admin/maintenance/backups/{$dbId}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'verification_failed')
            ->assertJsonPath('data.is_verified', false);
    }

    public function test_maintenance_mode_recovery_health_storage_cleanup_and_livewire_tabs(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $superAdmin = $this->makeUser('super_admin', '10001');
        Sanctum::actingAs($superAdmin, ['super_admin']);

        // Health response must not expose secrets
        $health = $this->getJson('/api/v1/admin/maintenance/health')->assertOk();
        $json = json_encode($health->json());
        $this->assertStringNotContainsString('APP_KEY', (string) $json);
        $this->assertStringNotContainsString('DB_PASSWORD', (string) $json);

        // Enable maintenance mode -> public '/' returns 503, admin '/admin/maintenance' still 200
        $this->putJson('/api/v1/admin/maintenance/status', [
            'maintenance_mode' => true,
            'message' => 'Upgrading servers',
        ])->assertOk();

        $this->get('/')->assertStatus(503)->assertSee('Scheduled Maintenance');
        $this->actingAs($superAdmin, 'web')->get('/admin/maintenance')->assertOk();

        // Temp cleanup deletes only tmp files, never backups or private KYC
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0777, true);
        }
        file_put_contents($tmpDir.'/test_cleanup_dummy.tmp', 'tmp');

        $this->postJson('/api/v1/admin/maintenance/storage/cleanup-temp')
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        $this->assertFileDoesNotExist($tmpDir.'/test_cleanup_dummy.tmp');

        // Livewire UI renders across all 9 tabs
        $this->actingAs($superAdmin, 'web');
        Livewire::test(MaintenanceIndex::class)
            ->assertSee('Maintenance & Backup', false)
            ->set('activeTab', 'database')
            ->set('activeTab', 'files')
            ->set('activeTab', 'schedule')
            ->set('activeTab', 'history')
            ->set('activeTab', 'health')
            ->set('activeTab', 'maintenance')
            ->set('activeTab', 'storage')
            ->set('activeTab', 'integrity')
            ->assertSee('Backup #', false);

        $this->assertGreaterThan(0, ActivityLog::query()->count());
    }
}
