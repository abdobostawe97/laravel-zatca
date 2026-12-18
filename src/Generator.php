<?php

declare(strict_types=1);

namespace Zatca;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Zatca\Support\Amount;

/**
 * Writes an invoice as a UBL 2.1 document, and fingerprints it.
 *
 * Element order follows the UBL Invoice schema, which ZATCA validates against.
 */
final class Generator
{
    public const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

    public const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    public const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public const NS_XMLNS = 'http://www.w3.org/2000/xmlns/';

    public function render(Invoice $invoice, bool $pretty = true): string
    {
        $invoice->validate();

        $currency = $invoice->currency();
        $seller = $invoice->seller();

        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = $pretty;

        $root = $document->createElementNS(self::NS_INVOICE, 'Invoice');
        $root->setAttributeNS(self::NS_XMLNS, 'xmlns:cac', self::NS_CAC);
        $root->setAttributeNS(self::NS_XMLNS, 'xmlns:cbc', self::NS_CBC);
        $document->appendChild($root);

        $this->text($document, $root, 'cbc', 'ProfileID', Invoice::PROFILE);
        $this->text($document, $root, 'cbc', 'ID', (string) $invoice->number());
        $this->text($document, $root, 'cbc', 'UUID', $invoice->uuid());
        $this->text($document, $root, 'cbc', 'IssueDate', $invoice->issueDate());
        $this->text($document, $root, 'cbc', 'IssueTime', $invoice->issueTime());
        $this->text($document, $root, 'cbc', 'InvoiceTypeCode', $invoice->typeCode(), ['name' => $invoice->subtype()]);
        $this->text($document, $root, 'cbc', 'DocumentCurrencyCode', $currency);
        $this->text($document, $root, 'cbc', 'TaxCurrencyCode', $currency);

        $qrReference = $this->element($document, $root, 'cac', 'AdditionalDocumentReference');
        $this->text($document, $qrReference, 'cbc', 'ID', 'QR');
        $attachment = $this->element($document, $qrReference, 'cac', 'Attachment');
        $this->text(
            $document,
            $attachment,
            'cbc',
            'EmbeddedDocumentBinaryObject',
            QrCode::for($invoice),
            ['mimeCode' => 'text/plain'],
        );

        $supplier = $this->element($document, $root, 'cac', 'AccountingSupplierParty');
        $party = $this->element($document, $supplier, 'cac', 'Party');

        if ($seller->crn !== null) {
            $identification = $this->element($document, $party, 'cac', 'PartyIdentification');
            $this->text($document, $identification, 'cbc', 'ID', $seller->crn, ['schemeID' => 'CRN']);
        }

        $address = $this->element($document, $party, 'cac', 'PostalAddress');

        foreach ([
            'StreetName' => $seller->street,
            'BuildingNumber' => $seller->buildingNumber,
            'CityName' => $seller->city,
            'PostalZone' => $seller->postalCode,
        ] as $name => $value) {
            if ($value !== null) {
                $this->text($document, $address, 'cbc', $name, $value);
            }
        }

        $country = $this->element($document, $address, 'cac', 'Country');
        $this->text($document, $country, 'cbc', 'IdentificationCode', $seller->country);

        $taxScheme = $this->element($document, $party, 'cac', 'PartyTaxScheme');
        $this->text($document, $taxScheme, 'cbc', 'CompanyID', $seller->vatNumber);
        $scheme = $this->element($document, $taxScheme, 'cac', 'TaxScheme');
        $this->text($document, $scheme, 'cbc', 'ID', 'VAT');

        $legalEntity = $this->element($document, $party, 'cac', 'PartyLegalEntity');
        $this->text($document, $legalEntity, 'cbc', 'RegistrationName', $seller->name);

        $customer = $this->element($document, $root, 'cac', 'AccountingCustomerParty');
        $customerParty = $this->element($document, $customer, 'cac', 'Party');
        $buyer = $invoice->buyer();

        if ($buyer !== null && ! $buyer->isEmpty()) {
            if ($buyer->crn !== null) {
                $customerIdentification = $this->element($document, $customerParty, 'cac', 'PartyIdentification');
                $this->text($document, $customerIdentification, 'cbc', 'ID', $buyer->crn, ['schemeID' => 'CRN']);
            }

            if ($buyer->vatNumber !== null) {
                $customerScheme = $this->element($document, $customerParty, 'cac', 'PartyTaxScheme');
                $this->text($document, $customerScheme, 'cbc', 'CompanyID', $buyer->vatNumber);
                $customerTaxScheme = $this->element($document, $customerScheme, 'cac', 'TaxScheme');
                $this->text($document, $customerTaxScheme, 'cbc', 'ID', 'VAT');
            }

            if ($buyer->name !== null) {
                $customerLegal = $this->element($document, $customerParty, 'cac', 'PartyLegalEntity');
                $this->text($document, $customerLegal, 'cbc', 'RegistrationName', $buyer->name);
            }
        }

        $taxTotal = $this->element($document, $root, 'cac', 'TaxTotal');
        $this->text($document, $taxTotal, 'cbc', 'TaxAmount', Amount::money($invoice->taxTotal()), ['currencyID' => $currency]);

        foreach ($invoice->taxSubtotals() as $subtotal) {
            $node = $this->element($document, $taxTotal, 'cac', 'TaxSubtotal');
            $this->text($document, $node, 'cbc', 'TaxableAmount', Amount::money($subtotal['taxable']), ['currencyID' => $currency]);
            $this->text($document, $node, 'cbc', 'TaxAmount', Amount::money($subtotal['tax']), ['currencyID' => $currency]);

            $category = $this->element($document, $node, 'cac', 'TaxCategory');
            $this->text($document, $category, 'cbc', 'ID', $subtotal['category'], [
                'schemeID' => 'UN/ECE 5305',
                'schemeAgencyID' => '6',
            ]);
            $this->text($document, $category, 'cbc', 'Percent', Amount::percent($subtotal['percent']));

            $categoryScheme = $this->element($document, $category, 'cac', 'TaxScheme');
            $this->text($document, $categoryScheme, 'cbc', 'ID', 'VAT', [
                'schemeID' => 'UN/ECE 5153',
                'schemeAgencyID' => '6',
            ]);
        }

        $totals = $this->element($document, $root, 'cac', 'LegalMonetaryTotal');
        $this->text($document, $totals, 'cbc', 'LineExtensionAmount', Amount::money($invoice->taxExclusiveTotal()), ['currencyID' => $currency]);
        $this->text($document, $totals, 'cbc', 'TaxExclusiveAmount', Amount::money($invoice->taxExclusiveTotal()), ['currencyID' => $currency]);
        $this->text($document, $totals, 'cbc', 'TaxInclusiveAmount', Amount::money($invoice->taxInclusiveTotal()), ['currencyID' => $currency]);
        $this->text($document, $totals, 'cbc', 'AllowanceTotalAmount', Amount::money(0), ['currencyID' => $currency]);
        $this->text($document, $totals, 'cbc', 'PrepaidAmount', Amount::money(0), ['currencyID' => $currency]);
        $this->text($document, $totals, 'cbc', 'PayableAmount', Amount::money($invoice->taxInclusiveTotal()), ['currencyID' => $currency]);

        foreach ($invoice->lines() as $index => $line) {
            $node = $this->element($document, $root, 'cac', 'InvoiceLine');
            $this->text($document, $node, 'cbc', 'ID', (string) ($index + 1));
            $this->text($document, $node, 'cbc', 'InvoicedQuantity', Amount::quantity($line->quantity), ['unitCode' => $line->unitCode]);
            $this->text($document, $node, 'cbc', 'LineExtensionAmount', Amount::money($line->extensionAmount()), ['currencyID' => $currency]);

            $lineTax = $this->element($document, $node, 'cac', 'TaxTotal');
            $this->text($document, $lineTax, 'cbc', 'TaxAmount', Amount::money($line->taxAmount()), ['currencyID' => $currency]);
            $this->text($document, $lineTax, 'cbc', 'RoundingAmount', Amount::money($line->totalAmount()), ['currencyID' => $currency]);

            $item = $this->element($document, $node, 'cac', 'Item');
            $this->text($document, $item, 'cbc', 'Name', $line->name);

            $classified = $this->element($document, $item, 'cac', 'ClassifiedTaxCategory');
            $this->text($document, $classified, 'cbc', 'ID', $line->taxCategory);
            $this->text($document, $classified, 'cbc', 'Percent', Amount::percent($line->taxRate));
            $classifiedScheme = $this->element($document, $classified, 'cac', 'TaxScheme');
            $this->text($document, $classifiedScheme, 'cbc', 'ID', 'VAT');

            $price = $this->element($document, $node, 'cac', 'Price');
            $this->text($document, $price, 'cbc', 'PriceAmount', Amount::money($line->unitPrice), ['currencyID' => $currency]);
        }

        return (string) $document->saveXML();
    }

