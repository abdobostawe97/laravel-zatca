<?php

declare(strict_types=1);

namespace Zatca\Tests;

use PHPUnit\Framework\TestCase as PHPUnit;
use Zatca\ZatcaManager;

abstract class TestCase extends PHPUnit
{
    /**
     * @var array<string, mixed>
     */
    protected array $config = [
        'seller' => [
            'name' => 'شركة رؤية للبرمجيات',
            'vat_number' => '310122393500003',
            'crn' => '1010101010',
            'street' => 'طريق الملك فهد',
            'building_number' => '1234',
            'city' => 'الرياض',
            'postal_code' => '12212',
            'country' => 'SA',
        ],
        'currency' => 'SAR',
        'vat_rate' => 15.0,
    ];

    protected function zatca(): ZatcaManager
    {
        return new ZatcaManager($this->config);
    }
}
