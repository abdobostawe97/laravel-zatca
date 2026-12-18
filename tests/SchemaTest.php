<?php

declare(strict_types=1);

namespace Zatca\Tests;

use DOMDocument;
use Zatca\Facades\Zatca;

/**
 * Validates the generated document against the UBL 2.1 Invoice schema.
 *
 * The schema is not bundled with the package: point ZATCA_UBL_XSD at a local
 * copy of UBL-Invoice-2.1.xsd (next to its common/ directory), or drop the
 * schema into tests/schemas/.
 */
class SchemaTest extends TestCase
{
    public function test_the_document_validates_against_the_ubl_invoice_schema(): void
    {
        $schema = getenv('ZATCA_UBL_XSD') ?: __DIR__.'/schemas/UBL-Invoice-2.1.xsd';

        if (! is_string($schema) || ! is_file($schema)) {
            $this->markTestSkipped('No UBL 2.1 schema found; set ZATCA_UBL_XSD or add tests/schemas/UBL-Invoice-2.1.xsd.');
        }

        $invoice = Zatca::invoice()
            ->withNumber('INV-3003')
            ->withIssuedAt(new \DateTimeImmutable('2026-12-18 10:30:00'))
            ->addLine('كابل', 2, 100)
            ->addLine('Adapter', 1, 50, 0);

        $document = new DOMDocument();
        $document->loadXML(Zatca::xml($invoice));

        $previous = libxml_use_internal_errors(true);
        $valid = $document->schemaValidate($schema);
        $errors = array_map(
            static fn (\LibXMLError $error): string => trim($error->message).' on line '.$error->line,
            libxml_get_errors(),
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertTrue($valid, implode("\n", $errors));
    }
}
