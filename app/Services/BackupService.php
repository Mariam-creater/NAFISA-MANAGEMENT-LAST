<?php

namespace App\Services;

use App\Mail\DatabaseBackupMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class BackupService
{
    /**
     * Run full backup and dispatch to Gmail (Fatumaalibarakadobo@gmail.com)
     */
    public function createAndEmailBackup(?string $recipientEmail = null): array
    {
        // 1. Check Database Integrity
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            $integrityCheck = DB::select('PRAGMA integrity_check;');
            $integrityOk = !empty($integrityCheck) && ($integrityCheck[0]->integrity_check ?? '') === 'ok';

            if (!$integrityOk) {
                throw new \RuntimeException('SQLite database integrity check failed. Aborting backup.');
            }
        } else {
            DB::select('SELECT 1');
        }

        // 2. Prepare directories
        $backupDir = storage_path('app/backups');
        if (!File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $timestamp = date('Y-m-d_His');
        $zipFilename = "CyclematHostel_Backup_{$timestamp}.zip";
        $zipFilePath = "{$backupDir}/{$zipFilename}";

        // 3. Create ZIP Archive
        $zip = new ZipArchive();
        if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Unable to create zip file at {$zipFilePath}");
        }

        // Add database snapshot
        $sqlitePath = config('database.connections.sqlite.database', database_path('database.sqlite'));
        $dbSize = 0;

        if ($driver === 'sqlite' && File::exists($sqlitePath)) {
            $zip->addFile($sqlitePath, 'database/database.sqlite');
            $dbSize = File::size($sqlitePath);
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $dbName = DB::getDatabaseName();
            $priorityTables = ['users', 'blocks', 'rooms', 'tenants', 'payments', 'notification_logs'];
            $allTables = array_map(fn ($obj) => array_values((array) $obj)[0], DB::select('SHOW TABLES'));
            $orderedTables = array_values(array_unique(array_merge(
                array_intersect($priorityTables, $allTables),
                $allTables
            )));
            $dump = [];
            foreach ($orderedTables as $tableName) {
                $dump[$tableName] = DB::table($tableName)->get()->toArray();
            }
            $jsonDump = json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $zip->addFromString("database/{$dbName}.json", $jsonDump);
            $dbSize = strlen($jsonDump);
        }

        // Add uploaded media files from storage/app/public (avatars, id documents, receipts)
        $publicStorage = storage_path('app/public');
        if (File::isDirectory($publicStorage)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($publicStorage, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                if (!$file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = 'storage/' . substr($filePath, strlen($publicStorage) + 1);
                    $zip->addFile($filePath, $relativePath);
                }
            }
        }

        // Add system manifest
        $manifest = [
            'app' => 'Cyclemat Hostel Management System',
            'location' => config('hostel.location', 'Makerere Kikoni'),
            'version' => '2.0.0',
            'created_at' => date('Y-m-d H:i:s'),
            'db_driver' => $driver,
            'integrity_status' => 'OK',
            'sqlite_size' => $dbSize,
        ];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->close();

        $filesize = File::size($zipFilePath);

        // 4. Dispatch Email to Gmail (default: Fatumaalibarakadobo@gmail.com)
        $recipient = $recipientEmail
            ?: config('hostel.backup_email', env('BACKUP_MAIL_TO', 'Fatumaalibarakadobo@gmail.com'));
        $emailSent = false;

        if ($recipient) {
            try {
                Mail::to($recipient)->send(new DatabaseBackupMail(
                    $zipFilePath,
                    $zipFilename,
                    $filesize,
                    date('d M Y, H:i')
                ));
                $emailSent = true;
            } catch (\Throwable $e) {
                Log::error("Failed to email backup to {$recipient}: {$e->getMessage()}");
            }
        }

        // Keep up to 5 rolling verified backups locally so admin can also download/restore
        $this->pruneOldBackups($backupDir, 5);

        // 5. Update Cache for instantaneous UI reactivity across all sessions
        Cache::forever('last_backup_formatted', date('M d, Y H:i'));
        Cache::forever('last_backup_at', now()->toIso8601String());
        Cache::put('daily_backup_sent_' . date('Y-m-d'), true, now()->endOfDay());

        return [
            'success' => true,
            'filename' => $zipFilename,
            'path' => $zipFilePath,
            'size' => $filesize,
            'recipient' => $recipient,
            'email_sent' => $emailSent,
            'timestamp' => $timestamp,
        ];
    }

    /**
     * Run daily automated Gmail backup at most once per calendar day (prevents duplicate emails).
     */
    public function runDailyBackupIfDue(): array
    {
        $cacheKey = 'daily_backup_sent_' . date('Y-m-d');
        if (Cache::has($cacheKey)) {
            return [
                'skipped' => true,
                'reason' => 'Daily backup already sent today (' . date('Y-m-d') . ').',
            ];
        }

        // Claim the daily lock before sending to avoid concurrent duplicate emails
        if (!Cache::add($cacheKey . '_lock', true, now()->addMinutes(15))) {
            return [
                'skipped' => true,
                'reason' => 'Daily backup already in progress.',
            ];
        }

        try {
            return $this->createAndEmailBackup();
        } catch (\Throwable $e) {
            Log::error('Automated daily backup failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        } finally {
            Cache::forget($cacheKey . '_lock');
        }
    }

    /**
     * One-Click Database Restore from uploaded Gmail Backup ZIP or raw SQLite file
     */
    public function restoreFromUploadedFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['zip', 'json', 'sqlite', 'sqlite3', 'db'], true)) {
            throw new \InvalidArgumentException('Invalid file type. Please upload a .zip backup archive, .json snapshot, or .sqlite database file.');
        }

        $backupDir = storage_path('app/backups');
        if (!File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $tempDir = storage_path('app/restore_tmp_' . uniqid());
        File::makeDirectory($tempDir, 0755, true);

        $extractedSqlitePath = null;
        $extractedJsonPath = null;

        try {
            if ($extension === 'zip') {
                $zip = new ZipArchive();
                if ($zip->open($file->getRealPath()) !== true) {
                    throw new \RuntimeException('The uploaded file is not a valid ZIP archive.');
                }

                // Inspect entries for SQLite or JSON database dump
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);
                    if (str_contains($entryName, '..')) {
                        continue; // Guard against zip slip
                    }
                    $lower = strtolower($entryName);
                    if (str_ends_with($lower, '.sqlite') || str_ends_with($lower, '.sqlite3')) {
                        $content = $zip->getFromIndex($i);
                        $extractedSqlitePath = $tempDir . '/restored.sqlite';
                        File::put($extractedSqlitePath, $content);
                    } elseif (str_starts_with($lower, 'database/') && str_ends_with($lower, '.json')) {
                        $content = $zip->getFromIndex($i);
                        $extractedJsonPath = $tempDir . '/restored.json';
                        File::put($extractedJsonPath, $content);
                    } elseif (str_starts_with($entryName, 'storage/') && !str_ends_with($entryName, '/')) {
                        $rel = substr($entryName, strlen('storage/'));
                        $target = storage_path('app/public/' . $rel);
                        File::ensureDirectoryExists(dirname($target));
                        $content = $zip->getFromIndex($i);
                        if ($content !== false) {
                            File::put($target, $content);
                        }
                    }
                }
                $zip->close();

                if (!$extractedSqlitePath && !$extractedJsonPath) {
                    throw new \RuntimeException('The uploaded ZIP archive does not contain a valid SQLite database or database backup snapshot.');
                }
            } elseif ($extension === 'json') {
                $extractedJsonPath = $tempDir . '/restored.json';
                File::copy($file->getRealPath(), $extractedJsonPath);
            } else {
                $extractedSqlitePath = $tempDir . '/restored.sqlite';
                File::copy($file->getRealPath(), $extractedSqlitePath);
            }

            // Validate SQLite 3 magic header if we have an SQLite file
            if ($extractedSqlitePath) {
                $header = file_get_contents($extractedSqlitePath, false, null, 0, 16);
                if ($header !== "SQLite format 3\0") {
                    throw new \RuntimeException('The uploaded database file is not a valid SQLite 3 database.');
                }
            }

            $driver = DB::getDriverName();
            $timestamp = date('Y-m-d_His');

            // Step 2: Create automatic safety backup of the current database before overwriting
            $safetyBackupPath = $this->createPreRestoreSafetyBackup($driver, $backupDir, $timestamp);

            // Step 3: Perform restore according to active DB driver
            if ($driver === 'sqlite') {
                if (!$extractedSqlitePath) {
                    throw new \RuntimeException('Active connection is SQLite, but the backup ZIP does not contain an SQLite database file.');
                }
                $activeSqlitePath = config('database.connections.sqlite.database', database_path('database.sqlite'));
                File::ensureDirectoryExists(dirname($activeSqlitePath));

                DB::disconnect();
                File::copy($extractedSqlitePath, $activeSqlitePath);
                DB::purge();
                DB::reconnect();
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                if ($extractedJsonPath) {
                    $this->restoreJsonDumpIntoMysql($extractedJsonPath);
                } elseif ($extractedSqlitePath) {
                    $this->restoreSqliteIntoMysql($extractedSqlitePath);
                }
            } else {
                throw new \RuntimeException("Database restore is not supported for driver: {$driver}");
            }

            // Ensure schema compatibility with current migrations without losing restored data
            Artisan::call('migrate', ['--force' => true]);

            // Step 4: Clear Laravel caches
            Artisan::call('config:clear');
            Artisan::call('cache:clear');
            Artisan::call('view:clear');

            return [
                'success' => true,
                'safety_backup' => basename($safetyBackupPath),
                'tenants_count' => Schema::hasTable('tenants') ? DB::table('tenants')->whereNull('deleted_at')->count() : 0,
                'rooms_count' => Schema::hasTable('rooms') ? DB::table('rooms')->count() : 0,
                'payments_count' => Schema::hasTable('payments') ? DB::table('payments')->count() : 0,
            ];
        } finally {
            if (File::isDirectory($tempDir)) {
                File::deleteDirectory($tempDir);
            }
        }
    }

    /**
     * Create a safety backup copy of the active database before restore
     */
    protected function createPreRestoreSafetyBackup(string $driver, string $backupDir, string $timestamp): string
    {
        if ($driver === 'sqlite') {
            $activeSqlitePath = config('database.connections.sqlite.database', database_path('database.sqlite'));
            $safetyPath = "{$backupDir}/pre_restore_safety_{$timestamp}.sqlite";
            if (File::exists($activeSqlitePath)) {
                File::copy($activeSqlitePath, $safetyPath);
            }
            return $safetyPath;
        }

        $safetyPath = "{$backupDir}/pre_restore_safety_{$timestamp}.json";
        $tables = DB::select('SHOW TABLES');
        $dump = [];
        foreach ($tables as $tableObj) {
            $tableName = array_values((array) $tableObj)[0];
            $dump[$tableName] = DB::table($tableName)->get()->toArray();
        }
        File::put($safetyPath, json_encode($dump, JSON_PRETTY_PRINT));
        return $safetyPath;
    }

    /**
     * Restore a JSON snapshot into MySQL/MariaDB
     */
    protected function restoreJsonDumpIntoMysql(string $jsonPath): void
    {
        $data = json_decode(File::get($jsonPath), true);
        if (!is_array($data)) {
            throw new \RuntimeException('Invalid JSON database snapshot inside backup archive.');
        }

        $tablesToRestore = ['blocks', 'rooms', 'tenants', 'payments', 'notification_logs'];
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tablesToRestore as $table) {
                if (!array_key_exists($table, $data) || !Schema::hasTable($table)) {
                    continue;
                }
                DB::table($table)->delete();
                $rows = $data[$table];
                if (!empty($rows)) {
                    $validColumns = Schema::getColumnListing($table);
                    $filteredRows = array_map(function ($row) use ($validColumns) {
                        return array_intersect_key((array) $row, array_flip($validColumns));
                    }, $rows);
                    foreach (array_chunk($filteredRows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * Restore an SQLite 3 database file into MySQL/MariaDB
     */
    protected function restoreSqliteIntoMysql(string $sqlitePath): void
    {
        $pdo = new \PDO('sqlite:' . $sqlitePath);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $tablesToRestore = ['blocks', 'rooms', 'tenants', 'payments', 'notification_logs'];
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tablesToRestore as $table) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                $check = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name=" . $pdo->quote($table));
                if (!$check || !$check->fetchColumn()) {
                    continue;
                }
                $rows = $pdo->query("SELECT * FROM \"{$table}\"")->fetchAll(\PDO::FETCH_ASSOC);
                DB::table($table)->delete();
                if (!empty($rows)) {
                    $validColumns = Schema::getColumnListing($table);
                    $filteredRows = array_map(function ($row) use ($validColumns) {
                        return array_intersect_key($row, array_flip($validColumns));
                    }, $rows);
                    foreach (array_chunk($filteredRows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * Prune older backups keeping only the latest $keep
     */
    protected function pruneOldBackups(string $dir, int $keep = 5): void
    {
        $files = array_values(array_filter(
            File::files($dir),
            fn ($f) => $f->getExtension() === 'zip'
        ));
        if (count($files) > $keep) {
            usort($files, fn($a, $b) => $b->getMTime() - $a->getMTime());
            $toDelete = array_slice($files, $keep);
            foreach ($toDelete as $file) {
                File::delete($file->getRealPath());
            }
        }
    }
}
