<?php

return [
    // Passphrase used to AES-256 encrypt the backup ZIPs that are EMAILED. Use 16+ random characters and keep a copy
    // somewhere safe: without it an emailed backup cannot be opened.
    'email_passphrase' => env('BACKUP_ARCHIVE_PASSPHRASE'),

    // Keep true. Backups hold student records, so they are not emailed unless a passphrase is configured.
    'require_email_encryption' => filter_var(env('BACKUP_REQUIRE_ENCRYPTION', true), FILTER_VALIDATE_BOOLEAN),
];
