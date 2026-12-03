<?php

namespace Tests\Unit\Services;

use App\Services\BackupCipher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BackupCipherTest extends TestCase
{
    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = sys_get_temp_dir().DIRECTORY_SEPARATOR.'backup-cipher-'.bin2hex(random_bytes(12));
        mkdir($this->workspace, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (['source.bin', 'encrypted.bin', 'restored.bin', 'corrupted.bin', 'rejected.bin'] as $fileName) {
            $path = $this->workspace.DIRECTORY_SEPARATOR.$fileName;

            if (is_file($path)) {
                unlink($path);
            }
        }

        rmdir($this->workspace);

        parent::tearDown();
    }

    public function test_encrypted_backup_round_trips_payload_across_chunks(): void
    {
        $payload = str_repeat('private backup payload ', 50000);
        file_put_contents($this->workspace.DIRECTORY_SEPARATOR.'source.bin', $payload);
        $cipher = new BackupCipher;
        $key = random_bytes(32);

        $cipher->encrypt(
            $this->workspace.DIRECTORY_SEPARATOR.'source.bin',
            $this->workspace.DIRECTORY_SEPARATOR.'encrypted.bin',
            $key,
        );
        $encryptedPayload = file_get_contents($this->workspace.DIRECTORY_SEPARATOR.'encrypted.bin');
        $this->assertIsString($encryptedPayload);
        $this->assertFalse(str_contains($encryptedPayload, 'private backup payload'));

        $cipher->decrypt(
            $this->workspace.DIRECTORY_SEPARATOR.'encrypted.bin',
            $this->workspace.DIRECTORY_SEPARATOR.'restored.bin',
            $key,
        );

        $this->assertSame($payload, file_get_contents($this->workspace.DIRECTORY_SEPARATOR.'restored.bin'));
    }

    public function test_decryption_rejects_modified_ciphertext(): void
    {
        file_put_contents($this->workspace.DIRECTORY_SEPARATOR.'source.bin', 'private evidence');
        $cipher = new BackupCipher;
        $encryptedPath = $this->workspace.DIRECTORY_SEPARATOR.'encrypted.bin';
        $corruptedPath = $this->workspace.DIRECTORY_SEPARATOR.'corrupted.bin';
        $key = random_bytes(32);

        $cipher->encrypt($this->workspace.DIRECTORY_SEPARATOR.'source.bin', $encryptedPath, $key);
        $encryptedPayload = file_get_contents($encryptedPath);
        $this->assertIsString($encryptedPayload);
        $encryptedPayload[30] = chr(ord($encryptedPayload[30]) ^ 1);
        file_put_contents($corruptedPath, $encryptedPayload);

        try {
            $cipher->decrypt(
                $corruptedPath,
                $this->workspace.DIRECTORY_SEPARATOR.'rejected.bin',
                $key,
            );
            $this->fail('Corrupted backup data must not be decrypted.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Dekripsi gagal; kunci salah atau file backup rusak.', $exception->getMessage());
        }

        $this->assertFalse(file_exists($this->workspace.DIRECTORY_SEPARATOR.'rejected.bin'));
    }

    public function test_decryption_rejects_a_wrong_key(): void
    {
        file_put_contents($this->workspace.DIRECTORY_SEPARATOR.'source.bin', 'private evidence');
        $cipher = new BackupCipher;
        $encryptedPath = $this->workspace.DIRECTORY_SEPARATOR.'encrypted.bin';

        $cipher->encrypt(
            $this->workspace.DIRECTORY_SEPARATOR.'source.bin',
            $encryptedPath,
            random_bytes(32),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Dekripsi gagal; kunci salah atau file backup rusak.');

        $cipher->decrypt(
            $encryptedPath,
            $this->workspace.DIRECTORY_SEPARATOR.'rejected.bin',
            random_bytes(32),
        );
    }
}
