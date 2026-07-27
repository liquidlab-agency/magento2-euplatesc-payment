<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Controller\Cancel;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderManagementInterface $orderManagement,
        private readonly ManagerInterface $messageManager,
        private readonly ResultFactory $resultFactory,
    ) {}

    public function execute(): ResultInterface|ResponseInterface
    {
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        $orderId = $this->checkoutSession->getLastOrderId();
        if ($orderId) {
            try {
                $order = $this->orderRepository->get((int) $orderId);
                if ($order->getPayment()->getMethod() === 'eppay'
                    && $order->getState() === Order::STATE_PENDING_PAYMENT
                ) {
                    $this->orderManagement->cancel((int) $orderId);
                }
            } catch (\Exception $e) {
                // order not found or already processed — proceed to restore
            }

            $this->checkoutSession->restoreQuote();
        }

        $this->messageManager->addNoticeMessage(
            __('Your payment was not completed. Your cart has been restored.')
        );

        return $resultRedirect->setPath('checkout');
    }
}
