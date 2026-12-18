<?php

declare(strict_types=1);

namespace Zatca;

/**
 * The package's entry point. It needs no container, so the core also works
 * outside Laravel:
 *
 *     $zatca = new ZatcaManager(['seller' => [...], 'vat_rate' => 15.0]);
 */
class ZatcaManager
{
    protected Generator $generator;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(protected array $config = [], ?Generator $generator = null)
    {
        $this->generator = $generator ?? new Generator();
    }

    /**
     * A new invoice, already carrying the configured seller, currency and VAT rate.
     */
    public function invoice(?string $uuid = null): Invoice
    {
        $seller = $this->config['seller'] ?? [];

        return Invoice::make($uuid)
            ->withCurrency((string) ($this->config['currency'] ?? 'SAR'))
            ->withDefaultTaxRate((float) ($this->config['vat_rate'] ?? 15.0))
            ->withSeller(Seller::fromArray(is_array($seller) ? $seller : []));
    }

    /**
     * The invoice as a UBL 2.1 document.
     */
    public function xml(Invoice $invoice, bool $pretty = true): string
    {
        return $this->generator->render($invoice, $pretty);
    }

    /**
     * The Phase 1 QR payload: base64 encoded TLV of the five required fields.
     */
    public function qr(Invoice $invoice): string
    {
        $invoice->validate();

        return QrCode::for($invoice);
    }

    /**
     * A stable fingerprint of the invoice document.
     */
    public function hash(Invoice $invoice): string
    {
        return $this->generator->hash($invoice);
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }
}
