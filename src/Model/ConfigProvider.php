<?php

namespace EuroPayment\EuPlatesc\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\Escaper;
use Magento\Payment\Helper\Data as PaymentHelper;

class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @var string[]
     */
    protected $rate = ['apb'=>'Alpha Bank',/*'bcr'=>'Banca Comerciala Romana',*/'btrl'=>'Banca Transilvania',/*'brdf'=>'BRD Finance',*/'rzb'=>'Raiffeisen Bank','pbr'=>'First Bank','gbr'=>'Garanti Bank'];
    /**
     * @var Escaper
     */
    protected $escaper;
    protected $euplatesc;
    /**
     * @param Escaper $escaper
     */
    public function __construct(PaymentHelper $paymentHelper,Escaper $escaper) {
        $this->escaper = $escaper;
		$this->euplatesc=$paymentHelper->getMethodInstance("eppay");
    }
	
    /**
     * {@inheritdoc}
     */
    public function getConfig()
    {
        $config = [];
        $config['payment']['euplatesc']['ratestatus'] = $this->euplatesc->getRateStatus();
        if ($this->euplatesc->getRateStatus()) {
            $config['payment']['euplatesc']['ratedisplay'] = $this->euplatesc->rateDisplay();

            $rates = $this->getActiveRates();
            $config['payment']['euplatesc']['rate'] = $rates;
            // With no bank to pick there is nothing to show.
            $config['payment']['euplatesc']['ratestatus'] = $rates !== [];
        }

        return $config;
    }

    private function getActiveRates(): array
    {
        $rates = [];
        // The saved list can be empty, or name a bank this module no longer offers.
        foreach (explode(',', (string) $this->euplatesc->getRate()) as $code) {
            if (!isset($this->rate[$code])) {
                continue;
            }
            $rates[] = [
                'code' => $code,
                'name' => $this->rate[$code],
                'nr' => explode(',', (string) $this->euplatesc->getNrRate($code)),
            ];
        }

        return $rates;
    }
}