<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Plugin;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;

class SuppressOrderEmailOnPendingPayment
{
    /**
     * Prevent the order confirmation email from being sent when the order
     * is still in pending_payment state (i.e. before EuPlatesc IPN confirmation).
     * The email is sent explicitly in EpPay::process() after the IPN is received
     * and the order transitions to processing.
     */
    public function aroundSend(
        OrderSender $subject,
        callable $proceed,
        Order $order,
        $forceSyncMode = false
    ): bool {
        if ($order->getPayment()->getMethod() === 'eppay'
            && $order->getState() === Order::STATE_PENDING_PAYMENT
        ) {
            return false;
        }

        return $proceed($order, $forceSyncMode);
    }
}
