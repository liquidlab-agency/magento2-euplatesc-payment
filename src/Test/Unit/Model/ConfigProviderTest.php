<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

use EuroPayment\EuPlatesc\Model\ConfigProvider;
use EuroPayment\EuPlatesc\Model\EpPay;
use Magento\Framework\Escaper;
use Magento\Payment\Helper\Data as PaymentHelper;
use PHPUnit\Framework\TestCase;

class ConfigProviderTest extends TestCase
{
    public function testChosenBanksAreListedWithTheirInstallments(): void
    {
        $config = $this->config('apb,btrl', ['apb' => '3,6', 'btrl' => '12']);

        $this->assertTrue($config['ratestatus']);
        $this->assertSame(
            [
                ['code' => 'apb', 'name' => 'Alpha Bank', 'nr' => ['3', '6']],
                ['code' => 'btrl', 'name' => 'Banca Transilvania', 'nr' => ['12']],
            ],
            $config['rate']
        );
    }

    public function testBanksThatAreNotOfferedAreSkipped(): void
    {
        $config = $this->config('bcr,apb,,brdf,gbr', ['apb' => '3', 'gbr' => '6']);

        $this->assertTrue($config['ratestatus']);
        $this->assertSame(
            [
                ['code' => 'apb', 'name' => 'Alpha Bank', 'nr' => ['3']],
                ['code' => 'gbr', 'name' => 'Garanti Bank', 'nr' => ['6']],
            ],
            $config['rate']
        );
    }

    public static function noUsableBank(): array
    {
        return ['nothing saved' => [null], 'empty' => [''], 'only removed banks' => ['bcr,brdf']];
    }

    /**
     * @dataProvider noUsableBank
     */
    public function testWithoutAUsableBankTheListIsEmptyAndHidden(?string $saved): void
    {
        $config = $this->config($saved, []);

        $this->assertSame([], $config['rate']);
        $this->assertFalse($config['ratestatus']);
    }

    public function testABankWithNoSavedCountsRaisesNoError(): void
    {
        $errors = [];
        set_error_handler(static function (int $type, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });
        try {
            $config = $this->config('apb', []);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $errors);
        $this->assertSame([''], $config['rate'][0]['nr']);
    }

    public function testNothingIsListedWhenInstallmentsAreOff(): void
    {
        $this->assertSame(['ratestatus' => false], $this->config('apb', [], false));
    }

    /**
     * @param array<string, string> $counts
     * @return array<string, mixed>
     */
    private function config(?string $saved, array $counts, bool $active = true): array
    {
        $method = $this->createMock(EpPay::class);
        $method->method('getRateStatus')->willReturn($active);
        $method->method('rateDisplay')->willReturn(true);
        $method->method('getRate')->willReturn($saved);
        $method->method('getNrRate')->willReturnCallback(static fn (string $code): ?string => $counts[$code] ?? null);

        $helper = $this->createMock(PaymentHelper::class);
        $helper->method('getMethodInstance')->willReturn($method);

        return (new ConfigProvider($helper, $this->createMock(Escaper::class)))->getConfig()['payment']['euplatesc'];
    }
}
