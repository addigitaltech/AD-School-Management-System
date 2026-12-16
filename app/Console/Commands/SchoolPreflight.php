<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SchoolPreflight extends Command
{
    protected $signature = 'school:preflight';
    protected $description = 'Check production safety settings before the app starts. Fails on critical problems and warns about the rest.';

    public function handle(): int
    {
        $production = config('app.env') === 'production';
        $strict = $production && filter_var(env('PREFLIGHT_STRICT', true), FILTER_VALIDATE_BOOLEAN);
        $critical = [];
        $warnings = [];

        if ($production && config('app.debug')) {
            $critical[] = 'APP_DEBUG is true in production, which exposes secrets on error pages. Set APP_DEBUG=false.';
        }
        if (blank(config('app.key'))) {
            $critical[] = 'APP_KEY is not set.';
        }

        if ($production) {
            if (! str_starts_with((string) config('app.url'), 'https://')) {
                $warnings[] = 'APP_URL does not start with https://.';
            }
            if (! config('session.secure')) {
                $warnings[] = 'SESSION_SECURE_COOKIE is not enabled; session cookies could travel over plain HTTP.';
            }
            if (config('database.default') === 'pgsql') {
                $connection = (array) config('database.connections.pgsql');
                $host = (string) ($connection['host'] ?? '');
                $sslMode = (string) ($connection['sslmode'] ?? 'prefer');
                if (! in_array($host, ['', '127.0.0.1', 'localhost'], true) && ! in_array($sslMode, ['require', 'verify-ca', 'verify-full'], true)) {
                    $warnings[] = 'The database is remote but sslmode is "'.$sslMode.'". Use DB_SSLMODE=require.';
                }
            }
            if (filled(env('RENDER')) && (env('PUBLIC_FILESYSTEM_DRIVER', 'local') === 'local' || env('STUDENT_PHOTOS_DRIVER', 'local') === 'local')) {
                $warnings[] = 'Files are stored on the local disk, which Render erases on every deploy. Set PUBLIC_FILESYSTEM_DRIVER=s3 and STUDENT_PHOTOS_DRIVER=s3 and configure R2.';
            }
            if (strlen((string) config('backup.email_passphrase')) < 16) {
                $warnings[] = 'BACKUP_ARCHIVE_PASSPHRASE is missing or shorter than 16 characters; emailed backups will not be sent.';
            }
            if (blank(env('TURNSTILE_SECRET_KEY'))) {
                $warnings[] = 'Cloudflare Turnstile is not configured, so sign-in forms have no bot protection.';
            }
            if (in_array((string) config('mail.default'), ['log', 'array'], true)) {
                $warnings[] = 'Mail is set to "'.config('mail.default').'", so no email (password resets, notices) will actually be sent.';
            }
            if (filled(env('SCHOOL_ADMIN_PASSWORD'))) {
                $warnings[] = 'SCHOOL_ADMIN_PASSWORD is still set. Delete the SCHOOL_ADMIN_* variables once the first admin exists.';
            }
        }

        foreach ($critical as $message) {
            $this->error('CRITICAL: '.$message);
        }
        foreach ($warnings as $message) {
            $this->warn('Warning: '.$message);
        }
        if ($critical === [] && $warnings === []) {
            $this->info('Preflight checks passed.');
        }

        if ($critical !== [] && $strict) {
            $this->error('Refusing to start. Fix the critical problems above (or set PREFLIGHT_STRICT=false to continue at your own risk).');
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
