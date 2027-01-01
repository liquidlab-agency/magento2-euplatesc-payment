<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

use Magento\Framework\Encryption\EncryptorInterface;
use RuntimeException;

class CallbackTest extends EpPayTestCase
{
    private const PAID_ANSWER = ['standard' => 'Success', 'sec_status' => '', 'manual' => 'Successfully completed'];
    private const FAILED_ANSWER = ['standard' => 'Fail', 'sec_status' => '', 'manual' => 'Tranzaction failed'];

    public static function types(): array
    {
        return ['standard' => ['standard'], 'sec_status' => ['sec_status'], 'manual' => ['manual']];
    }

    public static function typesAndWaitingStates(): array
    {
        $cases = [];
        foreach (['pending_payment', 'eppay_waiting', 'new'] as $state) {
            foreach (self::types() as $name => [$type]) {
                $cases["$name, $state"] = [$type, $state];
            }
        }

        return $cases;
    }

    public static function typesAndSettledStates(): array
    {
        $cases = [];
        foreach (['processing', 'complete', 'closed', 'canceled', 'holded', 'payment_review'] as $state) {
            foreach (self::types() as $name => [$type]) {
                $cases["$name, $state"] = [$type, $state];
            }
        }

        return $cases;
    }

    public static function typesAndUnrecordableStates(): array
    {
        $cases = [];
        foreach (['canceled', 'holded', 'payment_review'] as $state) {
            foreach (self::types() as $name => [$type]) {
                $cases["$name, $state"] = [$type, $state];
            }
        }

        return $cases;
    }

    /**
     * @dataProvider typesAndWaitingStates
     */
    public function testPaymentIsRecordedOnAWaitingOrder(string $type, string $state): void
    {
        $this->row['state'] = $state;

        $this->assertSame(self::PAID_ANSWER[$type], $this->method()->process($this->report($type, true)));

        $this->assertSame([100.0], $this->captures);
        $this->assertSame('processing', $this->row['state']);
    }

    /**
     * @dataProvider typesAndWaitingStates
     */
    public function testFailureCancelsAWaitingOrderThroughTheOrderService(string $type, string $state): void
    {
        $this->row['state'] = $state;

        $this->assertSame(self::FAILED_ANSWER[$type], $this->method()->process($this->report($type, false)));

        $this->assertSame([7], $this->cancels);
        $this->assertSame(0, $this->saves, 'the order is not saved past the service');
        $this->assertSame([], $this->captures);
    }

    /**
     * @dataProvider types
     */
    public function testSuccessEmailIsSentWhenSetUp(string $type): void
    {
        $this->config['emails_send'] = '1';

        $this->method()->process($this->report($type, true));

        $this->assertSame(['processing'], $this->emails);
    }

    /**
     * @dataProvider types
     */
    public function testFailureEmailSeesTheCancelledOrder(string $type): void
    {
        $this->config['emails_send'] = '2';

        $this->method()->process($this->report($type, false));

        $this->assertSame(['canceled'], $this->emails);
    }

    public function testNoFailureEmailWhenTheOrderCouldNotBeCancelled(): void
    {
        $this->config['emails_send'] = '3';
        $this->cancellable = false;

        $this->method()->process($this->report('standard', false));

        $this->assertSame([], $this->emails);
        $this->assertSame('pending_payment', $this->row['state']);
    }

    public static function unusableKeys(): array
    {
        $cases = [];
        foreach (['empty', 'fails to decrypt', 'decrypts to nothing'] as $key) {
            foreach (self::types() as $name => [$type]) {
                $cases["$key, $name, paid"] = [$key, $type, true];
                $cases["$key, $name, failed"] = [$key, $type, false];
            }
        }

        return $cases;
    }

    /**
     * @dataProvider unusableKeys
     */
    public function testEveryMessageIsRefusedWithoutAUsableKey(string $key, string $type, bool $paid): void
    {
        $stored = $key === 'empty' ? '' : '0:3:c3RvcmVk';
        $this->config['merch_key'] = $stored;
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        if ($key === 'fails to decrypt') {
            $this->encryptor->method('decrypt')->willThrowException(new RuntimeException('cipher'));
        } else {
            $this->encryptor->method('decrypt')->willReturn('');
        }

        $answer = $this->method()->process($this->report($type, $paid, [], $stored));

        $this->assertOrderUntouched('pending_payment');
        $this->assertSame($type === 'manual' ? '' : 'Invalid signature', $answer);
    }

    public function testEncryptedKeyIsDecryptedAndUsed(): void
    {
        $this->config['merch_key'] = '0:3:c3RvcmVk';
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $this->encryptor->method('decrypt')->willReturn(self::KEY);

        $this->assertSame('Success', $this->method()->process($this->report('standard', true)));
        $this->assertSame([100.0], $this->captures);
    }

    /**
     * @dataProvider types
     */
    public function testAnOrderPaidByAnotherMethodIsLeftAlone(string $type): void
    {
        $this->row['method'] = 'checkmo';
        $this->config['emails_send'] = '3';
        $method = $this->method();

        $method->process($this->report($type, true));
        $method->process($this->report($type, false));

        $this->assertOrderUntouched('pending_payment');
        $this->assertSame([], $this->notes);
    }

    /**
     * @dataProvider typesAndSettledStates
     */
    public function testFailureChangesNothingOnAnOrderThatIsNotWaiting(string $type, string $state): void
    {
        $this->row['state'] = $state;
        $this->row['email_sent'] = true;
        $this->config['emails_send'] = '3';

        $this->assertSame(self::FAILED_ANSWER[$type], $this->method()->process($this->report($type, false)));

        $this->assertOrderUntouched($state);
        $this->assertSame([], $this->notes);
    }

