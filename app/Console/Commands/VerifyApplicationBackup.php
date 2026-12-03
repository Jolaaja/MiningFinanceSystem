<?php

namespace App\Console\Commands;

use App\Services\ApplicationBackupManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('app:verify-application-backup {backup} {--database=} {--files=}')]
#[Description('Restore an encrypted backup into isolated database and private-file targets')]
class VerifyApplicationBackup extends Command
{
    public function handle(ApplicationBackupManager $backupManager): int
    {
        $targetDatabase = $this->option('database');
        $targetFilesPath = $this->option('files');

        if (! is_string($targetDatabase) || $targetDatabase === ''
            || ! is_string($targetFilesPath) || $targetFilesPath === '') {
            $this->error('Isi --database dengan database uji yang sudah dibuat dan --files dengan direktori baru di luar storage/app/private.');

            return self::FAILURE;
        }

        try {
            $backupManager->restore($this->argument('backup'), $targetDatabase, $targetFilesPath);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Pemulihan uji berhasil: database dan bukti dipulihkan ke target terisolasi.');
        $this->line('Database target: '.$targetDatabase);
        $this->line('Direktori bukti target: '.$targetFilesPath);
        $this->warn('Periksa data hasil pemulihan, lalu hapus database uji melalui prosedur operator database Anda.');

        return self::SUCCESS;
    }
}