    /**
     * A stable fingerprint of the invoice: the SHA-256 of the document with the
     * QR reference removed, base64 encoded.
     *
     * ZATCA's Phase 2 invoice hash also drops the extensions and the signature
     * and canonicalizes with C14N 1.1. PHP exposes C14N 1.0 only, so this is a
     * document fingerprint rather than the hash ZATCA validates.
     */
    public function hash(Invoice $invoice): string
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;

        if (! $document->loadXML($this->render($invoice, false))) {
            return '';
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('cac', self::NS_CAC);
        $xpath->registerNamespace('cbc', self::NS_CBC);

        foreach ($xpath->query('//cac:AdditionalDocumentReference[cbc:ID="QR"]') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        foreach ($xpath->query('//cac:Signature') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        $canonical = $document->documentElement?->C14N() ?: '';

        return base64_encode(hash('sha256', $canonical, true));
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function text(
        DOMDocument $document,
        DOMNode $parent,
        string $prefix,
        string $name,
        string $value,
        array $attributes = [],
    ): DOMElement {
        $element = $this->element($document, $parent, $prefix, $name);
        $element->appendChild($document->createTextNode($value));

        foreach ($attributes as $attribute => $attributeValue) {
            $element->setAttribute($attribute, $attributeValue);
        }

        return $element;
    }

    private function element(DOMDocument $document, DOMNode $parent, string $prefix, string $name): DOMElement
    {
        $namespace = $prefix === 'cac' ? self::NS_CAC : self::NS_CBC;

        $element = $document->createElementNS($namespace, $prefix.':'.$name);
        $parent->appendChild($element);

        return $element;
    }
}
