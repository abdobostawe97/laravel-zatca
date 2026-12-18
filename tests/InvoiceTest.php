<?php

declare(strict_types=1);

namespace Zatca\Tests;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use Zatca\Exceptions\InvalidInvoiceException;
use Zatca\Generator;
use Zatca\Invoice;
use Zatca\InvoiceLine;
use Zatca\QrCode;
use Zatca\Seller;

class InvoiceTest extends TestCase
{
    private function invoice(): Invoice
    {
        return $this->zatca()
            ->invoice('8d487816-70b8-4ade-a618-9d620b73814a')
            ->withNumber('INV-1001')
            ->withIssuedAt(new DateTimeImmutable('2026-12-18 10:30:00'))
            ->addLine('كابل', quantity: 2, unitPrice: 100)
            ->addLine('Adapter', quantity: 1, unitPrice: 50);
    }

    private function xml(): string
    {
        return $this->zatca()->xml($this->invoice());
    }

    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadXML($xml);

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xpath->registerNamespace('inv', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');

        return $xpath;
    }

    public function test_totals_are_rounded_per_line_and_add_up(): void
    {
        $invoice = $this->invoice();

        $this->assertSame(250.00, $invoice->taxExclusiveTotal());
        $this->assertSame(37.50, $invoice->taxTotal());
        $this->assertSame(287.50, $invoice->taxInclusiveTotal());
    }

    public function test_lines_with_different_rates_get_their_own_tax_subtotal(): void
    {
        $invoice = $this->invoice()->addLine('كتاب', quantity: 1, unitPrice: 100, taxRate: 0);

        $subtotals = $invoice->taxSubtotals();

        $this->assertCount(2, $subtotals);
        $this->assertSame('S', $subtotals[0]['category']);
        $this->assertSame(15.0, $subtotals[0]['percent']);
        $this->assertSame(250.00, $subtotals[0]['taxable']);
        $this->assertSame('Z', $subtotals[1]['category']);
        $this->assertSame(0.0, $subtotals[1]['percent']);
        $this->assertSame(100.00, $subtotals[1]['taxable']);
        $this->assertSame(0.00, $subtotals[1]['tax']);
    }

    public function test_the_document_carries_the_phase_one_simplified_invoice_fields(): void
    {
        $xpath = $this->xpath($this->xml());

        $this->assertSame('reporting:1.0', $xpath->evaluate('string(/inv:Invoice/cbc:ProfileID)'));
        $this->assertSame('INV-1001', $xpath->evaluate('string(/inv:Invoice/cbc:ID)'));
        $this->assertSame('8d487816-70b8-4ade-a618-9d620b73814a', $xpath->evaluate('string(/inv:Invoice/cbc:UUID)'));
        $this->assertSame('2026-12-18', $xpath->evaluate('string(/inv:Invoice/cbc:IssueDate)'));
        $this->assertSame('10:30:00', $xpath->evaluate('string(/inv:Invoice/cbc:IssueTime)'));
        $this->assertSame('388', $xpath->evaluate('string(/inv:Invoice/cbc:InvoiceTypeCode)'));
        $this->assertSame('0200000', $xpath->evaluate('string(/inv:Invoice/cbc:InvoiceTypeCode/@name)'));
        $this->assertSame('SAR', $xpath->evaluate('string(/inv:Invoice/cbc:DocumentCurrencyCode)'));
        $this->assertSame('SAR', $xpath->evaluate('string(/inv:Invoice/cbc:TaxCurrencyCode)'));
    }

    public function test_the_seller_carries_its_vat_number_and_registration_name(): void
    {
        $xpath = $this->xpath($this->xml());

        $this->assertSame(
            '310122393500003',
            $xpath->evaluate('string(/inv:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID)'),
        );
        $this->assertSame(
            'شركة رؤية للبرمجيات',
            $xpath->evaluate('string(/inv:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName)'),
        );
        $this->assertSame(
            '1010101010',
            $xpath->evaluate('string(/inv:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID)'),
        );
        $this->assertSame(
            'SA',
            $xpath->evaluate('string(/inv:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode)'),
        );
    }

    public function test_the_tax_and_monetary_totals_match_the_lines(): void
    {
        $xpath = $this->xpath($this->xml());

        $this->assertSame('37.50', $xpath->evaluate('string(/inv:Invoice/cac:TaxTotal/cbc:TaxAmount)'));
        $this->assertSame('250.00', $xpath->evaluate('string(/inv:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount)'));
        $this->assertSame('37.50', $xpath->evaluate('string(/inv:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount)'));
        $this->assertSame('15.00', $xpath->evaluate('string(/inv:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent)'));
        $this->assertSame('250.00', $xpath->evaluate('string(/inv:Invoice/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount)'));
        $this->assertSame('287.50', $xpath->evaluate('string(/inv:Invoice/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount)'));
        $this->assertSame('287.50', $xpath->evaluate('string(/inv:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount)'));
        $this->assertSame(2.0, $xpath->evaluate('count(/inv:Invoice/cac:InvoiceLine)'));
    }

    public function test_each_line_keeps_its_own_amounts(): void
    {
        $xpath = $this->xpath($this->xml());

        $this->assertSame('1', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cbc:ID)'));
        $this->assertSame('2.000000', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cbc:InvoicedQuantity)'));
        $this->assertSame('PCE', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cbc:InvoicedQuantity/@unitCode)'));
        $this->assertSame('200.00', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cbc:LineExtensionAmount)'));
        $this->assertSame('30.00', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cac:TaxTotal/cbc:TaxAmount)'));
        $this->assertSame('230.00', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cac:TaxTotal/cbc:RoundingAmount)'));
        $this->assertSame('كابل', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cac:Item/cbc:Name)'));
        $this->assertSame('100.00', $xpath->evaluate('string(/inv:Invoice/cac:InvoiceLine[1]/cac:Price/cbc:PriceAmount)'));
    }

