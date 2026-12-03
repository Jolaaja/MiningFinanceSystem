<?php

namespace App\Services;

use DateTimeImmutable;
use FilesystemIterator;
use Illuminate\Database\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class ApplicationBackupManager
{
    public function __construct(private BackupCipher $backupCipher) {}

    public function create(): string
    {
        $encryptionKey = $this->encryptionKey();
        $sftp = $this->validatedSftpConfiguration();
        $database = $this->databaseConfiguration();
        $this->retentionDays();
        $backupDirectory = config('backup.directory');

        if (! is_string($backupDirectory) || $backupDirectory === '') {
            throw new RuntimeException('Direktori backup belum dikonfigurasi.');
        }

        if (! is_dir($backupDirectory) && ! mkdir($backupDirectory, 0700, true)) {
            throw new RuntimeException('Direktori backup lokal tidak dapat dibuat.');
        }

        if (DIRECTORY_SEPARATOR === '/') {
            chmod($backupDirectory, 0700);
        }

        $workspace = $backupDirectory.DIRECTORY_SEPARATOR.'.work-'.Str::random(20);

        if (! mkdir($workspace, 0700, true)) {
            throw new RuntimeException('Direktori kerja sementara untuk backup tidak dapat dibuat.');
        }

        $credentialsFile = null;
        $encryptedPath = null;

        try {
            $sqlPath = $workspace.DIRECTORY_SEPARATOR.'database.sql';
            $zipPath = $workspace.DIRECTORY_SEPARATOR.'application-backup.zip';
            $fileName = 'application-backup-'.now()->format('Ymd-His').'.zip.enc';
            $encryptedWorkspacePath = $workspace.DIRECTORY_SEPARATOR.$fileName;
            $encryptedPath = $backupDirectory.DIRECTORY_SEPARATOR.$fileName;

            if (file_exists($encryptedPath)) {
                throw new RuntimeException('Backup dengan timestamp yang sama sudah ada; tunggu sebelum menjalankan ulang.');
            }

            $credentialsFile = $this->writeMysqlDefaultsFile($workspace, $database);

            $this->dumpDatabase($database, $credentialsFile, $sqlPath);
            $this->createArchive($sqlPath, $zipPath);
            $this->backupCipher->encrypt($zipPath, $encryptedWorkspacePath, $encryptionKey);

            if (! unlink($zipPath)) {
                throw new RuntimeException('Arsip sementara yang tidak terenkripsi tidak dapat dihapus.');
            }

            if (! rename($encryptedWorkspacePath, $encryptedPath)) {
                throw new RuntimeException('Backup terenkripsi tidak dapat dipindahkan ke penyimpanan lokal.');
            }

            if (DIRECTORY_SEPARATOR === '/') {
                chmod($encryptedPath, 0600);
            }

            try {
                $this->uploadSftpBackup($sftp, $encryptedPath, $fileName);
                $this->pruneSftpBackups($sftp);
                $this->pruneLocalBackups($backupDirectory);
            } catch (RuntimeException $exception) {
                throw new RuntimeException(
                    'Backup terenkripsi tersimpan lokal di '.$encryptedPath.', tetapi pengiriman atau retensi off-site gagal. '.$exception->getMessage(),
                    previous: $exception,
                );
            }

            return $encryptedPath;
        } finally {
            if (is_string($credentialsFile) && is_file($credentialsFile) && ! unlink($credentialsFile)) {
                report(new RuntimeException('File kredensial MySQL sementara tidak berhasil dihapus.'));
            }

            if (! File::deleteDirectory($workspace)) {
                report(new RuntimeException('Direktori kerja sementara backup tidak berhasil dibersihkan.'));
            }
        }
    }

    public function restore(string $encryptedBackupPath, string $targetDatabase, string $targetFilesPath): void
    {
        $encryptionKey = $this->encryptionKey();
        $database = $this->databaseConfiguration();
        $this->validateRestoreTargets($database, $targetDatabase, $targetFilesPath);
        $backupPath = realpath($encryptedBackupPath);

        if (! is_string($backupPath) || ! is_file($backupPath)) {
            throw new RuntimeException('File backup terenkripsi tidak ditemukan pada server aplikasi.');
        }

        $backupDirectory = config('backup.directory');
        $workspace = $backupDirectory.DIRECTORY_SEPARATOR.'.restore-'.Str::random(20);

        if (! mkdir($workspace, 0700, true)) {
            throw new RuntimeException('Direktori kerja untuk pemulihan backup tidak dapat dibuat.');
        }

        $createdFilesPath = false;

        try {
            $zipPath = $workspace.DIRECTORY_SEPARATOR.'application-backup.zip';
            $sqlPath = $workspace.DIRECTORY_SEPARATOR.'database.sql';
            $this->backupCipher->decrypt($backupPath, $zipPath, $encryptionKey);
            $this->validateArchiveAndExtract($zipPath, $sqlPath, $workspace.DIRECTORY_SEPARATOR.'evidence');

            if (! mkdir($targetFilesPath, 0700, true)) {
                throw new RuntimeException('Direktori pemulihan bukti tidak dapat dibuat.');
            }
            $createdFilesPath = true;

            $credentialsFile = $this->writeMysqlDefaultsFile($workspace, [
                ...$database,
                'database' => $targetDatabase,
            ]);

            try {
                $this->importDatabase($credentialsFile, $targetDatabase, $sqlPath);
            } finally {
                if (is_file($credentialsFile)) {
                    unlink($credentialsFile);
                }
            }

            $this->copyEvidenceToTarget($workspace.DIRECTORY_SEPARATOR.'evidence', $targetFilesPath);
        } catch (\Throwable $exception) {
            if ($createdFilesPath && ! File::deleteDirectory($targetFilesPath)) {
                report(new RuntimeException('Direktori bukti hasil pemulihan yang gagal tidak berhasil dibersihkan.'));
            }

            throw $exception;
        } finally {
            if (! File::deleteDirectory($workspace)) {
                report(new RuntimeException('Direktori staging pemulihan backup tidak berhasil dibersihkan.'));
            }
        }
    }

    private function encryptionKey(): string
    {
        $key = config('backup.encryption_key');

        if (! is_string($key) || preg_match('/\A[a-f0-9]{64}\z/i', $key) !== 1) {
            throw new RuntimeException(
                'BACKUP_ENCRYPTION_KEY harus diisi dengan 64 karakter heksadesimal acak (32 byte).',
            );
        }

        $decodedKey = hex2bin($key);

        if (! is_string($decodedKey)) {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY tidak dapat dibaca sebagai kunci heksadesimal.');
        }

        return $decodedKey;
    }

    /**
     * @return array{host: string, port: int, database: string, username: string, password: string, binary: string}
     */
    private function databaseConfiguration(): array
    {
        $connectionName = config('database.default');
        $connection = config('database.connections.'.$connectionName);

        if (is_array($connection)) {
            $connection = (new ConfigurationUrlParser)->parseConfiguration($connection);
        }

        if (! is_array($connection) || ! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup aplikasi saat ini hanya mendukung koneksi MySQL atau MariaDB.');
        }

        foreach (['host', 'database', 'username'] as $requiredField) {
            if (! is_string($connection[$requiredField] ?? null) || $connection[$requiredField] === '') {
                throw new RuntimeException(
                    'Konfigurasi DB_HOST, DB_DATABASE, dan DB_USERNAME harus tersedia untuk backup MySQL.',
                );
            }
        }

        $binary = config('backup.mysqldump_binary');

        if (! is_string($binary) || $binary === '') {
            throw new RuntimeException('BACKUP_MYSQLDUMP_BINARY belum dikonfigurasi.');
        }

        return [
            'host' => $connection['host'],
            'port' => (int) ($connection['port'] ?? 3306),
            'database' => $connection['database'],
            'username' => $connection['username'],
            'password' => (string) ($connection['password'] ?? ''),
            'binary' => $binary,
        ];
    }

    /**
     * @return array{host: string, port: int, username: string, identity_file: string, known_hosts_file: string, remote_path: string, binary: string}
     */
    private function validatedSftpConfiguration(): array
    {
        $settings = config('backup.sftp');
        $binary = config('backup.sftp_binary');

        if (! is_array($settings) || ! is_string($binary) || $binary === '') {
            throw new RuntimeException('Konfigurasi SFTP backup belum lengkap.');
        }

        foreach (['host', 'username', 'identity_file', 'known_hosts_file', 'remote_path'] as $requiredField) {
            if (! is_string($settings[$requiredField] ?? null) || $settings[$requiredField] === '') {
                throw new RuntimeException(
                    'Backup off-site belum dapat dijalankan: lengkapi BACKUP_SFTP_HOST, USERNAME, IDENTITY_FILE, KNOWN_HOSTS_FILE, dan REMOTE_PATH.',
                );
            }
        }

        if (preg_match('/\A(?:[a-zA-Z0-9]|[a-zA-Z0-9][a-zA-Z0-9.-]*[a-zA-Z0-9])\z/', $settings['host']) !== 1
            || preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/', $settings['username']) !== 1
            || preg_match('/\A\/?[a-zA-Z0-9._\/-]+\z/', $settings['remote_path']) !== 1
            || str_contains($settings['remote_path'], '..')
            || rtrim($settings['remote_path'], '/') === '') {
            throw new RuntimeException('Konfigurasi host, username, atau direktori SFTP memiliki format yang tidak aman.');
        }

        foreach (['identity_file', 'known_hosts_file'] as $fileField) {
            if (! is_file($settings[$fileField])) {
                throw new RuntimeException("File SFTP {$fileField} tidak ditemukan pada server.");
            }
        }

        $port = (int) ($settings['port'] ?? 22);

        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('BACKUP_SFTP_PORT harus berada pada rentang 1 sampai 65535.');
        }

        return [
            'host' => $settings['host'],
            'port' => $port,
            'username' => $settings['username'],
            'identity_file' => $settings['identity_file'],
            'known_hosts_file' => $settings['known_hosts_file'],
            'remote_path' => rtrim($settings['remote_path'], '/'),
            'binary' => $binary,
        ];
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string, binary: string}  $database
     */
    private function writeMysqlDefaultsFile(string $workspace, array $database): string
    {
        $path = $workspace.DIRECTORY_SEPARATOR.'mysql-client.cnf';
        $contents = implode("\n", [
            '[client]',
            'host="'.$this->escapeMysqlOption($database['host']).'"',
            'port='.$database['port'],
            'user="'.$this->escapeMysqlOption($database['username']).'"',
            'password="'.$this->escapeMysqlOption($database['password']).'"',
            'default-character-set=utf8mb4',
            '',
        ]);

        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new RuntimeException('File konfigurasi sementara klien MySQL tidak dapat dibuat.');
        }

        if (DIRECTORY_SEPARATOR === '/') {
            chmod($path, 0600);
        }

        return $path;
    }

    private function escapeMysqlOption(string $value): string
    {
        return str_replace(
            ['\\', '"', "\n", "\r"],
            ['\\\\', '\\"', '\\n', '\\r'],
            $value,
        );
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string, binary: string}  $database
     */
    private function dumpDatabase(array $database, string $credentialsFile, string $sqlPath): void
    {
        $output = fopen($sqlPath, 'wb');

        if ($output === false) {
            throw new RuntimeException('File SQL sementara tidak dapat dibuat.');
        }

        $errorOutput = '';
        $process = new Process([
            $database['binary'],
            '--defaults-extra-file='.$credentialsFile,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            $database['database'],
        ]);
        $process->setTimeout(1800);
        $process->disableOutput();

        try {
            $exitCode = $process->run(function (string $type, string $buffer) use ($output, &$errorOutput): void {
                if ($type === Process::OUT) {
                    if (fwrite($output, $buffer) === false) {
                        throw new RuntimeException('Hasil mysqldump tidak dapat ditulis ke file sementara.');
                    }

                    return;
                }

                $errorOutput = substr($errorOutput.$buffer, -8192);
            });
        } finally {
            fclose($output);
        }

        if ($exitCode !== 0) {
            throw new RuntimeException('mysqldump gagal: '.trim($errorOutput));
        }
    }

    private function createArchive(string $sqlPath, string $zipPath): void
    {
        $archive = new ZipArchive;

        if ($archive->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Arsip backup tidak dapat dibuat.');
        }

        if (! $archive->addFile($sqlPath, 'database.sql')) {
            $archive->close();
            throw new RuntimeException('Database SQL tidak dapat dimasukkan ke arsip.');
        }

        $privateStoragePath = storage_path('app/private');

        if (is_dir($privateStoragePath)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($privateStoragePath, FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->isLink()) {
                    continue;
                }

                $relativePath = substr($file->getPathname(), strlen($privateStoragePath) + 1);
                $archivePath = 'evidence/'.str_replace('\\', '/', $relativePath);

                if (! $archive->addFile($file->getPathname(), $archivePath)) {
                    $archive->close();
                    throw new RuntimeException('Bukti privat tidak dapat dimasukkan ke arsip backup.');
                }
            }

        }

        if (! $archive->close()) {
            throw new RuntimeException('Arsip backup tidak berhasil diselesaikan.');
        }
    }

    /**
     * @param  array{host: string, port: int, username: string, identity_file: string, known_hosts_file: string, remote_path: string, binary: string}  $sftp
     */
    private function uploadSftpBackup(array $sftp, string $localPath, string $fileName): void
    {
        $remoteTemporaryPath = $sftp['remote_path'].'/.'.$fileName.'.partial';
        $remoteFinalPath = $sftp['remote_path'].'/'.$fileName;
        $commands = [
            'put "'.$this->escapeSftpPath($localPath).'" '.$remoteTemporaryPath,
            'rename '.$remoteTemporaryPath.' '.$remoteFinalPath,
        ];

        $this->runSftp($sftp, $commands, 'Upload backup terenkripsi ke lokasi off-site gagal.');
    }

    /**
     * @param  array{host: string, port: int, username: string, identity_file: string, known_hosts_file: string, remote_path: string, binary: string}  $sftp
     */
    private function pruneSftpBackups(array $sftp): void
    {
        $listing = $this->runSftp($sftp, ['ls -1 '.$sftp['remote_path']], 'Daftar backup off-site tidak dapat dibaca.');
        $expiredPaths = [];
        $cutoff = now()->subDays($this->retentionDays());

        foreach (preg_split('/\R/', $listing) ?: [] as $line) {
            $candidate = basename(trim($line));

            if (preg_match('/\Aapplication-backup-(\d{8}-\d{6})\.zip\.enc\z/', $candidate, $matches) !== 1) {
                continue;
            }

            $createdAt = DateTimeImmutable::createFromFormat('!Ymd-His', $matches[1], now()->getTimezone());

            if ($createdAt !== false && $createdAt < $cutoff) {
                $expiredPaths[] = $sftp['remote_path'].'/'.$candidate;
            }
        }

        if ($expiredPaths !== []) {
            $this->runSftp(
                $sftp,
                array_map(fn (string $path): string => 'rm '.$path, $expiredPaths),
                'Backup off-site yang melewati masa retensi tidak dapat dihapus.',
            );
        }
    }

    private function escapeSftpPath(string $path): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $path);
    }

    /**
     * @param  array{host: string, port: int, username: string, identity_file: string, known_hosts_file: string, remote_path: string, binary: string}  $sftp
     * @param  list<string>  $commands
     */
    private function runSftp(array $sftp, array $commands, string $failureMessage): string
    {
        $process = new Process([
            $sftp['binary'],
            '-q',
            '-P',
            (string) $sftp['port'],
            '-oBatchMode=yes',
            '-oStrictHostKeyChecking=yes',
            '-oIdentitiesOnly=yes',
            '-oConnectTimeout=15',
            '-oUserKnownHostsFile='.$sftp['known_hosts_file'],
            '-i',
            $sftp['identity_file'],
            '-b',
            '-',
            $sftp['username'].'@'.$sftp['host'],
        ]);
        $process->setTimeout(600);
        $process->setInput(implode("\n", $commands)."\n");
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException($failureMessage.' '.$process->getErrorOutput());
        }

        return $process->getOutput();
    }

    private function pruneLocalBackups(string $backupDirectory): void
    {
        $cutoff = now()->subDays($this->retentionDays());

        foreach (glob($backupDirectory.DIRECTORY_SEPARATOR.'application-backup-*.zip.enc') ?: [] as $path) {
            $fileName = basename($path);

            if (preg_match('/\Aapplication-backup-(\d{8}-\d{6})\.zip\.enc\z/', $fileName, $matches) !== 1) {
                continue;
            }

            $createdAt = DateTimeImmutable::createFromFormat('!Ymd-His', $matches[1], now()->getTimezone());

            if ($createdAt !== false && $createdAt < $cutoff && ! unlink($path)) {
                throw new RuntimeException('Backup lokal lama tidak dapat dihapus sesuai retensi.');
            }
        }
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string, binary: string}  $database
     */
    private function validateRestoreTargets(array $database, string $targetDatabase, string $targetFilesPath): void
    {
        if (preg_match('/\A[a-zA-Z0-9_]+\z/', $targetDatabase) !== 1
            || strcasecmp($targetDatabase, $database['database']) === 0) {
            throw new RuntimeException('Database pemulihan harus bernama valid dan berbeda dari database aplikasi aktif.');
        }

        $targetSchema = DB::selectOne(
            'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$targetDatabase],
        );

        if ($targetSchema === null) {
            throw new RuntimeException('Database uji harus dibuat terlebih dahulu dan dapat diakses akun database aplikasi.');
        }

        $tableCount = DB::selectOne(
            'SELECT COUNT(*) AS aggregate FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ?',
            [$targetDatabase],
        );

        if ((int) ($tableCount->aggregate ?? 0) !== 0) {
            throw new RuntimeException('Database uji harus kosong. Pemulihan tidak akan menimpa tabel yang sudah ada.');
        }

        if (file_exists($targetFilesPath) || is_link($targetFilesPath)) {
            throw new RuntimeException('Direktori tujuan pemulihan harus belum ada agar data lain tidak tertimpa.');
        }

        $parentDirectory = realpath(dirname($targetFilesPath));
        $privateDirectory = realpath(storage_path('app/private'));
        $publicDirectory = realpath(public_path());

        if (! is_string($parentDirectory)
            || $this->isWithinDirectory($parentDirectory, $privateDirectory)
            || $this->isWithinDirectory($parentDirectory, $publicDirectory)) {
            throw new RuntimeException('Direktori pemulihan harus berada di lokasi terpisah dari storage privat dan folder public.');
        }
    }

    private function isWithinDirectory(string $path, string|false $directory): bool
    {
        return $directory !== false
            && str_starts_with(
                strtolower($path.DIRECTORY_SEPARATOR),
                strtolower(rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR),
            );
    }

    private function validateArchiveAndExtract(string $zipPath, string $sqlPath, string $evidencePath): void
    {
        $archive = new ZipArchive;

        if ($archive->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Arsip backup tidak valid atau rusak.');
        }

        $databaseStream = null;
        $evidenceRoot = realpath($evidencePath);

        if (! is_string($evidenceRoot)) {
            if (! mkdir($evidencePath, 0700, true)) {
                $archive->close();
                throw new RuntimeException('Direktori staging bukti tidak dapat dibuat.');
            }

            $evidenceRoot = realpath($evidencePath);
        }

        try {
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entryName = $archive->getNameIndex($index);

                if (! is_string($entryName)
                    || str_contains($entryName, "\0")
                    || str_starts_with($entryName, '/')
                    || str_contains($entryName, '\\')
                    || preg_match('/[:<>|?*"]/', $entryName) === 1
                    || in_array('..', explode('/', $entryName), true)) {
                    throw new RuntimeException('Arsip backup berisi jalur file yang tidak aman.');
                }

                if ($entryName === 'database.sql') {
                    if ($databaseStream !== null) {
                        throw new RuntimeException('Arsip backup memiliki lebih dari satu dump database.');
                    }

                    $databaseStream = $archive->getStream($entryName);
                    $sqlOutput = fopen($sqlPath, 'wb');

                    if ($databaseStream === false || $sqlOutput === false) {
                        throw new RuntimeException('Dump database di dalam arsip tidak dapat diekstrak.');
                    }

                    $copiedBytes = stream_copy_to_stream($databaseStream, $sqlOutput);
                    fclose($databaseStream);
                    fclose($sqlOutput);

                    if ($copiedBytes === false) {
                        throw new RuntimeException('Dump database di dalam arsip tidak dapat disalin sepenuhnya.');
                    }

                    continue;
                }

                if (! str_starts_with($entryName, 'evidence/') || str_ends_with($entryName, '/')) {
                    continue;
                }

                $relativePath = substr($entryName, strlen('evidence/'));
                $pathSegments = explode('/', $relativePath);

                if ($relativePath === ''
                    || array_filter(
                        $pathSegments,
                        fn (string $segment): bool => $segment === ''
                            || $segment === '.'
                            || preg_match('/\A[A-Za-z0-9._-]+\z/', $segment) !== 1,
                    ) !== []) {
                    throw new RuntimeException('Arsip backup berisi nama file bukti yang tidak aman.');
                }

                $destinationPath = $evidenceRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                $destinationDirectory = dirname($destinationPath);

                if (! is_dir($destinationDirectory) && ! mkdir($destinationDirectory, 0700, true) && ! is_dir($destinationDirectory)) {
                    throw new RuntimeException('Direktori bukti pada arsip tidak dapat dibuat.');
                }

                $sourceStream = $archive->getStream($entryName);
                $destinationStream = fopen($destinationPath, 'wb');

                if ($sourceStream === false || $destinationStream === false) {
                    throw new RuntimeException('Bukti pada arsip tidak dapat diekstrak.');
                }

                $copiedBytes = stream_copy_to_stream($sourceStream, $destinationStream);
                fclose($sourceStream);
                fclose($destinationStream);

                if ($copiedBytes === false) {
                    throw new RuntimeException('Salah satu bukti pada arsip tidak dapat disalin sepenuhnya.');
                }
            }
        } finally {
            $archive->close();
        }

        if (! is_file($sqlPath)) {
            throw new RuntimeException('Arsip backup tidak berisi database.sql.');
        }
    }

    private function importDatabase(string $credentialsFile, string $targetDatabase, string $sqlPath): void
    {
        $binary = config('backup.mysql_binary');

        if (! is_string($binary) || $binary === '') {
            throw new RuntimeException('BACKUP_MYSQL_BINARY belum dikonfigurasi.');
        }

        $input = fopen($sqlPath, 'rb');

        if ($input === false) {
            throw new RuntimeException('Dump database staging tidak dapat dibuka.');
        }

        $process = new Process([
            $binary,
            '--defaults-extra-file='.$credentialsFile,
            '--default-character-set=utf8mb4',
            $targetDatabase,
        ]);
        $process->setTimeout(1800);
        $process->setInput($input);

        try {
            $process->run();
        } finally {
            fclose($input);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Pemulihan MySQL gagal: '.$process->getErrorOutput());
        }
    }

    private function copyEvidenceToTarget(string $sourcePath, string $targetPath): void
    {
        if (! is_dir($sourcePath)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourcePath, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->isLink()) {
                continue;
            }

            $relativePath = substr($file->getPathname(), strlen($sourcePath) + 1);
            $destinationPath = $targetPath.DIRECTORY_SEPARATOR.$relativePath;
            $destinationDirectory = dirname($destinationPath);

            if (! is_dir($destinationDirectory) && ! mkdir($destinationDirectory, 0700, true) && ! is_dir($destinationDirectory)) {
                throw new RuntimeException('Direktori tujuan untuk bukti hasil pemulihan tidak dapat dibuat.');
            }

            if (! copy($file->getPathname(), $destinationPath)) {
                throw new RuntimeException('Salah satu bukti hasil pemulihan tidak dapat disalin.');
            }
        }
    }

    private function retentionDays(): int
    {
        $days = (int) config('backup.retention_days', 30);

        if ($days < 1) {
            throw new RuntimeException('BACKUP_RETENTION_DAYS harus bernilai minimal 1 hari.');
        }

        return $days;
    }
}
