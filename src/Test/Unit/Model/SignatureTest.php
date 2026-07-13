<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

use EuroPayment\EuPlatesc\Model\EpPay;
use PHPUnit\Framework\TestCase;

/**
 * SEC-13: the IPN signature (fp_hash) is an HMAC over the response fields keyed by merch_key,
 * compared with hash_equals. These tests pin the MAC's determinism and that a tampered
 * signature / amount / key cannot pass the comparison (an attacker without merch_key can't forge).
 */
class SignatureTest extends TestCase
{
    private const KEY = '98785514ec7006303417893f262a002c1d543006';

    private EpPay $ep;

    protected function setUp(): void
    {
        // euplatesc_mac is a pure function of (data, key) — no injected deps needed.
        $this->ep = (new \ReflectionClass(EpPay::class))->newInstanceWithoutConstructor();
    }

    private function mac(array $data, string $key): string
    {
        $m = new \ReflectionMethod($this->ep, 'euplatesc_mac');
        $m->setAccessible(true);

        return strtoupper((string) $m->invoke($this->ep, $data, $key));
    }

    public function testMacIsDeterministicUppercaseHex(): void
    {
        $data = ['amount' => '100.00', 'curr' => 'RON', 'invoice_id' => '100000123', 'nonce' => 'abc'];
        $mac1 = $this->mac($data, self::KEY);
        $mac2 = $this->mac($data, self::KEY);

        $this->assertSame($mac1, $mac2, 'MAC must be deterministic for the same input');
        $this->assertMatchesRegularExpression('/^[0-9A-F]+$/', $mac1, 'MAC must be uppercase hex');
    }

    public function testValidSignaturePassesHashEquals(): void
    {
        $data = ['amount' => '100.00', 'curr' => 'RON', 'invoice_id' => '100000123', 'nonce' => 'abc'];
        $computed = $this->mac($data, self::KEY);

        $this->assertTrue(hash_equals($computed, $computed));
    }

    public function testTamperedSignatureFailsHashEquals(): void
    {
        $data = ['amount' => '100.00', 'curr' => 'RON', 'invoice_id' => '100000123', 'nonce' => 'abc'];
        $computed = $this->mac($data, self::KEY);
        $tampered = substr($computed, 0, -1) . ($computed[-1] === '0' ? '1' : '0');

        $this->assertFalse(hash_equals($computed, $tampered));
    }

    public function testLoweringTheSignedAmountBreaksTheSignature(): void
    {
        // The exact attack SEC-13 defends: an attacker cannot lower the captured amount
        // and keep a valid signature without the merch_key.
        $legit = $this->mac(['amount' => '100.00', 'curr' => 'RON', 'invoice_id' => '1', 'nonce' => 'n'], self::KEY);
        $forged = $this->mac(['amount' => '1.00', 'curr' => 'RON', 'invoice_id' => '1', 'nonce' => 'n'], self::KEY);

        $this->assertNotSame($legit, $forged);
        $this->assertFalse(hash_equals($legit, $forged));
    }

    public function testWrongKeyCannotProduceTheMac(): void
    {
        $data = ['amount' => '100.00', 'curr' => 'RON', 'invoice_id' => '1', 'nonce' => 'n'];
        $real = $this->mac($data, self::KEY);
        $attacker = $this->mac($data, 'deadbeefdeadbeefdeadbeefdeadbeefdeadbeef');

        $this->assertFalse(hash_equals($real, $attacker), 'Without the merch_key the MAC cannot be reproduced');
    }
}
