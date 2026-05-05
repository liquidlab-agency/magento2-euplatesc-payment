<?php
/**
 * Copyright © 2015 Magento. All rights reserved.
 * See COPYING.txt for license details.
 */

namespace EuroPayment\EuPlatesc\Controller\Redirect;

use EuroPayment\EuPlatesc\Model\EpPay;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;

/**
 * Redirects customer to EuPlatesc payment gateway.
 */
class Index implements HttpGetActionInterface
{
    /**
     * @var EpPay
     */
    private $paymentMethod;

    /**
     * @var Session
     */
    private $checkoutSession;

    /**
     * @var RedirectFactory
     */
    private $resultRedirectFactory;

    /**
     * @param EpPay           $paymentMethod
     * @param Session         $checkoutSession
     * @param RedirectFactory $resultRedirectFactory
     */
    public function __construct(
        EpPay           $paymentMethod,
        Session         $checkoutSession,
        RedirectFactory $resultRedirectFactory
    ) {
        $this->paymentMethod         = $paymentMethod;
        $this->checkoutSession       = $checkoutSession;
        $this->resultRedirectFactory = $resultRedirectFactory;
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $orderId = $this->checkoutSession->getLastRealOrderId();
        return $this->resultRedirectFactory->create()->setUrl($this->paymentMethod->getPostData($orderId));
    }
}