    /**
     * @dataProvider types
     */
    public function testFailureChangesNothingOnAnOrderInvoicedWhileWaiting(string $type): void
    {
        $this->row['invoiced'] = true;
        $this->row['base_total_paid'] = 100.0;

        $this->method()->process($this->report($type, false));
        $this->method()->process($this->report($type, true));

        $this->assertOrderUntouched('pending_payment');
        $this->assertSame([], $this->notes);
    }

    /**
     * @dataProvider typesAndSettledStates
     */
    public function testSuccessOnAPaidOrderChangesNothing(string $type, string $state): void
    {
        $this->row['state'] = $state;
        $this->row['invoiced'] = true;
        $this->row['base_total_paid'] = 100.0;
        $this->config['emails_send'] = '3';

        $this->assertSame(self::PAID_ANSWER[$type], $this->method()->process($this->report($type, true)));

        $this->assertOrderUntouched($state);
        $this->assertSame([], $this->notes);
    }

    /**
     * @dataProvider typesAndUnrecordableStates
     */
    public function testUnrecordedPaymentLeavesOneNote(string $type, string $state): void
    {
        $this->row['state'] = $state;
        $this->config['emails_send'] = '3';
        $method = $this->method();

        $this->assertSame(self::PAID_ANSWER[$type], $method->process($this->report($type, true)));
        $method->process($this->report($type, true));

        $this->assertCount(1, $this->notes);
        $expected = $type === 'manual' ? ['CART-55'] : ['EP-123', '100.00', 'RON'];
        foreach ($expected as $part) {
            $this->assertStringContainsString($part, $this->notes[0]);
        }
        $this->assertOrderUntouched($state);
    }

    /**
     * @dataProvider types
     */
    public function testTheNoteIsTranslated(string $type): void
    {
        $this->row['state'] = 'canceled';
        $this->method()->process($this->report($type, true));

        $values = $type === 'manual' ? ['%1' => 'CART-55'] : ['%1' => 'EP-123', '%2' => '100.00', '%3' => 'RON'];
        $sources = [];
        foreach (file(dirname(__DIR__, 3) . '/i18n/ro_RO.csv') as $line) {
            [$source, $translation] = str_getcsv($line, ',', '"', '');
            $this->assertNotSame('', $translation);
            $sources[] = strtr($source, $values);
        }

        $this->assertCount(1, $this->notes);
        $this->assertContains($this->notes[0], $sources);
    }

    /**
     * @dataProvider types
     */
    public function testARepeatedSuccessRecordsThePaymentOnce(string $type): void
    {
        $this->config['emails_send'] = '1';
        $method = $this->method();

        $method->process($this->report($type, true));
        $method->process($this->report($type, true));

        $this->assertSame([100.0], $this->captures);
        $this->assertSame(['processing'], $this->emails);
        $this->assertSame([], $this->notes);
    }

    /**
     * @dataProvider types
     */
    public function testARepeatedFailureCancelsOnce(string $type): void
    {
        $this->config['emails_send'] = '2';
        $method = $this->method();

        $method->process($this->report($type, false));
        $method->process($this->report($type, false));

        $this->assertSame([7], $this->cancels);
        $this->assertSame(['canceled'], $this->emails);
    }

    public function testAmountMismatchRecordsNothingAndLeavesOneNote(): void
    {
        $method = $this->method();

        $method->process($this->report('standard', true, ['amount' => '1.00']));
        $method->process($this->report('standard', true, ['amount' => '1.00']));

        $this->assertOrderUntouched('pending_payment');
        $this->assertCount(1, $this->notes);
        foreach (['does not match', 'EP-123', '1.00', 'RON'] as $part) {
            $this->assertStringContainsString($part, $this->notes[0]);
        }

        $sources = [];
        foreach (file(dirname(__DIR__, 3) . '/i18n/ro_RO.csv') as $line) {
            [$source] = str_getcsv($line, ',', '"', '');
            $sources[] = strtr($source, ['%1' => 'EP-123', '%2' => '1.00', '%3' => 'RON']);
        }
        $this->assertContains($this->notes[0], $sources);
    }

    public function testUnknownOrderIsReported(): void
    {
        $this->row['id'] = null;

        $this->assertSame('err inv', $this->method()->process($this->report('standard', true)));
        $this->assertOrderUntouched('pending_payment');
    }

    public function testWrongSignatureIsRefused(): void
    {
        $report = $this->report('standard', true, [], 'ffeeddccbbaa99887766554433221100ffeeddcc');

        $this->assertSame('Invalid signature', $this->method()->process($report));
        $this->assertOrderUntouched('pending_payment');
    }

    public static function availability(): array
    {
        return [
            'configured' => [[], true],
            'no merchant id' => [['merch_id' => ''], false],
            'no merchant key' => [['merch_key' => ''], false],
            'key that does not decrypt' => [['merch_key' => '0:3:c3RvcmVk'], false],
            'switched off' => [['active' => '0'], false],
        ];
    }

    /**
     * @dataProvider availability
     */
    public function testMethodIsOfferedOnlyWhenItCanBeUsed(array $config, bool $offered): void
    {
        $this->config = array_merge($this->config, $config);
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $this->encryptor->method('decrypt')->willReturn('');

        $this->assertSame($offered, (bool) $this->method()->isAvailable());
    }
}
