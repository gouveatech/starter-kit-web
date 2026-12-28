<?php

declare(strict_types=1);

namespace App\Security;

use App\Bootstrap\BootstrapException;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Encryption\Algorithm;
use GouveaTech\Encryption\Cipher;
use GouveaTech\Encryption\EncryptionContext;
use GouveaTech\Encryption\EncryptionKey;
use GouveaTech\Encryption\KeyId;
use GouveaTech\Encryption\Keyring;

/**
 * Encrypts the secrets kept in the database with GouveaTech Encryption (AES-256-GCM). A value only opens for the
 * purpose and the record it was written for, so a ciphertext copied to another account is refused.
 */
final class SecretBox
{
    private function __construct(private readonly Cipher $cipher)
    {
    }

    /** APP_ENCRYPTION_KEY encrypts; APP_ENCRYPTION_PREVIOUS_KEY only decrypts, while a key is being replaced. */
    public static function from(ConfigRepository $configuration): self
    {
        $keys = [self::key($configuration->string('security.encryption_key') ?? '', 'APP_ENCRYPTION_KEY', false)];
        $previous = $configuration->string('security.previous_encryption_key') ?? '';
        if ($previous !== '') {
            $keys[] = self::key($previous, 'APP_ENCRYPTION_PREVIOUS_KEY', true);
        }

        return new self(new Cipher(new Keyring(...$keys), Algorithm::Aes256Gcm));
    }

    public function seal(#[\SensitiveParameter] string $plaintext, string $purpose, string $record): string
    {
        return $this->cipher->encrypt($plaintext, self::context($purpose, $record))->toString();
    }

    public function open(string $sealed, string $purpose, string $record): string
    {
        return $this->cipher->decrypt($sealed, self::context($purpose, $record));
    }

    /** True when the value was written with the previous key and should be written again. */
    public function needsRotation(string $sealed): bool
    {
        return $this->cipher->needsRotation($sealed);
    }

    private static function context(string $purpose, string $record): EncryptionContext
    {
        return EncryptionContext::for($purpose, null, ['record' => $record]);
    }

    private static function key(#[\SensitiveParameter] string $encoded, string $name, bool $previous): EncryptionKey
    {
        $material = base64_decode($encoded, true);
        if (!is_string($material) || strlen($material) !== 32) {
            // The value itself never reaches a message.
            throw new BootstrapException(
                "{$name} must be 32 random bytes in Base64. Run \"php scripts/upgrade.php\" or see docs/SECURITY-ACCOUNTS.md.",
            );
        }
        // The identifier follows the key, so replacing a key needs no other setting.
        $id = KeyId::fromString('k' . substr(hash('sha256', 'key-id' . $material), 0, 16));

        return $previous ? EncryptionKey::decryptOnly($id, $material) : EncryptionKey::active($id, $material);
    }
}
