<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

use EuroPayment\EuPlatesc\Model\EpPay;
use PHPUnit\Framework\TestCase;

/**
 * SEC-13: the IPN capture guard must only allow a capture for an existing order that was
 * actually placed with this method and whose total matches the gateway-reported amount.
 */
class IsIpnCaptureAllowedTest extends TestCase
{
    private function makeEpPay(): EpPay
    {
        // Skip the heavy AbstractMethod constructor; the guard only reads $this->_code.
        $ref = new \ReflectionClass(EpPay::class);
        $ep = $ref->newInstanceWithoutConstructor();
        $code = $ref->getProperty('_code');
        $code->setAccessible(true);
        $code->setValue($ep, 'eppay');

        return $ep;
    }

    private function invokeGuard(EpPay $ep, object $order, ?string $amount = null): bool
    {
        $m = new \ReflectionMethod($ep, 'isIpnCaptureAllowed');
        $m->setAccessible(true);

        return $amount === null ? $m->invoke($ep, $order) : $m->invoke($ep, $order, $amount);
    }

    private function order(?int $id, string $method, float $total): object
    {
        $payment = new class($method) {
            public function __construct(private string $m)
            {
            }
            public function getMethod(): string
            {
                return $this->m;
            }
        };

        return new class($id, $payment, $total) {
            public function __construct(private ?int $id, private object $p, private float $t)
            {
            }
            public function getId(): ?int
            {
                return $this->id;
            }
            public function getPayment(): object
            {
                return $this->p;
            }
            public function getGrandTotal(): float
            {
                return $this->t;
            }
        };
    }

    public function testEppayOrderMatchingAmountIsCapturable(): void
    {
        $this->assertTrue($this->invokeGuard($this->makeEpPay(), $this->order(1, 'eppay', 100.00), '100.00'));
    }

    public function testEppayOrderWithoutAmountArgIsCapturable(): void
    {
        // Branch 1 (manual sec_status callback) has no reported amount — method check only.
        $this->assertTrue($this->invokeGuard($this->makeEpPay(), $this->order(1, 'eppay', 100.00)));
    }

    public function testForeignPaymentMethodIsRejected(): void
    {
        // A forged/replayed IPN pointing at an order paid by another method must not capture.
        $this->assertFalse($this->invokeGuard($this->makeEpPay(), $this->order(1, 'checkmo', 100.00), '100.00'));
    }

    public function testUnderpaidAmountIsRejected(): void
    {
        $this->assertFalse($this->invokeGuard($this->makeEpPay(), $this->order(1, 'eppay', 100.00), '1.00'));
    }

    public function testOverpaidAmountIsRejected(): void
    {
        $this->assertFalse($this->invokeGuard($this->makeEpPay(), $this->order(1, 'eppay', 100.00), '250.00'));
    }

    public function testNonExistentOrderIsRejected(): void
    {
        $this->assertFalse($this->invokeGuard($this->makeEpPay(), $this->order(null, 'eppay', 100.00), '100.00'));
    }

    public function testSubCentDifferenceIsToleratedAsFloatNoise(): void
    {
        // 0.004 delta < 0.01 epsilon → accepted (guards against float representation noise).
        $this->assertTrue($this->invokeGuard($this->makeEpPay(), $this->order(1, 'eppay', 100.004), '100.00'));
    }
}
