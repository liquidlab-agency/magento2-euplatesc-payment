<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace EuroPayment\EuPlatesc\Test\Unit\Model;

use EuroPayment\EuPlatesc\Model\EpPay;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Model\Context;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\Order\Status\History;
use Magento\Sales\Model\OrderFactory;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Builds the payment method around one stored order. Every load returns a fresh copy of it, as a database does.
 */
abstract class EpPayTestCase extends TestCase
{
    protected const KEY = '00112233445566778899aabbccddeeff00112233';

    /** @var array<string, string> */
    protected array $config = [
        'active' => '1',
        'merch_id' => 'TESTMERCHANT',
        'merch_key' => self::KEY,
        'emails_send' => '0',
        'lang' => '0',
    ];

    /** @var array<string, mixed> */
    protected array $row = [
        'id' => 7,
        'method' => 'eppay',
        'state' => 'pending_payment',
        'grand_total' => 100.0,
        'base_grand_total' => 100.0,
        'base_total_paid' => 0.0,
        'currency' => 'RON',
        'invoiced' => false,
        'email_sent' => null,
    ];

    /** @var float[] */
    protected array $captures = [];
    /** @var int[] */
    protected array $cancels = [];
    /** @var string[] state of each order handed to the e-mail sender */
    protected array $emails = [];
    /** @var string[] */
    protected array $notes = [];

    protected int $saves = 0;
    protected bool $cancellable = true;
    protected ?Address $billingAddress = null;
    protected ?StoreManagerInterface $storeManager = null;
    protected ?UrlInterface $urlBuilder = null;
    protected ?EncryptorInterface $encryptor = null;

