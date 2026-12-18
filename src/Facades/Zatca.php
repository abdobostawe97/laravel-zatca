<?php

declare(strict_types=1);

namespace Zatca\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Zatca\Invoice invoice(?string $uuid = null)
 * @method static string xml(\Zatca\Invoice $invoice, bool $pretty = true)
 * @method static string qr(\Zatca\Invoice $invoice)
 * @method static string hash(\Zatca\Invoice $invoice)
 * @method static array<string, mixed> config()
 *
 * @see \Zatca\ZatcaManager
 */
class Zatca extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'zatca';
    }
}
