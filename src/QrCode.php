<?php

declare(strict_types=1);

namespace Zatca;

use Zatca\Exceptions\ZatcaException;
use Zatca\Support\Amount;

/**
 * The Phase 1 QR code: five TLV fields, base64 encoded.
 *
 * Each field is one tag byte, one length byte (the value's length in bytes)
 * and the value itself as UTF-8. Phase 2 adds tags 6 to 9 for the invoice
 * hash, the signature, the public key and the stamp, which this package does
 * not produce.
 */
final class QrCode
{
    public const SELLER_NAME = 1;

    public const VAT_NUMBER = 2;

    public const TIMESTAMP = 3;

    public const INVOICE_TOTAL = 4;

    public const VAT_TOTAL = 5;

    /**
     * The base64 TLV payload for an invoice.
     */
    public static function for(Invoice $invoice): string
    {
        return self::encode([
            self::SELLER_NAME => $invoice->seller()->name,
            self::VAT_NUMBER => $invoice->seller()->vatNumber,
            self::TIMESTAMP => self::timestampFor($invoice),
            self::INVOICE_TOTAL => Amount::money($invoice->taxInclusiveTotal()),
            self::VAT_TOTAL => Amount::money($invoice->taxTotal()),
        ]);
    }

    /**
     * The invoice date and time as ZATCA writes it in the QR code: the
     * invoice's own issue date and time with a Z suffix, not converted to UTC.
     */
    public static function timestampFor(Invoice $invoice): string
    {
        return $invoice->issueDate().'T'.$invoice->issueTime().'Z';
    }

    /**
     * @param  array<int, string>  $fields  Tag => value.
     */
    public static function encode(array $fields): string
    {
        $tlv = '';

        foreach ($fields as $tag => $value) {
            $tag = (int) $tag;
            $value = (string) $value;
            $length = strlen($value);

            if ($tag < 1 || $tag > 255) {
                throw new ZatcaException("QR tag {$tag} is outside the 1 to 255 range.");
            }

            if ($length > 255) {
                throw new ZatcaException("The value for QR tag {$tag} is {$length} bytes long; a single TLV field holds at most 255.");
            }

            $tlv .= chr($tag).chr($length).$value;
        }

        return base64_encode($tlv);
    }

    /**
     * @return array<int, string> Tag => value.
     */
    public static function decode(string $payload): array
    {
        $binary = base64_decode($payload, true);

        if ($binary === false) {
            throw new ZatcaException('The QR payload is not valid base64.');
        }

        $fields = [];
        $offset = 0;
        $size = strlen($binary);

        while ($offset < $size) {
            if ($offset + 2 > $size) {
                throw new ZatcaException('The QR payload ends inside a TLV header.');
            }

            $tag = ord($binary[$offset]);
            $length = ord($binary[$offset + 1]);
            $offset += 2;

            if ($offset + $length > $size) {
                throw new ZatcaException("The QR payload promises {$length} bytes for tag {$tag} but ends early.");
            }

            $fields[$tag] = substr($binary, $offset, $length);
            $offset += $length;
        }

        return $fields;
    }
}
