<?php
/**
 * Copyright © 2015 Magento. All rights reserved.
 * See COPYING.txt for license details.
 */

namespace EuroPayment\EuPlatesc\Controller\Index;

use EuroPayment\EuPlatesc\Model\EpPay;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;

/**
 * IPN callback handler for EuPlatesc payment gateway.
 * Receives POST notifications from EuPlatesc and updates order status.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @var EpPay
     */
    private $paymentMethod;

    /**
     * @var RawFactory
     */
    private $rawFactory;

    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @param EpPay            $paymentMethod
     * @param RawFactory       $rawFactory
     * @param RequestInterface $request
     */
    public function __construct(
        EpPay            $paymentMethod,
        RawFactory       $rawFactory,
        RequestInterface $request
    ) {
        $this->paymentMethod = $paymentMethod;
        $this->rawFactory    = $rawFactory;
        $this->request       = $request;
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $data     = $this->request->getPostValue();
        $response = $this->paymentMethod->process($data);

        $result = $this->rawFactory->create();
        $result->setHeader('Content-Type', 'text/plain');
        $result->setContents($response);

        return $result;
    }

    /**
     * EuPlatesc IPN calls do not carry a CSRF token — disable validation.
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * EuPlatesc IPN calls do not carry a CSRF token — skip validation.
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
