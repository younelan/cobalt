<?php

declare(strict_types=1);

namespace Cobalt\Store;

use RuntimeException;

/**
 * Encryption for credentials at rest. AES-256-GCM; the key lives in config/app_key.php and is
 * therefore only as safe as the filesystem — it protects backups and stolen files, not a
 * compromised host.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $key)
    {
        if (strlen($this->key) !== 32) {
            throw new RuntimeException('The application key must be 32 bytes.');
        }
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException(
                'No application key. Run: php bin/cobalt key:generate',
            );
        }

        $encoded = require $path;

        if (!is_string($encoded)) {
            throw new RuntimeException('The application key file is invalid.');
        }

        $key = base64_decode($encoded, true);

        if ($key === false) {
            throw new RuntimeException('The application key file is invalid.');
        }

        return new self($key);
    }

    public static function generateKeyFile(string $path): string
    {
        $encoded = base64_encode(random_bytes(32));
        $directory = dirname($path);

        if (!is_dir($directory)) {
            mkdir($directory, 0o755, true);
        }

        file_put_contents($path, "<?php\n\nreturn '" . $encoded . "';\n", LOCK_EX);
        chmod($path, 0o600);

        return $encoded;
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        // Marker byte so an empty secret still produces a non-empty ciphertext.
        $ciphertext = openssl_encrypt("\x01" . $plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($ciphertext === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public function decrypt(string $payload): ?string
    {
        $raw = base64_decode($payload, true);

        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $plain = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($plain === false || !str_starts_with($plain, "\x01")) {
            return null;
        }

        return substr($plain, 1);
    }
}
