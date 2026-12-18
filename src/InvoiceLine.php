<?php

declare(strict_types=1);

namespace Zatca;

use Zatca\Exceptions\InvalidInvoiceException;

/**
 * One line of an invoice: an item, its quantity, unit price and VAT rate.
 *
 * Amounts are rounded to two decimals per line, so the line totals always add
 * up to the invoice totals.
 */
final class InvoiceLine
{
    /**
     * @param  string  $taxCategory  UBL tax category: S (standard), Z (zero rated), E (exempt) or O (out of scope).
     */
    public function __construct(
        public readonly string $name,
        public readonly float $quantity = 1.0,
        public readonly float $unitPrice = 0.0,
        public readonly float $taxRate = 15.0,
        public readonly string $unitCode = 'PCE',
        public readonly string $taxCategory = 'S',
    ) {
        if (trim($this->name) === '') {
            throw new InvalidInvoiceException('An invoice line needs an item name.');
        }

        if ($this->quantity <= 0) {
            throw new InvalidInvoiceException("The quantity of \"{$this->name}\" must be greater than zero.");
        }

        if ($this->unitPrice < 0) {
            throw new InvalidInvoiceException("The unit price of \"{$this->name}\" cannot be negative.");
        }

        if ($this->taxRate < 0) {
            throw new InvalidInvoiceException("The VAT rate of \"{$this->name}\" cannot be negative.");
        }

        if (! in_array($this->taxCategory, ['S', 'Z', 'E', 'O'], true)) {
            throw new InvalidInvoiceException("Unknown tax category \"{$this->taxCategory}\" on \"{$this->name}\": use S, Z, E or O.");
        }
    }

    public function extensionAmount(): float
    {
        return round($this->quantity * $this->unitPrice, 2);
    }

    public function taxAmount(): float
    {
        return round($this->extensionAmount() * $this->taxRate / 100, 2);
    }

    public function totalAmount(): float
    {
        return round($this->extensionAmount() + $this->taxAmount(), 2);
    }
}
