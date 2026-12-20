<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class SensitiveData
{
    public static function isConfigured(): bool
    {
        return self::key() !== null;
    }

    /** @return array{ciphertext:string,iv:string,tag:string} */
    public static function encrypt(string $value): array
    {
        $key = self::key();
        if ($key === null) {
            throw new RuntimeException('Passport encryption is not configured.');
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            throw new RuntimeException('Passport data could not be encrypted.');
        }

        return [
            'ciphertext' => base64_encode($ciphertext),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
        ];
    }

    public static function decrypt(string $ciphertext, string $iv, string $tag): string
    {
        $key = self::key();
        if ($key === null) {
            throw new RuntimeException('Passport encryption is not configured.');
        }

        $ciphertextBytes = base64_decode($ciphertext, true);
        $ivBytes = base64_decode($iv, true);
        $tagBytes = base64_decode($tag, true);
        if ($ciphertextBytes === false || $ivBytes === false || strlen($ivBytes) !== 12 || $tagBytes === false || strlen($tagBytes) !== 16) {
            throw new RuntimeException('Stored passport data is invalid.');
        }
        $plain = openssl_decrypt(
            $ciphertextBytes,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $ivBytes,
            $tagBytes,
            ''
        );
        if ($plain === false) {
            throw new RuntimeException('Stored passport data could not be decrypted. Check the configured encryption key.');
        }

        return $plain;
    }

    private static function key(): ?string
    {
        $encoded = (string) config('security.data_encryption_key', '');
        if ($encoded === '') {
            return null;
        }
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('ORBITAL_DATA_KEY must be a base64-encoded 32-byte key.');
        }
        return $key;
    }
}
