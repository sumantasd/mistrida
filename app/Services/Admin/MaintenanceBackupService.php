<?php

namespace App\Services\Admin;

use App\Models\BackupRecord;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class MaintenanceBackupService
{
    public const BACKUP_DIR_DB = 'backups/db';

    public const BACKUP_DIR_FILES = 'backups/files';

    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateBackups(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return BackupRecord::query()
            ->with('creator:id,name')
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', (string) $filters['type']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', (string) $filters['status']))
            ->when(($s = trim((string) ($filters['search'] ?? ''))) !== '', fn ($q) => $q->where(function ($sub) use ($s): void {
                $sub->where('backup_number', 'like', "%{$s}%")
                    ->orWhere('file_name', 'like', "%{$s}%");
            }))
            ->latest('id')
            ->paginate($perPage);
    }

    public function createDatabaseBackup(User $actor, string $triggerSource = 'manual'): BackupRecord
    {
        $started = microtime(true);
        $number = $this->generateBackupNumber('DB');
        $fileName = 'mistri_da_db_'.now('Asia/Kolkata')->format('Ymd_His').'_'.strtolower(Str::random(4)).'.sql';
        $relativePath = self::BACKUP_DIR_DB.'/'.$fileName;

        $record = BackupRecord::query()->create([
            'backup_number' => $number,
            'type' => 'database',
            'trigger_source' => $triggerSource,
            'disk' => 'local',
            'file_name' => $fileName,
            'file_path' => $relativePath,
            'status' => 'pending',
            'created_by' => $actor->id,
        ]);

        try {
            Storage::disk('local')->makeDirectory(self::BACKUP_DIR_DB);
            $fullPath = Storage::disk('local')->path($relativePath);
            $connection = (string) config('database.default');

            if ($connection === 'sqlite') {
                $this->dumpSqliteSnapshot($fullPath);
            } else {
                $this->dumpMysqlDatabase($fullPath);
            }

            if (! is_file($fullPath) || filesize($fullPath) === 0) {
                throw new \RuntimeException('Database backup file was not generated or is empty.');
            }

            $checksum = hash_file('sha256', $fullPath) ?: null;
            $size = (int) filesize($fullPath);
            $duration = (int) round((microtime(true) - $started) * 1000);

            $record->update([
                'file_size' => $size,
                'checksum_sha256' => $checksum,
                'status' => 'successful',
                'is_verified' => true,
                'verified_at' => now(),
                'duration_ms' => $duration,
                'metadata' => ['connection' => $connection],
            ]);

            $this->activityLogger->log('backup.database_created', "Created database backup {$number}", $actor, $record);

            return $record->fresh();
        } catch (\Throwable $e) {
            $record->update([
                'status' => 'failed',
                'is_verified' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_message' => Str::limit($this->redactSecrets($e->getMessage()), 480),
            ]);

            $this->notifySuperAdminsOnFailure($record);

            return $record->fresh();
        }
    }

    public function createFileBackup(User $actor, string $triggerSource = 'manual'): BackupRecord
    {
        $started = microtime(true);
        $number = $this->generateBackupNumber('FILE');
        $fileName = 'mistri_da_files_'.now('Asia/Kolkata')->format('Ymd_His').'_'.strtolower(Str::random(4)).'.zip';
        $relativePath = self::BACKUP_DIR_FILES.'/'.$fileName;

        $record = BackupRecord::query()->create([
            'backup_number' => $number,
            'type' => 'files',
            'trigger_source' => $triggerSource,
            'disk' => 'local',
            'file_name' => $fileName,
            'file_path' => $relativePath,
            'status' => 'pending',
            'created_by' => $actor->id,
        ]);

        try {
            if (! class_exists(ZipArchive::class)) {
                throw new \RuntimeException('PHP ZipArchive extension is not available.');
            }

            Storage::disk('local')->makeDirectory(self::BACKUP_DIR_FILES);
            $fullPath = Storage::disk('local')->path($relativePath);

            $zip = new ZipArchive();
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to open archive for file backup.');
            }

            $publicRoot = Storage::disk('public')->path('');
            $normRoot = rtrim(str_replace('\\', '/', realpath($publicRoot) ?: $publicRoot), '/');
            $fileCount = 0;
            if (is_dir($publicRoot)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($publicRoot, RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if (! $file->isFile()) {
                        continue;
                    }
                    $real = $file->getRealPath();
                    if ($real === false) {
                        continue;
                    }
                    $normReal = str_replace('\\', '/', $real);
                    $rel = ltrim(str_replace($normRoot, '', $normReal), '/');
                    if (str_contains($rel, '.env') || str_starts_with($rel, '.')) {
                        continue;
                    }
                    $zip->addFile($real, 'public/'.$rel);
                    $fileCount++;
                }
            }

            if ($fileCount === 0) {
                $zip->addFromString('README.txt', 'Mistri Da public file backup snapshot (no public assets present at backup time).');
            }
            $zip->close();

            $checksum = hash_file('sha256', $fullPath) ?: null;
            $size = (int) filesize($fullPath);
            $duration = (int) round((microtime(true) - $started) * 1000);

            $record->update([
                'file_size' => $size,
                'checksum_sha256' => $checksum,
                'status' => 'successful',
                'is_verified' => true,
                'verified_at' => now(),
                'duration_ms' => $duration,
                'metadata' => ['included_files' => $fileCount, 'scope' => 'public_media_only'],
            ]);

            $this->activityLogger->log('backup.files_created', "Created public file backup {$number}", $actor, $record);

            return $record->fresh();
        } catch (\Throwable $e) {
            $record->update([
                'status' => 'failed',
                'is_verified' => false,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_message' => Str::limit($this->redactSecrets($e->getMessage()), 480),
            ]);

            $this->notifySuperAdminsOnFailure($record);

            return $record->fresh();
        }
    }

    public function verifyBackup(BackupRecord $record, User $actor): BackupRecord
    {
        $record->update(['is_locked' => true]);

        try {
            $disk = Storage::disk($record->disk);
            if (! $disk->exists($record->file_path)) {
                return $this->markVerificationFailed($record, 'Backup file does not exist on storage disk.', $actor);
            }

            $fullPath = $disk->path($record->file_path);
            if (! is_readable($fullPath)) {
                return $this->markVerificationFailed($record, 'Backup file is not readable.', $actor);
            }

            $actualSize = (int) filesize($fullPath);
            if ($actualSize <= 0 || $actualSize !== (int) $record->file_size) {
                return $this->markVerificationFailed($record, 'Backup file size mismatch.', $actor);
            }

            $actualHash = hash_file('sha256', $fullPath);
            if (! $actualHash || $actualHash !== $record->checksum_sha256) {
                return $this->markVerificationFailed($record, 'SHA-256 checksum verification failed.', $actor);
            }

            if ($record->type === 'database') {
                $head = (string) file_get_contents($fullPath, false, null, 0, 2048);
                if (! str_contains($head, 'Mistri Da') && ! str_contains($head, 'MySQL dump') && ! str_contains($head, 'CREATE TABLE')) {
                    return $this->markVerificationFailed($record, 'Database dump header signature could not be validated.', $actor);
                }
            } elseif ($record->type === 'files' && class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($fullPath, ZipArchive::CHECKCONS) !== true) {
                    return $this->markVerificationFailed($record, 'Zip archive consistency check failed.', $actor);
                }
                $zip->close();
            }

            $record->update([
                'status' => 'successful',
                'is_verified' => true,
                'verified_at' => now(),
                'error_message' => null,
            ]);

            $this->activityLogger->log('backup.verified', "Verified backup {$record->backup_number}", $actor, $record);

            return $record->fresh();
        } finally {
            $record->update(['is_locked' => false]);
        }
    }

    public function downloadBackup(BackupRecord $record, User $actor): StreamedResponse
    {
        if (! Storage::disk($record->disk)->exists($record->file_path)) {
            throw ValidationException::withMessages(['backup' => 'Backup file is no longer present on disk.']);
        }

        $this->activityLogger->log('backup.downloaded', "Downloaded backup {$record->backup_number}", $actor, $record);

        return Storage::disk($record->disk)->download($record->file_path, $record->file_name);
    }

    public function deleteBackup(BackupRecord $record, User $actor): void
    {
        if ($record->is_locked) {
            throw ValidationException::withMessages(['backup' => 'Cannot delete backup while verification or restoration is in progress.']);
        }

        $latestSuccessfulId = BackupRecord::query()
            ->where('type', $record->type)
            ->where('status', 'successful')
            ->latest('id')
            ->value('id');

        if ((int) $record->id === (int) $latestSuccessfulId) {
            throw ValidationException::withMessages(['backup' => 'The latest successful backup cannot be deleted for safety.']);
        }

        if (Storage::disk($record->disk)->exists($record->file_path)) {
            Storage::disk($record->disk)->delete($record->file_path);
        }

        $num = $record->backup_number;
        $record->delete();
        $this->activityLogger->log('backup.deleted', "Deleted backup {$num}", $actor);
    }

    /**
     * High-risk restore workflow with strict pre-restore checks and pre-restore backup.
     *
     * @return array{status: string, pre_restore_backup: BackupRecord, message: string}
     */
    public function initiateSafeRestore(BackupRecord $record, string $confirmationPhrase, User $actor): array
    {
        if ($record->type !== 'database') {
            throw ValidationException::withMessages(['backup' => 'Only database backups can be restored through this workflow.']);
        }

        $expectedPhrase = "RESTORE DATABASE {$record->backup_number}";
        if (trim($confirmationPhrase) !== $expectedPhrase) {
            throw ValidationException::withMessages(['confirmation' => "Typed confirmation phrase must match exactly: {$expectedPhrase}"]);
        }

        $verified = $this->verifyBackup($record, $actor);
        if (! $verified->is_verified) {
            throw ValidationException::withMessages(['backup' => 'Restore aborted: backup checksum/integrity verification failed.']);
        }

        $record->update(['is_locked' => true]);

        try {
            $preRestore = $this->createDatabaseBackup($actor, 'pre_restore');
            if ($preRestore->status !== 'successful') {
                throw ValidationException::withMessages(['backup' => 'Restore aborted: unable to create mandatory pre-restore recovery backup.']);
            }

            $this->activityLogger->log(
                'backup.restore_staged',
                "Staged safe restore for {$record->backup_number} with pre-restore point {$preRestore->backup_number}",
                $actor,
                $record
            );

            return [
                'status' => 'manual_confirmation_required',
                'pre_restore_backup' => $preRestore,
                'message' => "Pre-restore backup {$preRestore->backup_number} created and {$record->backup_number} verified. Apply restoration via controlled maintenance window CLI to avoid dropping active web/worker connections.",
            ];
        } finally {
            $record->update(['is_locked' => false]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getScheduleSettings(): array
    {
        $rows = SystemSetting::query()->where('group', 'backup_schedule')->pluck('value', 'key');

        return [
            'enabled' => filter_var($rows['backup.schedule_enabled'] ?? '0', FILTER_VALIDATE_BOOLEAN),
            'daily_db_time' => (string) ($rows['backup.daily_db_time'] ?? '02:00'),
            'weekly_files_day' => (int) ($rows['backup.weekly_files_day'] ?? 0),
            'retention_days' => max(1, (int) ($rows['backup.retention_days'] ?? 30)),
            'last_db_run_at' => $rows['backup.last_db_run_at'] ?? null,
            'last_files_run_at' => $rows['backup.last_files_run_at'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveScheduleSettings(array $data, User $actor): void
    {
        $pairs = [
            'backup.schedule_enabled' => ! empty($data['enabled']) ? '1' : '0',
            'backup.daily_db_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($data['daily_db_time'] ?? '02:00')) ? (string) $data['daily_db_time'] : '02:00',
            'backup.weekly_files_day' => (string) max(0, min(6, (int) ($data['weekly_files_day'] ?? 0))),
            'backup.retention_days' => (string) max(1, min(365, (int) ($data['retention_days'] ?? 30))),
        ];

        foreach ($pairs as $k => $v) {
            SystemSetting::query()->updateOrCreate(['group' => 'backup_schedule', 'key' => $k], ['value' => $v, 'is_public' => false]);
        }

        $this->activityLogger->log('backup_schedule.updated', 'Updated backup schedule settings', $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function getMaintenanceSettings(): array
    {
        $rows = SystemSetting::query()->where('group', 'website')->pluck('value', 'key');

        return [
            'maintenance_mode' => filter_var($rows['website.maintenance_mode'] ?? '0', FILTER_VALIDATE_BOOLEAN),
            'message' => (string) ($rows['website.maintenance_message'] ?? 'Mistri Da is undergoing scheduled maintenance. Please check back shortly.'),
            'expected_return_at' => (string) ($rows['website.maintenance_return_at'] ?? ''),
            'allow_admin_bypass' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveMaintenanceSettings(array $data, User $actor): void
    {
        $enabled = ! empty($data['maintenance_mode']);
        $pairs = [
            'website.maintenance_mode' => $enabled ? '1' : '0',
            'website.maintenance_message' => trim((string) ($data['message'] ?? 'Mistri Da is undergoing scheduled maintenance.')),
            'website.maintenance_return_at' => trim((string) ($data['expected_return_at'] ?? '')),
        ];

        foreach ($pairs as $k => $v) {
            SystemSetting::query()->updateOrCreate(['group' => 'website', 'key' => $k], ['value' => $v, 'is_public' => true]);
        }

        $this->activityLogger->log(
            $enabled ? 'maintenance.enabled' : 'maintenance.disabled',
            ($enabled ? 'Enabled' : 'Disabled').' public maintenance mode',
            $actor
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getSystemHealth(): array
    {
        $dbOk = false;
        try {
            DB::select('SELECT 1');
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $cacheOk = false;
        try {
            Cache::put('health:probe', 'ok', 10);
            $cacheOk = Cache::get('health:probe') === 'ok';
        } catch (\Throwable) {
            $cacheOk = false;
        }

        $latestBackup = BackupRecord::query()->where('status', 'successful')->latest('id')->first();
        $pendingJobs = DB::getSchemaBuilder()->hasTable('jobs') ? DB::table('jobs')->count() : null;
        $failedJobs = DB::getSchemaBuilder()->hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null;
        $freeBytes = @disk_free_space(storage_path());

        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_connected' => $dbOk,
            'cache_operational' => $cacheOk,
            'queue_driver' => (string) config('queue.default'),
            'pending_jobs' => $pendingJobs,
            'failed_jobs' => $failedJobs,
            'public_disk_writable' => is_writable(Storage::disk('public')->path('')),
            'local_disk_writable' => is_writable(Storage::disk('local')->path('')),
            'free_disk_bytes' => $freeBytes !== false ? (int) $freeBytes : null,
            'latest_backup' => $latestBackup ? [
                'backup_number' => $latestBackup->backup_number,
                'type' => $latestBackup->type,
                'is_verified' => $latestBackup->is_verified,
                'created_at' => $latestBackup->created_at?->timezone('Asia/Kolkata')->toDateTimeString(),
                'age_hours' => $latestBackup->created_at ? (int) $latestBackup->created_at->diffInHours(now()) : null,
            ] : null,
            'scheduler_note' => 'Laravel Scheduler requires an active OS cron/Task Scheduler invoking php artisan schedule:run every minute.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getStorageOverview(): array
    {
        return [
            'public_bytes' => $this->directorySize(Storage::disk('public')->path('')),
            'private_bytes' => $this->directorySize(Storage::disk('local')->path('')),
            'cms_media_bytes' => $this->directorySize(Storage::disk('public')->path('cms/media')),
            'backup_bytes' => $this->directorySize(Storage::disk('local')->path('backups')),
            'temp_bytes' => $this->directorySize(storage_path('app/private/tmp')),
        ];
    }

    public function cleanupTempFiles(User $actor): int
    {
        $tmpDir = storage_path('app/private/tmp');
        $deleted = 0;

        if (is_dir($tmpDir)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && @unlink($file->getPathname())) {
                    $deleted++;
                }
            }
        }

        $this->activityLogger->log('storage.temp_cleaned', "Cleaned {$deleted} temporary file(s) from storage/app/private/tmp", $actor);

        return $deleted;
    }

    /**
     * @return array{db_created: bool, files_created: bool, purged: int}
     */
    public function runScheduledTasks(): array
    {
        $settings = $this->getScheduleSettings();
        if (! $settings['enabled']) {
            return ['db_created' => false, 'files_created' => false, 'purged' => 0];
        }

        $systemActor = User::query()->role('super_admin')->first() ?? User::query()->first();
        if (! $systemActor) {
            return ['db_created' => false, 'files_created' => false, 'purged' => 0];
        }

        $dbCreated = false;
        $filesCreated = false;
        $nowIst = now('Asia/Kolkata');

        if (! $settings['last_db_run_at'] || \Carbon\CarbonImmutable::parse((string) $settings['last_db_run_at'])->lt($nowIst->subHours(23))) {
            $db = $this->createDatabaseBackup($systemActor, 'scheduled');
            $dbCreated = $db->status === 'successful';
            SystemSetting::query()->updateOrCreate(['group' => 'backup_schedule', 'key' => 'backup.last_db_run_at'], ['value' => now()->toIso8601String(), 'is_public' => false]);
        }

        if ((int) $nowIst->dayOfWeek === (int) $settings['weekly_files_day']) {
            if (! $settings['last_files_run_at'] || \Carbon\CarbonImmutable::parse((string) $settings['last_files_run_at'])->lt($nowIst->subDays(6))) {
                $fb = $this->createFileBackup($systemActor, 'scheduled');
                $filesCreated = $fb->status === 'successful';
                SystemSetting::query()->updateOrCreate(['group' => 'backup_schedule', 'key' => 'backup.last_files_run_at'], ['value' => now()->toIso8601String(), 'is_public' => false]);
            }
        }

        $purged = $this->enforceRetention($settings['retention_days'], $systemActor);

        return ['db_created' => $dbCreated, 'files_created' => $filesCreated, 'purged' => $purged];
    }

    public function enforceRetention(int $retentionDays, User $actor): int
    {
        $cutoff = now()->subDays(max(1, $retentionDays));
        $purged = 0;

        foreach (['database', 'files'] as $type) {
            $latestId = BackupRecord::query()->where('type', $type)->where('status', 'successful')->latest('id')->value('id');
            $expired = BackupRecord::query()
                ->where('type', $type)
                ->where('is_locked', false)
                ->where('created_at', '<', $cutoff)
                ->when($latestId !== null, fn ($q) => $q->whereKeyNot($latestId))
                ->get();

            foreach ($expired as $rec) {
                $this->deleteBackup($rec, $actor);
                $purged++;
            }
        }

        return $purged;
    }

    protected function dumpMysqlDatabase(string $fullPath): void
    {
        $mysqldump = $this->findMysqldumpBinary();
        if (! $mysqldump) {
            throw new \RuntimeException('mysqldump executable was not found on this host.');
        }

        $cfg = config('database.connections.'.config('database.default'));
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? '3306');
        $database = (string) ($cfg['database'] ?? '');
        $username = (string) ($cfg['username'] ?? '');
        $password = (string) ($cfg['password'] ?? '');

        $cmd = [
            $mysqldump,
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            '--single-transaction',
            '--routines',
            '--triggers',
            $database,
        ];

        $result = Process::env($password !== '' ? ['MYSQL_PWD' => $password] : [])
            ->timeout(120)
            ->run($cmd);

        if (! $result->successful()) {
            throw new \RuntimeException('mysqldump exited with status '.$result->exitCode().': '.$result->errorOutput());
        }

        file_put_contents($fullPath, "-- Mistri Da MySQL Backup\n".$result->output());
    }

    protected function dumpSqliteSnapshot(string $fullPath): void
    {
        $tables = DB::select("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
        $lines = [
            '-- Mistri Da SQLite Backup Snapshot',
            '-- Generated at: '.now('Asia/Kolkata')->toIso8601String(),
            '',
        ];
        foreach ($tables as $t) {
            if (! empty($t->sql)) {
                $lines[] = $t->sql.';';
            }
        }
        file_put_contents($fullPath, implode("\n", $lines)."\n");
    }

    protected function findMysqldumpBinary(): ?string
    {
        $candidates = ['mysqldump'];
        foreach (['C:\\laragon\\bin\\mysql', 'C:\\xampp\\mysql\\bin', 'C:\\Program Files\\MySQL'] as $dir) {
            if (is_dir($dir)) {
                $found = glob($dir.'\\*\\bin\\mysqldump.exe') ?: glob($dir.'\\mysqldump.exe') ?: [];
                foreach ($found as $p) {
                    $candidates[] = $p;
                }
            }
        }

        foreach ($candidates as $bin) {
            $probe = Process::run([$bin, '--version']);
            if ($probe->successful()) {
                return $bin;
            }
        }

        return null;
    }

    protected function markVerificationFailed(BackupRecord $record, string $reason, User $actor): BackupRecord
    {
        $record->update([
            'status' => 'verification_failed',
            'is_verified' => false,
            'error_message' => $reason,
        ]);
        $this->activityLogger->log('backup.verification_failed', "Backup {$record->backup_number} failed verification: {$reason}", $actor, $record);

        return $record->fresh();
    }

    protected function notifySuperAdminsOnFailure(BackupRecord $record): void
    {
        $admins = User::query()->role('super_admin')->pluck('id')->all();
        if ($admins === []) {
            return;
        }
        $now = now();
        $rows = array_map(fn (int $id): array => [
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\BackupFailedNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $id,
            'data' => json_encode([
                'title' => "Backup Failed ({$record->backup_number})",
                'message' => "A {$record->type} backup failed: ".($record->error_message ?? 'Unknown error'),
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ], $admins);

        DB::table('notifications')->insert($rows);
    }

    protected function directorySize(string $path): int
    {
        if (! is_dir($path)) {
            return 0;
        }
        $size = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += (int) $file->getSize();
            }
        }

        return $size;
    }

    protected function redactSecrets(string $text): string
    {
        return preg_replace('/(--password=|MYSQL_PWD=)[^\s]+/i', '$1[REDACTED]', $text) ?? $text;
    }

    protected function generateBackupNumber(string $prefix): string
    {
        do {
            $num = $prefix.'-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (BackupRecord::query()->where('backup_number', $num)->exists());

        return $num;
    }
}
