<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

use Magento\Directory\Model\Currency;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Orders placed in a currency other than the base one.
 */
class CurrencyTest extends EpPayTestCase
{
    protected function setUp(): void
    {
        $this->row['currency'] = 'EUR';
        $this->row['base_grand_total'] = 497.5;
    }

    public static function types(): array
    {
        return ['standard' => ['standard'], 'sec_status' => ['sec_status'], 'manual' => ['manual']];
    }

    public static function typesWithCurrency(): array
    {
        return [
            'standard, paid' => ['standard', true],
            'standard, failed' => ['standard', false],
            'sec_status, paid' => ['sec_status', true],
            'sec_status, failed' => ['sec_status', false],
        ];
    }

    public function testTheGatewayIsAskedForTheOrderCurrency(): void
    {
        $currency = $this->createMock(Currency::class);
        $currency->method('getCode')->willReturn('RON');
        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop.test/');
        $store->method('getCurrentCurrency')->willReturn($currency);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->storeManager->method('getStore')->willReturn($store);
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $path): string => 'https://shop.test/' . $path
        );

        $address = $this->createMock(Address::class);
        $address->method('getFirstname')->willReturn('Test');
        $address->method('getLastname')->willReturn('Buyer');
        $this->billingAddress = $address;

        parse_str(explode('?', $this->method()->getPostData('000000007'), 2)[1], $fields);

        $this->assertSame('EUR', $fields['curr']);
        $this->assertEquals(100.0, $fields['amount']);
        $signed = array_intersect_key(
            $fields,
            array_flip(['amount', 'curr', 'invoice_id', 'order_desc', 'merch_id', 'timestamp', 'nonce'])
        );
        $this->assertSame($this->sign($signed, self::KEY), $fields['fp_hash']);
    }

    /**
     * @dataProvider types
     */
    public function testTheCaptureIsRegisteredInTheBaseCurrency(string $type): void
    {
        $this->method()->process($this->report($type, true, $type === 'manual' ? [] : ['curr' => 'EUR']));

        $this->assertSame([497.5], $this->captures);
        $this->assertSame('processing', $this->row['state']);
    }

    /**
     * @dataProvider typesWithCurrency
     */
    public function testAReportInAnotherCurrencyIsRefused(string $type, bool $paid): void
    {
        $this->config['emails_send'] = '3';

        $this->method()->process($this->report($type, $paid, ['curr' => 'RON']));

        $this->assertOrderUntouched('pending_payment');
        $this->assertCount($paid ? 1 : 0, $this->notes);
    }

    /**
     * @dataProvider typesWithCurrency
     */
    public function testTheCurrencyCodeIsNotCaseSensitive(string $type, bool $paid): void
    {
        $this->method()->process($this->report($type, $paid, ['curr' => 'eur']));

        $this->assertSame($paid ? [497.5] : [], $this->captures);
        $this->assertSame($paid ? [] : [7], $this->cancels);
    }

    public function testMoneyReportedForACancelledOrderIsNotedInAnyCurrency(): void
    {
        $this->row['state'] = 'canceled';

        $this->method()->process($this->report('standard', true, ['curr' => 'RON']));

        $this->assertCount(1, $this->notes);
        $this->assertStringContainsString('100.00 RON', $this->notes[0]);
        $this->assertOrderUntouched('canceled');
    }
}
