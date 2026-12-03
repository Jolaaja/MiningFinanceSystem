<?php

namespace App\Console\Commands;

use App\Services\ApplicationBackupManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('app:create-application-backup')]
#[Description('Create an encrypted off-site backup of the MySQL database and private evidence')]
class CreateApplicationBackup extends Command
{
    public function handle(ApplicationBackupManager $backupManager): int
    {
        try {
            $backupPath = $backupManager->create();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Backup terenkripsi berhasil dibuat dan dikirim ke tujuan SFTP off-site.');
        $this->line('Salinan lokal: '.$backupPath);

        return self::SUCCESS;
    }
}
