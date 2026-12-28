<?php

declare(strict_types=1);

namespace App\Security;

use InvalidArgumentException;

/**
 * Time-based one-time passwords as in RFC 6238 with the parameters every authenticator application supports:
 * HMAC-SHA1, 6 digits and a step of 30 seconds.
 */
final class Totp
{
    public const STEP_SECONDS = 30;
    public const DIGITS = 6;

    /** Steps accepted before and after the current one, for clocks that disagree a little. */
    private const WINDOW = 1;
    private const SECRET_BYTES = 20;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new secret in Base32, the form authenticator applications take. */
    public static function newSecret(): string
    {
        return self::base32(random_bytes(self::SECRET_BYTES));
    }

    public static function step(int $time): int
    {
        return intdiv($time, self::STEP_SECONDS);
    }

    public static function code(#[\SensitiveParameter] string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The step whose code was given, or null. The caller must refuse a step it has already accepted, otherwise a
     * code could be used twice while it is valid.
     */
    public static function matchingStep(
        #[\SensitiveParameter] string $secret,
        #[\SensitiveParameter] string $code,
        int $time,
    ): ?int {
        if (preg_match('/\A[0-9]{6}\z/D', $code) !== 1) {
            return null;
        }
        $current = self::step($time);
        $found = null;
        // Every step of the window is compared, so the answer takes the same time wherever the match is.
        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if (hash_equals(self::code($secret, $step), $code)) {
                $found = $step;
            }
        }

        return $found;
    }

    /** The address an authenticator application reads from the QR code. */
    public static function provisioningUri(string $issuer, string $account, #[\SensitiveParameter] string $secret): string
    {
        $issuer = str_replace(':', ' ', $issuer);

        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::STEP_SECONDS;
    }

    public static function base32(#[\SensitiveParameter] string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $text = '';
        foreach (str_split($bits, 5) as $group) {
            $text .= self::ALPHABET[(int) bindec(str_pad($group, 5, '0'))];
        }

        return $text;
    }

    private static function decode(#[\SensitiveParameter] string $secret): string
    {
        if (preg_match('/\A[A-Z2-7]{16,128}\z/D', $secret) !== 1) {
            throw new InvalidArgumentException('The TOTP secret is not Base32.');
        }
        $bits = '';
        foreach (str_split($secret) as $character) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $character)), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $group) {
            if (strlen($group) === 8) {
                $bytes .= chr((int) bindec($group));
            }
        }

        return $bytes;
    }
}
