<?php

declare(strict_types=1);

namespace Zatca;

use Zatca\Exceptions\InvalidInvoiceException;

/**
 * The supplier of the invoice: the name and VAT number also go into the QR code.
 */
final class Seller
{
    public function __construct(
        public readonly string $name,
        public readonly string $vatNumber,
        public readonly ?string $crn = null,
        public readonly ?string $street = null,
        public readonly ?string $buildingNumber = null,
        public readonly ?string $city = null,
        public readonly ?string $postalCode = null,
        public readonly string $country = 'SA',
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['name'] ?? ''),
            vatNumber: (string) ($data['vat_number'] ?? ''),
            crn: self::stringOrNull($data['crn'] ?? null),
            street: self::stringOrNull($data['street'] ?? null),
            buildingNumber: self::stringOrNull($data['building_number'] ?? null),
            city: self::stringOrNull($data['city'] ?? null),
            postalCode: self::stringOrNull($data['postal_code'] ?? null),
            country: (string) ($data['country'] ?? 'SA'),
        );
    }

    public function validate(): void
    {
        if (trim($this->name) === '') {
            throw new InvalidInvoiceException('The seller name is required: it is printed on the invoice and encoded in the QR code.');
        }

        if (preg_match('/^\d{15}$/', $this->vatNumber) !== 1) {
            throw new InvalidInvoiceException("A ZATCA VAT registration number has 15 digits; \"{$this->vatNumber}\" does not.");
        }
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
