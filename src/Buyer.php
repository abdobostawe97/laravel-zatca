<?php

declare(strict_types=1);

namespace Zatca;

/**
 * The buyer of the invoice.
 *
 * A simplified invoice is normally issued to a consumer and needs no buyer
 * details, but UBL requires an AccountingCustomerParty element, and a business
 * buyer's VAT number belongs there when you have it.
 */
final class Buyer
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $vatNumber = null,
        public readonly ?string $crn = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: isset($data['name']) && $data['name'] !== '' ? (string) $data['name'] : null,
            vatNumber: isset($data['vat_number']) && $data['vat_number'] !== '' ? (string) $data['vat_number'] : null,
            crn: isset($data['crn']) && $data['crn'] !== '' ? (string) $data['crn'] : null,
        );
    }

    public function isEmpty(): bool
    {
        return $this->name === null && $this->vatNumber === null && $this->crn === null;
    }
}
