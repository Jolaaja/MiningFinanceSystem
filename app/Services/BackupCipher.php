<?php

namespace App\Services;

use RuntimeException;

class BackupCipher
{
    private const FILE_HEADER = "NKM-BACKUP-1\n";

    private const CHUNK_BYTES = 1048576;

    public function encrypt(string $sourcePath, string $targetPath, string $key): void
    {
        $this->ensureKeyIsValid($key);
        $input = fopen($sourcePath, 'rb');

        if ($input === false) {
            throw new RuntimeException('Arsip sementara gagal dibuka untuk enkripsi.');
        }

        $output = fopen($targetPath, 'xb');

        if ($output === false) {
            fclose($input);
            throw new RuntimeException('File tujuan backup terenkripsi tidak dapat dibuat.');
        }

        $completed = false;

        try {
            $this->writeAll($output, self::FILE_HEADER);
            $chunkIndex = 0;

            while (! feof($input)) {
                $plainText = fread($input, self::CHUNK_BYTES);

                if ($plainText === false) {
                    throw new RuntimeException('Arsip sementara gagal dibaca saat dienkripsi.');
                }

                if ($plainText === '') {
                    break;
                }

                $nonce = random_bytes(12);
                $tag = '';
                $cipherText = openssl_encrypt(
                    $plainText,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    pack('N', $chunkIndex),
                );

                if (! is_string($cipherText) || strlen($tag) !== 16) {
                    throw new RuntimeException('Arsip backup gagal dienkripsi dengan AES-256-GCM.');
                }

                $this->writeAll($output, pack('N', strlen($cipherText)).$nonce.$tag.$cipherText);
                $chunkIndex++;
            }

            $this->writeAll($output, pack('N', 0));
            $completed = true;
        } finally {
            fclose($input);
            fclose($output);

            if (! $completed && is_file($targetPath) && ! unlink($targetPath)) {
                report(new RuntimeException('File backup terenkripsi yang gagal dibuat tidak dapat dibersihkan.'));
            }
        }
    }

    public function decrypt(string $sourcePath, string $targetPath, string $key): void
    {
        $this->ensureKeyIsValid($key);
        $input = fopen($sourcePath, 'rb');

        if ($input === false) {
            throw new RuntimeException('File backup tidak dapat dibuka untuk pemulihan.');
        }

        $output = fopen($targetPath, 'xb');

        if ($output === false) {
            fclose($input);
            throw new RuntimeException('File sementara dekripsi tidak dapat dibuat.');
        }

        $completed = false;

        try {
            $header = $this->readBytes($input, strlen(self::FILE_HEADER));

            if ($header !== self::FILE_HEADER) {
                throw new RuntimeException('Format atau versi file backup tidak dikenal.');
            }

            $chunkIndex = 0;

            while (true) {
                $lengthBytes = $this->readBytes($input, 4);
                $cipherLength = unpack('Nlength', $lengthBytes)['length'];

                if ($cipherLength === 0) {
                    if (fread($input, 1) !== '') {
                        throw new RuntimeException('Data tambahan ditemukan setelah arsip backup.');
                    }

                    break;
                }

                if ($cipherLength > self::CHUNK_BYTES) {
                    throw new RuntimeException('Salah satu bagian file backup memiliki ukuran tidak valid.');
                }

                $nonce = $this->readBytes($input, 12);
                $tag = $this->readBytes($input, 16);
                $cipherText = $this->readBytes($input, $cipherLength);
                $plainText = openssl_decrypt(
                    $cipherText,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    pack('N', $chunkIndex),
                );

                if (! is_string($plainText)) {
                    throw new RuntimeException('Dekripsi gagal; kunci salah atau file backup rusak.');
                }

                $this->writeAll($output, $plainText);
                $chunkIndex++;
            }

            $completed = true;
        } finally {
            fclose($input);
            fclose($output);

            if (! $completed && is_file($targetPath) && ! unlink($targetPath)) {
                report(new RuntimeException('File sementara dekripsi yang gagal dibuat tidak dapat dibersihkan.'));
            }
        }
    }

    private function ensureKeyIsValid(string $key): void
    {
        if (strlen($key) !== 32) {
            throw new RuntimeException('Kunci enkripsi backup harus berukuran tepat 32 byte.');
        }
    }

    /**
     * @param  resource  $stream
     */
    private function readBytes($stream, int $length): string
    {
        $contents = '';

        while (strlen($contents) < $length && ! feof($stream)) {
            $chunk = fread($stream, $length - strlen($contents));

            if ($chunk === false || $chunk === '') {
                break;
            }

            $contents .= $chunk;
        }

        if (strlen($contents) !== $length) {
            throw new RuntimeException('File backup terpotong atau tidak lengkap.');
        }

        return $contents;
    }

    /**
     * @param  resource  $stream
     */
    private function writeAll($stream, string $contents): void
    {
        $offset = 0;

        while ($offset < strlen($contents)) {
            $written = fwrite($stream, substr($contents, $offset));

            if ($written === false || $written === 0) {
                throw new RuntimeException('Data file backup tidak dapat ditulis sepenuhnya.');
            }

            $offset += $written;
        }
    }
}
