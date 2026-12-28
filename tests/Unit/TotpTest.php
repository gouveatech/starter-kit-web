<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\TwoFactor\RecoveryCodes;
use App\Security\Totp;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /** The secret of the RFC 6238 test vectors, "12345678901234567890". */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /** @return iterable<string, array{int, string}> the last six digits of the SHA1 vectors of RFC 6238, appendix B */
    public static function vectors(): iterable
    {
        yield '59' => [59, '287082'];
        yield '1111111109' => [1111111109, '081804'];
        yield '1111111111' => [1111111111, '050471'];
        yield '1234567890' => [1234567890, '005924'];
        yield '2000000000' => [2000000000, '279037'];
        yield '20000000000' => [20000000000, '353130'];
    }

    #[DataProvider('vectors')]
    public function testMatchesTheVectorsOfTheStandard(int $time, string $code): void
    {
        self::assertSame($code, Totp::code(self::SECRET, Totp::step($time)));
        self::assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', Totp::base32('12345678901234567890'));
    }

    public function testAcceptsOneStepOfClockDifferenceAndNoMore(): void
    {
        $now = 1111111111;
        $step = Totp::step($now);
        foreach ([-1, 0, 1] as $difference) {
            self::assertSame($step + $difference, Totp::matchingStep(self::SECRET, Totp::code(self::SECRET, $step + $difference), $now));
        }
        foreach ([-2, 2] as $difference) {
            self::assertNull(Totp::matchingStep(self::SECRET, Totp::code(self::SECRET, $step + $difference), $now));
        }
    }

    public function testRefusesAnythingThatIsNotSixDigits(): void
    {
        foreach (['', '12345', '1234567', 'abcdef', "050471\n", ' 050471'] as $code) {
            self::assertNull(Totp::matchingStep(self::SECRET, $code, 1111111111), var_export($code, true));
        }
    }

    public function testNewSecretsAreRandomAndTheAddressCarriesThem(): void
    {
        $secret = Totp::newSecret();
        self::assertMatchesRegularExpression('/\A[A-Z2-7]{32}\z/', $secret);
        self::assertNotSame($secret, Totp::newSecret());
        self::assertSame(
            'otpauth://totp/A%20B:ana%40example.test?secret=' . $secret . '&issuer=A%20B&algorithm=SHA1&digits=6&period=30',
            Totp::provisioningUri('A:B', 'ana@example.test', $secret),
        );
        $this->expectException(InvalidArgumentException::class);
        Totp::code('not base32', 1);
    }

    public function testRecoveryCodesAreUniqueAndOnlyTheirDigestIsDerived(): void
    {
        $codes = RecoveryCodes::generate();
        self::assertCount(RecoveryCodes::COUNT, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/\A(?:[A-Z2-7]{4}-){3}[A-Z2-7]{4}\z/', $code);
        }
        // Case, spaces and hyphens do not matter when typing.
        self::assertSame(RecoveryCodes::digest($codes[0]), RecoveryCodes::digest(strtolower(str_replace('-', ' ', $codes[0]))));
        self::assertNull(RecoveryCodes::digest('123456'));
        self::assertNull(RecoveryCodes::digest(''));
    }
}
