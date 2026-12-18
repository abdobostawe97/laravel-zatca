<?php

declare(strict_types=1);

namespace Zatca;

use DateTimeInterface;
use Zatca\Exceptions\InvalidInvoiceException;
use Zatca\Support\Uuid;

/**
 * A ZATCA Phase 1 (generation phase) simplified tax invoice.
 *
 * Build one, then ask the manager for its XML, QR code or hash.
 */
class Invoice
{
    /** The invoice type code of a tax invoice. */
    public const TYPE_TAX_INVOICE = '388';

    /** The UBL profile ZATCA uses for simplified invoices. */
    public const PROFILE = 'reporting:1.0';

    /**
     * Invoice type name for a simplified invoice: not a third party invoice,
     * not nominal, not an export, not a summary, not self billed and not a
     * prepayment.
     */
    public const SUBTYPE_SIMPLIFIED = '0200000';

    protected ?string $number = null;

    protected string $uuid;

    protected ?DateTimeInterface $issuedAt = null;

    protected ?Seller $seller = null;

    protected ?Buyer $buyer = null;

    protected string $currency = 'SAR';

    protected string $typeCode = self::TYPE_TAX_INVOICE;

    protected string $subtype = self::SUBTYPE_SIMPLIFIED;

    protected float $defaultTaxRate = 15.0;

    /** @var InvoiceLine[] */
    protected array $lines = [];

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?? Uuid::v4();
    }

    public static function make(?string $uuid = null): static
    {
        return new static($uuid);
    }

    public function withNumber(string $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function withUuid(string $uuid): static
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function withIssuedAt(DateTimeInterface $issuedAt): static
    {
        $this->issuedAt = $issuedAt;

        return $this;
    }

    public function withSeller(Seller $seller): static
    {
        $this->seller = $seller;

        return $this;
    }

    public function withBuyer(?Buyer $buyer): static
    {
        $this->buyer = $buyer;

        return $this;
    }

    public function withCurrency(string $currency): static
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    public function withDefaultTaxRate(float $rate): static
    {
        $this->defaultTaxRate = $rate;

        return $this;
    }

    /**
     * Add a line. The VAT rate defaults to the invoice's default rate.
     */
    public function addLine(
        InvoiceLine|string $line,
        float $quantity = 1.0,
        float $unitPrice = 0.0,
        ?float $taxRate = null,
        string $unitCode = 'PCE',
        ?string $taxCategory = null,
    ): static {
        if ($line instanceof InvoiceLine) {
            $this->lines[] = $line;

            return $this;
        }

        $rate = $taxRate ?? $this->defaultTaxRate;

        $this->lines[] = new InvoiceLine(
            name: $line,
            quantity: $quantity,
            unitPrice: $unitPrice,
            taxRate: $rate,
            unitCode: $unitCode,
            taxCategory: $taxCategory ?? ($rate > 0 ? 'S' : 'Z'),
        );

        return $this;
    }

    /**
     * @param  iterable<InvoiceLine>  $lines
     */
    public function addLines(iterable $lines): static
    {
        foreach ($lines as $line) {
            $this->addLine($line);
        }

        return $this;
    }

    public function number(): ?string
    {
        return $this->number;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function issueDate(): string
    {
        $this->requireIssuedAt();

        return $this->issuedAt->format('Y-m-d');
    }

    public function issueTime(): string
    {
        $this->requireIssuedAt();

        return $this->issuedAt->format('H:i:s');
    }

    public function issuedAt(): ?DateTimeInterface
    {
        return $this->issuedAt;
    }

    public function seller(): Seller
    {
        if ($this->seller === null) {
            throw new InvalidInvoiceException('The invoice has no seller yet; set one with withSeller().');
        }

        return $this->seller;
    }

    public function buyer(): ?Buyer
    {
        return $this->buyer;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function typeCode(): string
    {
        return $this->typeCode;
    }

    public function subtype(): string
    {
        return $this->subtype;
    }

    public function defaultTaxRate(): float
    {
        return $this->defaultTaxRate;
    }

    /**
     * @return InvoiceLine[]
     */
    public function lines(): array
    {
        return $this->lines;
    }

    /** Sum of the line amounts, VAT excluded. */
    public function taxExclusiveTotal(): float
    {
        return round(array_sum(array_map(
            static fn (InvoiceLine $line): float => $line->extensionAmount(),
            $this->lines,
        )), 2);
    }

    /** Total VAT of the invoice. */
    public function taxTotal(): float
    {
        return round(array_sum(array_map(
            static fn (InvoiceLine $line): float => $line->taxAmount(),
            $this->lines,
        )), 2);
    }

    /** Total amount including VAT, the figure shown in the QR code. */
    public function taxInclusiveTotal(): float
    {
        return round($this->taxExclusiveTotal() + $this->taxTotal(), 2);
    }

    /**
     * One subtotal per tax category and rate, as the XML needs them.
     *
     * @return array<int, array{category: string, percent: float, taxable: float, tax: float}>
     */
    public function taxSubtotals(): array
    {
        $groups = [];

        foreach ($this->lines as $line) {
            $key = $line->taxCategory.'|'.number_format($line->taxRate, 2, '.', '');

            $groups[$key] ??= [
                'category' => $line->taxCategory,
                'percent' => $line->taxRate,
                'taxable' => 0.0,
                'tax' => 0.0,
            ];

            $groups[$key]['taxable'] += $line->extensionAmount();
            $groups[$key]['tax'] += $line->taxAmount();
        }

        return array_values(array_map(static function (array $group): array {
            $group['taxable'] = round($group['taxable'], 2);
            $group['tax'] = round($group['tax'], 2);

            return $group;
        }, $groups));
    }

    /**
     * @throws InvalidInvoiceException when the invoice cannot be issued as it stands.
     */
    public function validate(): void
    {
        if ($this->number === null || trim($this->number) === '') {
            throw new InvalidInvoiceException('The invoice number is required; ZATCA expects an unbroken series per device.');
        }

        if (preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $this->uuid) !== 1) {
            throw new InvalidInvoiceException("The invoice UUID \"{$this->uuid}\" is not a UUID.");
        }

        $this->requireIssuedAt();
        $this->seller()->validate();

        if ($this->lines === []) {
            throw new InvalidInvoiceException('The invoice has no lines.');
        }
    }

    protected function requireIssuedAt(): void
    {
        if ($this->issuedAt === null) {
            throw new InvalidInvoiceException('The issue date and time are required; they are printed on the invoice and encoded in the QR code.');
        }
    }
}
