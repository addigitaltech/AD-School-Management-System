<?php

namespace Tests\Feature;

use App\Domain\Backups\BackupArchiveService;
use App\Models\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class BackupEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_emailed_backup_archives_cannot_be_read_without_the_passphrase(): void
    {
        $password = 'correct-horse-battery-staple-42';
        $path = app(BackupArchiveService::class)->peopleZip(null, $password);

        try {
            $without = new ZipArchive();
            $this->assertTrue($without->open($path));
            $this->assertFalse($without->getFromName('users.csv'));
            $without->close();

            $with = new ZipArchive();
            $this->assertTrue($with->open($path));
            $with->setPassword($password);
            $this->assertIsString($with->getFromName('users.csv'));
            $with->close();
        } finally {
            @unlink($path);
        }
    }

    public function test_plain_archives_still_work_for_manual_downloads(): void
    {
        $path = app(BackupArchiveService::class)->resultsZip();

        try {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path));
            $this->assertIsString($zip->getFromName('results.csv'));
            $zip->close();
        } finally {
            @unlink($path);
        }
    }

    public function test_term_backup_is_not_emailed_without_a_passphrase(): void
    {
        SchoolSettings::current()->forceFill(['email' => 'school@example.test'])->save();
        config(['backup.email_passphrase' => null, 'backup.require_email_encryption' => true]);

        $this->artisan('school:send-term-backup')->assertExitCode(1);
    }
}
