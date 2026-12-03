<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class ApplicationBackupCommandTest extends TestCase
{
    public function test_backup_command_fails_when_encryption_key_is_missing(): void
    {
        Config::set('backup.encryption_key', null);

        $this->artisan('app:create-application-backup')
            ->expectsOutputToContain('BACKUP_ENCRYPTION_KEY')
            ->assertExitCode(1);
    }
}
