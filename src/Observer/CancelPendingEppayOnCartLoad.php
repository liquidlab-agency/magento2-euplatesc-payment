<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Observer;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\Order;

class CancelPendingEppayOnCartLoad implements ObserverInterface
{
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderFactory $orderFactory,
        private readonly OrderManagementInterface $orderManagement,
        private readonly ManagerInterface $messageManager,
    ) {}

    public function execute(Observer $observer): void
    {
        $incrementId = $this->checkoutSession->getLastRealOrderId();
        if (!$incrementId) {
            return;
        }

        $order = $this->orderFactory->create()->loadByIncrementId($incrementId);
        if (!$order->getId()) {
            return;
        }

        if ($order->getState() !== Order::STATE_PENDING_PAYMENT
            || $order->getPayment()->getMethod() !== 'eppay'
        ) {
            return;
        }

        $this->orderManagement->cancel((int) $order->getId());
        $this->checkoutSession->restoreQuote();
        $this->messageManager->addNoticeMessage(
            __('Your payment was not completed. Your cart has been restored.')
        );
    }
}