    public function test_the_qr_code_is_embedded_in_the_document(): void
    {
        $invoice = $this->invoice();
        $zatca = $this->zatca();
        $xpath = $this->xpath($zatca->xml($invoice));

        $embedded = $xpath->evaluate(
            'string(/inv:Invoice/cac:AdditionalDocumentReference[cbc:ID="QR"]/cac:Attachment/cbc:EmbeddedDocumentBinaryObject)',
        );

        $this->assertSame($zatca->qr($invoice), $embedded);
        $this->assertSame('text/plain', $xpath->evaluate(
            'string(/inv:Invoice/cac:AdditionalDocumentReference[cbc:ID="QR"]/cac:Attachment/cbc:EmbeddedDocumentBinaryObject/@mimeCode)',
        ));

        $this->assertSame([
            QrCode::SELLER_NAME => 'شركة رؤية للبرمجيات',
            QrCode::VAT_NUMBER => '310122393500003',
            QrCode::TIMESTAMP => '2026-12-18T10:30:00Z',
            QrCode::INVOICE_TOTAL => '287.50',
            QrCode::VAT_TOTAL => '37.50',
        ], QrCode::decode($embedded));
    }

    public function test_the_elements_follow_the_ubl_invoice_sequence(): void
    {
        $document = new DOMDocument();
        $document->loadXML($this->xml());

        $order = [];

        foreach ($document->documentElement->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $order[] = $child->nodeName;
            }
        }

        $this->assertSame([
            'cbc:ProfileID',
            'cbc:ID',
            'cbc:UUID',
            'cbc:IssueDate',
            'cbc:IssueTime',
            'cbc:InvoiceTypeCode',
            'cbc:DocumentCurrencyCode',
            'cbc:TaxCurrencyCode',
            'cac:AdditionalDocumentReference',
            'cac:AccountingSupplierParty',
            'cac:AccountingCustomerParty',
            'cac:TaxTotal',
            'cac:LegalMonetaryTotal',
            'cac:InvoiceLine',
            'cac:InvoiceLine',
        ], $order);
    }

    public function test_a_buyer_is_written_when_one_is_given(): void
    {
        $xpath = $this->xpath($this->zatca()->xml(
            $this->invoice()->withBuyer(new \Zatca\Buyer('شركة العميل', '300000000000003', '2020202020')),
        ));

        $this->assertSame(
            '300000000000003',
            $xpath->evaluate('string(/inv:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID)'),
        );
        $this->assertSame(
            'شركة العميل',
            $xpath->evaluate('string(/inv:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName)'),
        );
    }

    public function test_the_customer_party_is_present_even_without_a_buyer(): void
    {
        $xpath = $this->xpath($this->xml());

        $this->assertSame(1.0, $xpath->evaluate('count(/inv:Invoice/cac:AccountingCustomerParty/cac:Party)'));
        $this->assertSame('', $xpath->evaluate('string(/inv:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID)'));
    }

    public function test_the_same_invoice_always_renders_the_same_document(): void
    {
        $zatca = $this->zatca();
        $invoice = $this->invoice();

        $this->assertSame($zatca->xml($invoice), $zatca->xml($invoice));
        $this->assertSame($zatca->xml($invoice, false), (new Generator())->render($invoice, false));
    }

    public function test_the_hash_is_a_sha256_digest_that_ignores_formatting(): void
    {
        $zatca = $this->zatca();
        $invoice = $this->invoice();

        $hash = $zatca->hash($invoice);

        $this->assertSame(32, strlen((string) base64_decode($hash, true)));
        $this->assertSame($hash, $zatca->hash($invoice));
    }

    public function test_the_hash_follows_the_content(): void
    {
        $zatca = $this->zatca();

        $this->assertNotSame(
            $zatca->hash($this->invoice()),
            $zatca->hash($this->invoice()->addLine(new InvoiceLine('Extra', 1, 1))),
        );
    }

    public function test_an_invoice_without_a_number_is_refused(): void
    {
        $this->expectException(InvalidInvoiceException::class);
        $this->expectExceptionMessage('invoice number is required');

        $this->zatca()->xml($this->zatca()->invoice()->withIssuedAt(new DateTimeImmutable())->addLine('Cable', 1, 10));
    }

    public function test_a_vat_number_that_is_not_fifteen_digits_is_refused(): void
    {
        $this->expectException(InvalidInvoiceException::class);
        $this->expectExceptionMessage('15 digits');

        $this->zatca()->xml(
            $this->zatca()->invoice()
                ->withNumber('INV-1')
                ->withIssuedAt(new DateTimeImmutable())
                ->withSeller(new Seller('Acme', '12345'))
                ->addLine('Cable', 1, 10),
        );
    }

    public function test_an_invoice_without_lines_is_refused(): void
    {
        $this->expectException(InvalidInvoiceException::class);
        $this->expectExceptionMessage('no lines');

        $this->zatca()->xml($this->zatca()->invoice()->withNumber('INV-1')->withIssuedAt(new DateTimeImmutable()));
    }

    public function test_a_line_without_a_quantity_is_refused(): void
    {
        $this->expectException(InvalidInvoiceException::class);

        new InvoiceLine('Cable', quantity: 0, unitPrice: 10);
    }

    public function test_a_zero_rated_line_defaults_to_the_z_category(): void
    {
        $invoice = $this->zatca()->invoice()->addLine('Book', 1, 100, taxRate: 0);

        $this->assertSame('Z', $invoice->lines()[0]->taxCategory);
    }
}
