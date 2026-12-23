<?php

namespace Tests\Unit;

use App\Support\Totp;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 appendix B, SHA-1, secret "12345678901234567890" (8-digit codes). */
    public static function rfcVectors(): array
    {
        return [
            [59, '94287082'],
            [1111111109, '07081804'],
            [1111111111, '14050471'],
            [1234567890, '89005924'],
            [2000000000, '69279037'],
            [20000000000, '65353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_it_matches_the_rfc_6238_test_vectors(int $time, string $expected8): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame($expected8, Totp::codeForStep($secret, Totp::currentStep($time), 8));
        $this->assertSame(substr($expected8, -6), Totp::codeForStep($secret, Totp::currentStep($time)));
    }

    public function test_base32_round_trips_and_rejects_junk(): void
    {
        $this->assertSame('MFRGGZDFMZTWQ2LK', Totp::base32Encode('abcdefghij'));
        $this->assertSame('abcdefghij', Totp::base32Decode('mfrg gzdf-mztw q2lk'));

        $secret = Totp::generateSecret();
        $this->assertSame(32, strlen($secret));
        $this->assertSame(20, strlen(Totp::base32Decode($secret)));

        $this->expectException(InvalidArgumentException::class);
        Totp::base32Decode('not*base32!');
    }

    public function test_verify_accepts_one_step_of_drift_but_not_more(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $now = 1111111109;
        $code = fn (int $offset) => Totp::codeForStep($secret, Totp::currentStep($now) + $offset);

        $this->assertSame(Totp::currentStep($now), Totp::verify($secret, $code(0), $now));
        $this->assertSame(Totp::currentStep($now) - 1, Totp::verify($secret, $code(-1), $now));
        $this->assertSame(Totp::currentStep($now) + 1, Totp::verify($secret, $code(1), $now));
        $this->assertNull(Totp::verify($secret, $code(2), $now));
        $this->assertNull(Totp::verify($secret, $code(-2), $now));
    }

    public function test_verify_refuses_a_step_that_was_already_used(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $now = 1111111109;
        $step = Totp::currentStep($now);
        $code = Totp::codeForStep($secret, $step);

        $this->assertSame($step, Totp::verify($secret, $code, $now));
        $this->assertNull(Totp::verify($secret, $code, $now, 1, $step), 'Same code again after it was accepted.');
        $this->assertNull(Totp::verify($secret, Totp::codeForStep($secret, $step - 1), $now, 1, $step), 'An older step is refused too.');
    }

    public function test_verify_rejects_wrongly_shaped_input(): void
    {
        $secret = Totp::generateSecret();

        foreach (['', '12345', '1234567', 'abcdef', '12 34 5x'] as $bad) {
            $this->assertNull(Totp::verify($secret, $bad));
        }
    }

    public function test_spaces_in_the_code_are_ignored(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $now = 59;
        $code = Totp::codeForStep($secret, Totp::currentStep($now));

        $this->assertNotNull(Totp::verify($secret, substr($code, 0, 3).' '.substr($code, 3), $now));
    }

    public function test_the_setup_uri_contains_what_authenticator_apps_need(): void
    {
        $uri = Totp::uri('JBSWY3DPEHPK3PXP', 'owner@example.com', 'BuyingCore');

        $this->assertStringStartsWith('otpauth://totp/BuyingCore%3Aowner%40example.com?', $uri);
        $this->assertStringContainsString('secret=JBSWY3DPEHPK3PXP', $uri);
        $this->assertStringContainsString('issuer=BuyingCore', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
