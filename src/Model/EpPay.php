<?php
/**
 * Copyright © 2015 Magento. All rights reserved.
 * See COPYING.txt for license details.
 */
namespace EuroPayment\EuPlatesc\Model;

use Magento\Quote\Api\Data\CartInterface;
use Magento\Payment\Model\Method\AbstractMethod;
use Magento\Framework\Phrase;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;



/**
 * Pay In Store payment method model
 */
class EpPay extends \Magento\Payment\Model\Method\AbstractMethod
{

    protected $_code = 'eppay';
    protected $_isOffline = true;

    protected $_isInitializeNeeded = true;

    protected $_gateUrl = "https://secure.euplatesc.ro/tdsprocess/tranzactd.php";

    protected $_orderSender;
    protected $_storeManager;
    protected $orderFactory;
	protected $_url;

	protected $encryptor;

    private $orderManagement;

	public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Api\ExtensionAttributesFactory $extensionFactory,
        \Magento\Framework\Api\AttributeValueFactory $customAttributeFactory,
        \Magento\Payment\Helper\Data $paymentData,
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \Magento\Payment\Model\Method\Logger $logger,
        \Magento\Framework\Module\ModuleListInterface $moduleList,
        \Magento\Framework\Stdlib\DateTime\TimezoneInterface $localeDate,
        \Magento\Sales\Model\OrderFactory $orderFactory,
		\Magento\Store\Model\StoreManagerInterface $storeManager,
		\Magento\Sales\Model\Order\Email\Sender\OrderSender $orderSender,
		\Magento\Framework\UrlInterface $urlBuilder,
		\Magento\Framework\Encryption\EncryptorInterface $encryptor,
        \Magento\Sales\Api\OrderManagementInterface $orderManagement,
        \Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        \Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = []){
		$this->_orderSender = $orderSender;
		$this->_url = $urlBuilder;
		$this->_storeManager = $storeManager;
		$this->encryptor = $encryptor;
        $this->orderFactory = $orderFactory;
        $this->orderManagement = $orderManagement;

        parent::__construct($context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $logger,
            $resource,
            $resourceCollection,
            $data);
    }

	public function getAmount($orderId)
    {
        return $this->getOrder($orderId)->getGrandTotal();
    }

	public function getCurrency()
    {
        return $this->_storeManager->getStore()->getCurrentCurrency()->getCode();
    }

    public function getOrderCurrency($orderId)
    {
        return $this->getOrder($orderId)->getOrderCurrencyCode();
    }

	public function getCustomerName($orderId, $first=true)
	{
		if($first)
			return $this->getOrder($orderId)->getBillingAddress()->getFirstname();
		return $this->getOrder($orderId)->getBillingAddress()->getLastname();
	}

	public function getCustomerEmail($orderId)
    {
        return $this->getOrder($orderId)->getCustomerEmail();
    }

	public function getPaymentMethod($orderId)
    {
        return $this->getOrder($orderId)->getPayment()->getMethod()==$this->_code;
    }

	public function getAditionalData($orderId){
		 return $this->getOrder($orderId)->getPayment()->getAdditionalInformation();
	}

    /**
     * NB: loadByIncrementId() returns an EMPTY order model (getId() === null) when the increment id does
     * not exist — it never returns null. The IPN handlers in process() therefore guard with
     * `$order && $order->getId()` (SEC-22) so a forged / mistyped invoice_id cannot drive
     * setState()->save() on an empty model (which would persist a phantom, order-less "canceled" row).
     */
    protected function getOrder($orderId)
    {
        $orderFactory=$this->orderFactory;
        return $orderFactory->create()->loadByIncrementId($orderId);
    }

    public function initialize($paymentAction, $stateObject)
    {
        $state = $this->getConfigData('order_status');
        $this->_gateUrl=$this->getConfigData('cgi_url');
        $stateObject->setState($state);
        $stateObject->setStatus($state);
        $stateObject->setIsNotified(false);
    }

    public function isAvailable(?CartInterface $quote = null)
    {
        // The gateway cannot be used without both values, so the method is not offered.
        $storeId = $quote ? $quote->getStoreId() : null;
        if ((string) $this->getConfigData('merch_id', $storeId) === '' || $this->getMerchKey($storeId) === '') {
            return false;
        }

        return parent::isAvailable($quote);
    }

    public function getGateUrl(){
        return $this->_gateUrl;
    }

	public function getRedirect(){
        return $this->getConfigData('redirect');
    }

	public function getRateStatus(){
        if($this->getConfigData('ractiv')=="1")
			return true;
		return false;
    }

	public function getRate(){
        if($this->getConfigData('ractiv')=="1"){
			return $this->getConfigData('rate');
		}
		return "";
    }

	public function getNrRate($code){
        return $this->getConfigData('rate_'.$code);
    }

	public function rateDisplay(){
        if($this->getConfigData('rateshow')=="0")
			return false;
		return true;
    }

	public function payText(){
        $my_lang=$this->getConfigData('lang');
		$mlang="Plateste";
		switch($my_lang){
			case 0: $mlang="Plateste";break;
			case 1: $mlang="Plateste";break;
			case 2: $mlang="Pay";break;
			case 3: $mlang="Paie";break;
			case 4: $mlang="Fizet";break;
			case 5: $mlang="Paga";break;
			case 6: $mlang="Pague";break;
			case 7: $mlang="Bezahlen";break;
		}
		return $mlang;
    }

	private function hmacsha1($key,$data) {
		$blocksize = 64;
		$hashfunc  = 'md5';
		if(strlen($key) > $blocksize)
			$key = pack('H*', $hashfunc($key));
		$key  = str_pad($key, $blocksize, chr(0x00));
		$ipad = str_repeat(chr(0x36), $blocksize);
		$opad = str_repeat(chr(0x5c), $blocksize);
		$hmac = pack('H*', $hashfunc(($key ^ $opad) . pack('H*', $hashfunc(($key ^ $ipad) . $data))));
		return bin2hex($hmac);
	}

	private function euplatesc_mac($data, $key){
		$str = NULL;

		foreach($data as $d){
			if($d === NULL || strlen($d) == 0)
				$str .= '-';
			else
				$str .= strlen($d) . $d;
		}
		$key = pack('H*', $key);
		return $this->hmacsha1($key, $str);
	}

    private function getMerchKey($storeId = null): string
    {
        $stored = (string) $this->getConfigData('merch_key', $storeId);

        // getConfigData() returns the raw value. The admin field stores it encrypted, with a "<n>:<n>:"
        // prefix; a key saved before that is plain text and is used as it is.
        if (preg_match('/^\d+:\d+:/', $stored) !== 1) {
            return $stored;
        }

        // A value that cannot be decrypted is not a key.
        try {
            return (string) $this->encryptor->decrypt($stored);
        } catch (\Throwable $e) {
            return '';
        }
    }

	/**
	 * SEC-13 capture guard: only register a capture when the order exists, was actually
	 * placed with this payment method (blocks forged IPNs steering foreign orders), and —
	 * when the gateway reports an amount — that amount matches the order total (blocks
	 * tampered / underpaid amounts).
	 */
	private function isIpnCaptureAllowed($order, $reportedAmount = null): bool
	{
		if (!$order || !$order->getId()) {
			return false;
		}
		$payment = $order->getPayment();
		if (!$payment || $payment->getMethod() !== $this->_code) {
			return false;
		}
		if ($reportedAmount !== null
			&& abs((float) $reportedAmount - (float) $order->getGrandTotal()) >= 0.01) {
			return false;
		}

		return true;
	}

    private function isEppayOrder($order): bool
    {
        $payment = $order->getPayment();

        return $payment && $payment->getMethod() === $this->_code;
    }

    private function isAwaitingPayment($order): bool
    {
        // A custom "New Order Status" is stored as the state, so the states past waiting are listed.
        $notWaiting = [
            Order::STATE_PROCESSING,
            Order::STATE_COMPLETE,
            Order::STATE_CLOSED,
            Order::STATE_CANCELED,
            Order::STATE_HOLDED,
            Order::STATE_PAYMENT_REVIEW,
        ];

        // An order invoiced by hand can keep its waiting state, so the paid total is checked too.
        return !in_array($order->getState(), $notWaiting, true) && (float) $order->getBaseTotalPaid() <= 0;
    }

    private function isOrderCurrency($order, $reportedCurrency): bool
    {
        // The manual verification message carries no currency.
        return $reportedCurrency === null
            || strcasecmp((string) $order->getOrderCurrencyCode(), (string) $reportedCurrency) === 0;
    }

    private function registerPayment($order, Phrase $unrecordedNote, array $report = []): void
    {
        if (!$this->isEppayOrder($order)) {
            return;
        }

        if (!$this->isAwaitingPayment($order)) {
            // No invoice means the money is not recorded anywhere, so the merchant has to be told.
            if (!$order->hasInvoices()) {
                $this->addNoteOnce($order, (string) $unrecordedNote);
            }
            return;
        }

        // The manual verification message has no amount or currency to compare.
        if (!$this->isOrderCurrency($order, $report['curr'] ?? null)
            || !$this->isIpnCaptureAllowed($order, $report['amount'] ?? null)
        ) {
            $this->addNoteOnce($order, (string) $this->getMismatchNote($report));
            return;
        }

        $order->setState(Order::STATE_PROCESSING)
            ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PROCESSING));
        $payment = $order->getPayment();
        // Core compares a capture with the base amount due, whatever currency the customer paid in.
        $payment->registerCaptureNotification((float) $order->getBaseGrandTotal());
        $order->setPayment($payment);
        $order->save();

        if ($this->getConfigData('emails_send') == 1 || $this->getConfigData('emails_send') == 3) {
            $this->_orderSender->send($order);
        }
    }

    private function cancelUnpaidOrder($order, $reportedCurrency = null): void
    {
        if (!$this->isEppayOrder($order) || !$this->isOrderCurrency($order, $reportedCurrency)) {
            return;
        }

        if ($this->isAwaitingPayment($order)) {
            // Cancelling through the service also releases reserved stock and coupon uses.
            if (!$this->orderManagement->cancel((int) $order->getId())) {
                return;
            }
            // Reloaded because the copy in hand still has the state from before the cancel.
            $order = $this->getOrder($order->getIncrementId());
        } elseif ($order->getState() !== Order::STATE_CANCELED || $order->getEmailSent()) {
            // A cancelled order still gets the e-mail once: the shopper's return can cancel it before this report.
            return;
        }

        if ($this->getConfigData('emails_send') == 2 || $this->getConfigData('emails_send') == 3) {
            $this->_orderSender->send($order);
        }
    }

    private function addNoteOnce($order, string $note): void
    {
        foreach ($order->getStatusHistoryCollection() as $entry) {
            if ($entry->getComment() === $note) {
                return;
            }
        }

        // Only the history entry is saved, the order itself stays as it is.
        $order->addCommentToStatusHistory($note)->save();
    }

    private function getUnrecordedPaymentNote(array $report): Phrase
    {
        return __(
            'EuPlatesc reported a successful payment for this order, but it was not recorded because the order '
            . 'is no longer awaiting payment. Please check it in your EuPlatesc account. '
            . 'Payment ID: %1, amount: %2 %3.',
            $report['ep_id'],
            $report['amount'],
            $report['curr']
        );
    }

    private function getMismatchNote(array $report): Phrase
    {
        return __(
            'EuPlatesc reported a successful payment that does not match the amount and currency of this order, '
            . 'so it was not recorded. Please check it in your EuPlatesc account. Payment ID: %1, amount: %2 %3.',
            $report['ep_id'],
            $report['amount'],
            $report['curr']
        );
    }

	public function getPostData($orderId)
    {
		$serverName = parse_url($this->_storeManager->getStore()->getBaseUrl(), PHP_URL_HOST);

		$dataAll = [
			'amount'      => $this->getAmount($orderId),
            'curr'        => $this->getOrderCurrency($orderId),
			'invoice_id'  => $orderId,
			'order_desc'  => "Plata online " . $serverName,
			'merch_id'    => $this->getConfigData('merch_id'),
			'timestamp'   => gmdate("YmdHis"),
			'nonce'       => bin2hex(random_bytes(16)),
		];

		$dataAll['fp_hash'] = strtoupper($this->euplatesc_mac($dataAll,$this->getMerchKey()));

		$dataAll['fname'] = $this->getCustomerName($orderId);
		$dataAll['lname'] = $this->getCustomerName($orderId,false);

		$dataAll['email'] = $this->getCustomerEmail($orderId);
		$additionalData = $this->getAditionalData($orderId);
		if(isset($additionalData['bankop']) && strlen($additionalData['bankop'])>3){
			$dataAll['ExtraData[rate]'] = $additionalData['bankop'];
		}

		$dataAll['ExtraData[successurl]'] = $this->_url->getUrl('checkout/onepage/success/');
		$dataAll['ExtraData[failedurl]'] = $this->_url->getUrl('euplatesc/cancel');
		$dataAll['ExtraData[backtosite]'] = $this->_url->getUrl('euplatesc/cancel');
		$dataAll['ExtraData[ep_method]'] = 'get';
		$dataAll['ExtraData[silenturl]'] = $this->_url->getUrl('euplatesc/index');

		$my_lang=$this->getConfigData('lang');
		if($my_lang>0){
			$mlang="ro";
			switch($my_lang){
				case 1: $mlang="ro";break;
				case 2: $mlang="en";break;
				case 3: $mlang="fr";break;
				case 4: $mlang="hu";break;
				case 5: $mlang="it";break;
				case 6: $mlang="es";break;
				case 7: $mlang="de";break;
			}
			$dataAll['lang']=$mlang;
		}

        return $this->getGateUrl()."?".http_build_query($dataAll);
    }

	//ipn check start
    public function process($responseData): string
    {
        // Gateway messages are accepted only once a merchant key is configured.
        if ($this->getMerchKey() === '') {
            if (isset($responseData['cart_id'])) {
                return '';
            }
            return isset($responseData['invoice_id']) ? 'Invalid signature' : 'e0';
        }

		$response = '';

		/*THIS CAN BE IGNORED IF THE ACCOUNT DOES NOT HAVE SEC_STATUS ACTIVE - START*/
		if(isset($responseData['cart_id'])){
			/*THIS CALL IS MADE BY EP OPERATORS AFTER MANUAL VERIFICATION*/
			$zcrsp = [
				'cart_id'    => addslashes(trim($responseData['cart_id'] ?? '')),
				'mid' 		 => addslashes(trim($responseData['mid'] ?? '')),
				'sec_status' => addslashes(trim($responseData['sec_status'] ?? '')),
				'type'   	 => addslashes(trim($responseData['type'] ?? '')),
				'timestamp'  => addslashes(trim($responseData['timestamp'] ?? '')),
				'invoice_id' => addslashes(trim($responseData['invoice_id'] ?? '')),
				'nonce'      => addslashes(trim($responseData['nonce'] ?? '')),
			];
			$zcrsp['fp_hash'] = strtoupper($this->euplatesc_mac($zcrsp, $this->getMerchKey()));
			$fp_hash = addslashes(trim($responseData['fp_hash'] ?? ''));
			if (hash_equals((string) $zcrsp['fp_hash'], (string) $fp_hash)) {
				$id = $responseData['invoice_id'];
				$order = $this->getOrder($id);
				if ($order && $order->getId()) {
					if($responseData['sec_status']==8 or $responseData['sec_status']==9){
						$response = "Successfully completed";
                        $this->registerPayment($order, __(
                            'EuPlatesc reported a successful payment for this order, but it was not recorded '
                            . 'because the order is no longer awaiting payment. Please check it in your '
                            . 'EuPlatesc account. Reference: %1.',
                            $zcrsp['cart_id']
                        ));
					}
					if($responseData['sec_status']==5 or $responseData['sec_status']==6){
						$response = "Tranzaction failed";
                        $this->cancelUnpaidOrder($order);
					}
				}
			}
		}else if(isset($responseData['sec_status']) and isset($responseData['invoice_id'])) {
			$zcrsp = [
				'amount'     => addslashes(trim($responseData['amount'] ?? '')),
				'curr'       => addslashes(trim($responseData['curr'] ?? '')),
				'invoice_id' => addslashes(trim($responseData['invoice_id'] ?? '')),
				'ep_id'      => addslashes(trim($responseData['ep_id'] ?? '')),
				'merch_id'   => addslashes(trim($responseData['merch_id'] ?? '')),
				'action'     => addslashes(trim($responseData['action'] ?? '')),
				'message'    => addslashes(trim($responseData['message'] ?? '')),
				'approval'   => addslashes(trim($responseData['approval'] ?? '')),
				'timestamp'  => addslashes(trim($responseData['timestamp'] ?? '')),
				'nonce'      => addslashes(trim($responseData['nonce'] ?? '')),
				'sec_status' => addslashes(trim($responseData['sec_status'] ?? '')),
			];

			$zcrsp['fp_hash'] = strtoupper($this->euplatesc_mac($zcrsp, $this->getMerchKey()));

			$fp_hash = addslashes(trim($responseData['fp_hash'] ?? ''));
			if (hash_equals((string) $zcrsp['fp_hash'], (string) $fp_hash)) {
				$id = $responseData['invoice_id'];
				$order = $this->getOrder($id);
				if ($order && $order->getId()) {
					if($responseData['action']=="0") {
						if($responseData['sec_status']==8 or $responseData['sec_status']==9){
                            $this->registerPayment($order, $this->getUnrecordedPaymentNote($zcrsp), $zcrsp);
						}
					} else {
                        $this->cancelUnpaidOrder($order, $zcrsp['curr']);
					}
				}else{
					$response = "err inv";
				}
			} else {
				$response = "Invalid signature";
			}
		/*THIS CAN BE IGNORED IF THE ACCOUNT DOES NOT HAVE SEC_STATUS ACTIVE - END*/
		}else if(isset($responseData['invoice_id'])) {
			$zcrsp = [
				'amount'     => addslashes(trim($responseData['amount'] ?? '')),
				'curr'       => addslashes(trim($responseData['curr'] ?? '')),
				'invoice_id' => addslashes(trim($responseData['invoice_id'] ?? '')),
				'ep_id'      => addslashes(trim($responseData['ep_id'] ?? '')),
				'merch_id'   => addslashes(trim($responseData['merch_id'] ?? '')),
				'action'     => addslashes(trim($responseData['action'] ?? '')),
				'message'    => addslashes(trim($responseData['message'] ?? '')),
				'approval'   => addslashes(trim($responseData['approval'] ?? '')),
				'timestamp'  => addslashes(trim($responseData['timestamp'] ?? '')),
				'nonce'      => addslashes(trim($responseData['nonce'] ?? '')),
			];

			$zcrsp['fp_hash'] = strtoupper($this->euplatesc_mac($zcrsp, $this->getMerchKey()));

			$fp_hash = addslashes(trim($responseData['fp_hash'] ?? ''));
			if (hash_equals((string) $zcrsp['fp_hash'], (string) $fp_hash)) {
				$id = $responseData['invoice_id'];
				$order = $this->getOrder($id);
				if ($order && $order->getId()) {
					if ($responseData['action']==0) {
						$response = "Success";
                        $this->registerPayment($order, $this->getUnrecordedPaymentNote($zcrsp), $zcrsp);
					}else{
						$response = "Fail";
                        $this->cancelUnpaidOrder($order, $zcrsp['curr']);
					}
				}else{
					$response = "err inv";
				}
			}else {
				$response = "Invalid signature";
			}
		} else {
			$response = "e0";
		}

		return $response;
    }

}
