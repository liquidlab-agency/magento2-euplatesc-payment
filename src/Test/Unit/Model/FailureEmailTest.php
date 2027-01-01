<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

class FailureEmailTest extends EpPayTestCase
{
    public static function types(): array
    {
        return ['standard' => ['standard'], 'sec_status' => ['sec_status'], 'manual' => ['manual']];
    }

    /**
     * The shopper can be back in the shop, and the order cancelled, before the failure is reported.
     *
     * @dataProvider types
     */
    public function testFailureEmailIsSentOnceWhenTheOrderWasCancelledBeforeTheReport(string $type): void
    {
        $this->row['state'] = 'canceled';
        $this->config['emails_send'] = '2';
        $method = $this->method();

        $method->process($this->report($type, false));
        $method->process($this->report($type, false));

        $this->assertSame(['canceled'], $this->emails);
        $this->assertSame([], $this->cancels);
        $this->assertSame(0, $this->saves);
    }
}
