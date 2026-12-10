<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    // RFC 6238 test secret "12345678901234567890" in base32.
    private const RFC = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_matches_rfc_6238_vectors(): void
    {
        $this->assertSame('287082', Totp::at(self::RFC, intdiv(59, 30)));
        $this->assertSame('005924', Totp::at(self::RFC, intdiv(1234567890, 30)));
    }

    public function test_verify_allows_one_step_drift_only(): void
    {
        $t = 1234567890;
        $this->assertTrue(Totp::verify(self::RFC, '005924', $t + 30));
        $this->assertFalse(Totp::verify(self::RFC, '005924', $t + 90));
        $this->assertFalse(Totp::verify(self::RFC, 'abc', $t));
    }

    public function test_qr_is_svg(): void
    {
        $this->assertStringContainsString('<svg', Totp::qrSvg(self::RFC, 'a@b.com'));
    }

    public function test_new_secret_round_trips(): void
    {
        $s = Totp::newSecret();
        $this->assertSame(32, strlen($s));
        $this->assertTrue(Totp::verify($s, Totp::at($s, intdiv(time(), 30))));
    }
}
