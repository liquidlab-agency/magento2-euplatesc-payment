<?php
/**
 * Copyright © 2015 Magento. All rights reserved.
 * See COPYING.txt for license details.
 */

namespace EuroPayment\EuPlatesc\Controller\Redirect;

/**
 * Responsible for loading page content.
 *
 * This is a basic controller that only loads the corresponding layout file. It may duplicate other such
 * controllers, and thus it is considered tech debt. This code duplication will be resolved in future releases.
 */
class Index extends \Magento\Framework\App\Action\Action
{
	private $checkoutSession;

    public function __construct(
        \Magento\Framework\App\Action\Context $context,
		\Magento\Checkout\Model\Session $checkoutSession
    ) {
        parent::__construct($context);
		$this->checkoutSession=$checkoutSession;
    }
   
    public function execute()
    {   
        $paymentMethod = $this->_objectManager->create('EuroPayment\EuPlatesc\Model\EpPay');
		$orderid = $this->checkoutSession->getLastRealOrderId();
        $resultRedirect = $this->resultRedirectFactory->create()->setUrl($paymentMethod->getPostData($orderid));
        return $resultRedirect;
    }

}