    protected function method(): EpPay
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            fn (string $type): object => $this->createMock($type === DirectoryHelper::class ? $type : stdClass::class)
        );
        ObjectManager::setInstance($objectManager);

        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(EventManager::class));

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path): ?string => $this->config[substr($path, strlen('payment/eppay/'))] ?? null
        );

        $factory = $this->createMock(OrderFactory::class);
        $factory->method('create')->willReturnCallback(fn (): Order => $this->order());

        $sender = $this->createMock(OrderSender::class);
        $sender->method('send')->willReturnCallback(function (Order $order): bool {
            $this->emails[] = $order->getState();
            $this->row['email_sent'] = true;
            return true;
        });

        $orderManagement = $this->createMock(OrderManagementInterface::class);
        $orderManagement->method('cancel')->willReturnCallback(function ($id): bool {
            $this->cancels[] = $id;
            if ($this->cancellable) {
                $this->row['state'] = 'canceled';
            }
            return $this->cancellable;
        });

        $dependencies = [
            'context' => $context,
            'scopeConfig' => $scopeConfig,
            'orderFactory' => $factory,
            'orderSender' => $sender,
            'orderManagement' => $orderManagement,
        ];
        if ($this->storeManager) {
            $dependencies['storeManager'] = $this->storeManager;
        }
        if ($this->urlBuilder) {
            $dependencies['urlBuilder'] = $this->urlBuilder;
        }
        if ($this->encryptor) {
            $dependencies['encryptor'] = $this->encryptor;
        }

        $arguments = [];
        foreach ((new \ReflectionClass(EpPay::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (isset($dependencies[$name])) {
                $arguments[$name] = $dependencies[$name];
            } elseif (!$parameter->isOptional()) {
                $arguments[$name] = $this->createMock($parameter->getType()->getName());
            }
        }

        return new EpPay(...$arguments);
    }

    protected function order(): Order
    {
        $data = (object) $this->row;
        $order = $this->createMock(Order::class);

        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($data->method);
        $payment->method('getAdditionalInformation')->willReturn([]);
        $payment->method('registerCaptureNotification')->willReturnCallback(
            function ($amount) use ($payment): Payment {
                $this->captures[] = $amount;
                $this->row['invoiced'] = true;
                return $payment;
            }
        );

        $config = $this->createMock(OrderConfig::class);
        $config->method('getStateDefaultStatus')->willReturnArgument(0);

        $order->method('loadByIncrementId')->willReturnSelf();
        $order->method('getId')->willReturn($data->id);
        $order->method('getIncrementId')->willReturn('000000007');
        $order->method('getPayment')->willReturn($payment);
        $order->method('getBillingAddress')->willReturn($this->billingAddress);
        $order->method('getConfig')->willReturn($config);
        $order->method('getGrandTotal')->willReturn($data->grand_total);
        $order->method('getBaseGrandTotal')->willReturn($data->base_grand_total);
        $order->method('getBaseTotalPaid')->willReturn($data->base_total_paid);
        $order->method('getOrderCurrencyCode')->willReturn($data->currency);
        $order->method('hasInvoices')->willReturn($data->invoiced);
        $order->method('getEmailSent')->willReturnCallback(fn () => $this->row['email_sent']);
        $order->method('getState')->willReturnCallback(fn () => $data->state);
        $order->method('setState')->willReturnCallback(function ($state) use ($data, $order): Order {
            $data->state = $state;
            return $order;
        });
        $order->method('setStatus')->willReturnSelf();
        $order->method('setPayment')->willReturnSelf();
        $order->method('save')->willReturnCallback(function () use ($data, $order): Order {
            $this->saves++;
            $this->row['state'] = $data->state;
            return $order;
        });
        $order->method('getStatusHistoryCollection')->willReturnCallback(
            fn (): array => array_map(function (string $comment): History {
                $entry = $this->createMock(History::class);
                $entry->method('getComment')->willReturn($comment);
                return $entry;
            }, $this->notes)
        );
        $order->method('addCommentToStatusHistory')->willReturnCallback(function ($comment): History {
            $entry = $this->createMock(History::class);
            $entry->method('save')->willReturnCallback(function () use ($comment, $entry): History {
                $this->notes[] = (string) $comment;
                return $entry;
            });
            return $entry;
        });

        return $order;
    }

    /**
     * @param string $type "standard", "sec_status" or "manual": the three messages the gateway sends
     * @return array<string, string>
     */
    protected function report(string $type, bool $paid, array $override = [], ?string $key = null): array
    {
        if ($type === 'manual') {
            $fields = [
                'cart_id' => 'CART-55',
                'mid' => 'TESTMERCHANT',
                'sec_status' => $paid ? '9' : '6',
                'type' => 'check',
                'timestamp' => '20270101120000',
                'invoice_id' => '000000007',
                'nonce' => 'abcdef',
            ];
        } else {
            $fields = [
                'amount' => '100.00',
                'curr' => 'RON',
                'invoice_id' => '000000007',
                'ep_id' => 'EP-123',
                'merch_id' => 'TESTMERCHANT',
                'action' => $paid ? '0' : '1',
                'message' => 'message',
                'approval' => 'A1',
                'timestamp' => '20270101120000',
                'nonce' => 'abcdef',
            ];
            if ($type === 'sec_status') {
                $fields['sec_status'] = '9';
            }
        }

        $fields = array_merge($fields, $override);
        $fields['fp_hash'] = $this->sign($fields, $key ?? self::KEY);

        return $fields;
    }

    /**
     * @param array<string, string> $fields
     */
    protected function sign(array $fields, string $key): string
    {
        $source = '';
        foreach ($fields as $value) {
            $source .= $value === '' ? '-' : strlen($value) . $value;
        }

        // A value that is not hexadecimal still gives bytes, with warnings that are not under test.
        set_error_handler(static fn (): bool => true);
        $bytes = (string) pack('H*', $key);
        restore_error_handler();

        return strtoupper(hash_hmac('md5', $source, $bytes));
    }

    protected function assertOrderUntouched(string $state): void
    {
        $this->assertSame([], $this->captures, 'no capture');
        $this->assertSame([], $this->cancels, 'no cancel');
        $this->assertSame(0, $this->saves, 'no save');
        $this->assertSame($state, $this->row['state']);
        $this->assertSame([], $this->emails, 'no e-mail');
    }
}
