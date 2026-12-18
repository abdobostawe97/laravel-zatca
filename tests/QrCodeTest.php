<?php

declare(strict_types=1);

namespace Zatca\Tests;

use Zatca\Exceptions\ZatcaException;
use Zatca\QrCode;

class QrCodeTest extends TestCase
{
    public function test_the_tlv_payload_is_tag_then_length_then_value(): void
    {
        $payload = QrCode::encode([
            QrCode::SELLER_NAME => 'Acme Widgets',
            QrCode::VAT_NUMBER => '310122393500003',
            QrCode::TIMESTAMP => '2026-12-18T10:30:00Z',
            QrCode::INVOICE_TOTAL => '115.00',
            QrCode::VAT_TOTAL => '15.00',
        ]);

        // Tag, length in bytes, value, for each of the five Phase 1 fields.
        $expected = "\x01\x0cAcme Widgets"
            ."\x02\x0f310122393500003"
            ."\x03\x14"."2026-12-18T10:30:00Z"
            ."\x04\x06115.00"
            ."\x05\x0515.00";

        $this->assertSame($expected, base64_decode($payload, true));
    }

    public function test_the_length_is_counted_in_bytes_not_characters(): void
    {
        // كابل is four Arabic letters and eight bytes in UTF-8.
        $payload = QrCode::encode([QrCode::SELLER_NAME => 'كابل']);

        $this->assertSame("\x01\x08كابل", base64_decode($payload, true));
    }

    public function test_a_payload_decodes_back_to_its_fields(): void
    {
        $fields = [
            QrCode::SELLER_NAME => 'شركة رؤية للبرمجيات',
            QrCode::VAT_NUMBER => '310122393500003',
            QrCode::TIMESTAMP => '2026-12-18T10:30:00Z',
            QrCode::INVOICE_TOTAL => '2817.50',
            QrCode::VAT_TOTAL => '367.50',
        ];

        $this->assertSame($fields, QrCode::decode(QrCode::encode($fields)));
    }

    public function test_a_value_that_does_not_fit_one_length_byte_is_refused(): void
    {
        $this->expectException(ZatcaException::class);

        QrCode::encode([QrCode::SELLER_NAME => str_repeat('a', 256)]);
    }

    public function test_a_payload_that_is_not_base64_is_refused(): void
    {
        $this->expectException(ZatcaException::class);

        QrCode::decode('not base64 at all!');
    }

    public function test_a_truncated_payload_is_refused(): void
    {
        $this->expectException(ZatcaException::class);

        // Announces five bytes for tag 1 but carries two.
        QrCode::decode(base64_encode("\x01\x05ab"));
    }
}
