# laravel-zatca

Generate **ZATCA Phase 1** (Saudi Arabia, "Fatoora") simplified tax invoices from Laravel: a UBL 2.1 document, the TLV base64 QR code the ZATCA VAT app scans, and a document hash.

No SDK, no XML templates to maintain, no framework lock-in for the core.

```php
use Zatca\Facades\Zatca;

$invoice = Zatca::invoice()
    ->withNumber('INV-1001')
    ->withIssuedAt(now())
    ->addLine('Cable', quantity: 2, unitPrice: 100)
    ->addLine('Adapter', quantity: 1, unitPrice: 50);

$xml = Zatca::xml($invoice);    // UBL 2.1 Invoice
$qr  = Zatca::qr($invoice);     // base64 TLV for the printed QR code
$hash = Zatca::hash($invoice);  // stable document fingerprint
```

## What it covers

| | |
|---|---|
| Phase | **Phase 1, the generation phase** (in force since 4 December 2021) |
| Document | Simplified tax invoice (B2C): `cbc:InvoiceTypeCode` 388 with type name `0200000` |
| Output | UBL 2.1 XML, validated against the OASIS `UBL-Invoice-2.1.xsd` |
| QR code | The five Phase 1 TLV fields: seller name, VAT number, timestamp, total with VAT, VAT total |
| Totals | Per-line rounding, one `TaxSubtotal` per tax category and rate, VAT exclusive/inclusive totals |
| Buyer | Optional. UBL requires the element, so an empty party is written when you have no buyer details |

## What it does not cover

- **Phase 2 (integration).** No cryptographic stamp, no ECDSA signature, no device onboarding, no reporting or clearance calls to ZATCA, no `PIH`/`ICV` counters. Phase 2 tags 6 to 9 are not written into the QR code.
- **Compliance certification.** Valid output is not the same as a ZATCA-certified solution. Check your own obligations with ZATCA or your accountant.
- **PDF/A-3.** Phase 1 also allows a PDF/A-3 with the XML embedded; this package produces the XML only.
- **Credit and debit notes** (381/383), prepayments, and standard B2B tax invoices.
- `hash()` is a stable SHA-256 fingerprint of the document with the QR reference removed. ZATCA's Phase 2 invoice hash also drops the signature and canonicalizes with C14N 1.1, which PHP does not expose, so treat this as a fingerprint rather than the hash ZATCA validates.

## Requirements

- PHP 8.1 or newer with `ext-dom` and `ext-libxml`
- Laravel 10, 11 or 12 (the core classes also run outside Laravel)

## Installation

```bash
composer require abdobostawe/laravel-zatca
```

Publish the config file:

```bash
php artisan vendor:publish --tag=zatca-config
```

## Configuration

`config/zatca.php` holds the seller printed on every invoice and encoded in the QR code:

```php
return [
    'seller' => [
        'name' => env('ZATCA_SELLER_NAME', ''),
        'vat_number' => env('ZATCA_VAT_NUMBER', ''),   // 15 digits
        'crn' => env('ZATCA_CRN'),                     // commercial registration
        'street' => env('ZATCA_STREET'),
        'building_number' => env('ZATCA_BUILDING_NUMBER'),
        'city' => env('ZATCA_CITY'),
        'postal_code' => env('ZATCA_POSTAL_CODE'),
        'country' => env('ZATCA_COUNTRY', 'SA'),
    ],

    'currency' => env('ZATCA_CURRENCY', 'SAR'),
    'vat_rate' => 15.0,
];
```

## Usage

### Building an invoice

```php
use Zatca\Facades\Zatca;
use Zatca\Buyer;

$invoice = Zatca::invoice()                       // UUID v4 generated for you
    ->withNumber('INV-1001')                      // your unbroken series
    ->withIssuedAt(now())                         // printed date and time, and QR timestamp
    ->withBuyer(new Buyer('Acme Trading', '300000000000003'))
    ->addLine('Cable', quantity: 2, unitPrice: 100)          // 15% VAT from config
    ->addLine('Book', quantity: 1, unitPrice: 100, taxRate: 0); // zero rated, category Z
```

Each line can also set its own unit code and tax category:

```php
$invoice->addLine('Cable', quantity: 2, unitPrice: 100, taxRate: 15, unitCode: 'MTR', taxCategory: 'S');
```

Tax categories are the UBL codes: `S` standard, `Z` zero rated, `E` exempt, `O` out of scope. A line with a zero rate defaults to `Z`.

### Output

```php
$xml  = Zatca::xml($invoice);         // pretty printed
$raw  = Zatca::xml($invoice, false);  // single line
$qr   = Zatca::qr($invoice);
$hash = Zatca::hash($invoice);

$invoice->taxExclusiveTotal();  // 250.00
$invoice->taxTotal();           // 37.50
$invoice->taxInclusiveTotal();  // 287.50
```

### The QR code

`Zatca::qr()` returns the base64 TLV payload. Render it with any QR library, for example `simplesoftwareio/simple-qrcode` or `endroid/qr-code`, and print it on the invoice. Decode it back to check:

```php
use Zatca\QrCode;

QrCode::decode($qr);
// [1 => 'شركة رؤية للبرمجيات', 2 => '310122393500003',
//  3 => '2026-12-18T10:30:00Z', 4 => '287.50', 5 => '37.50']
```

| Tag | Field | Source |
| --- | --- | --- |
| 1 | Seller name | `seller.name` |
| 2 | Seller VAT registration number | `seller.vat_number` |
| 3 | Invoice date and time | issue date and time with a `Z` suffix, as ZATCA's own samples write it |
| 4 | Invoice total including VAT | computed from the lines |
| 5 | VAT total | computed from the lines |

Each field is a tag byte, a length byte counted in UTF-8 bytes, and the value, base64 encoded as a whole.

### Artisan

```bash
php artisan zatca:invoice INV-1001 \
  --item="Cable:2:100" \
  --item="Adapter:1:50:0" \
  --date="2026-12-18 10:30:00" \
  --out=storage/app/invoices/INV-1001.xml
```

`--item` is `name:quantity:unit-price[:vat-rate]` and can be repeated. Without `--out` the document is printed, followed by the QR payload and the hash.

### Outside Laravel

The core needs no container:

```php
use Zatca\ZatcaManager;

$zatca = new ZatcaManager([
    'seller' => ['name' => 'My Store', 'vat_number' => '310122393500003'],
    'currency' => 'SAR',
    'vat_rate' => 15.0,
]);

echo $zatca->xml($zatca->invoice()->withNumber('INV-1')->withIssuedAt(new DateTimeImmutable())->addLine('Cable', 1, 100));
```

## Validation

Invoices are validated before they are rendered: an invoice number, a UUID, an issue date and time, a seller name, a 15 digit VAT number and at least one line are required. Failures throw `Zatca\Exceptions\InvalidInvoiceException`.

## Tests

```bash
composer test
```

The suite covers the TLV framing byte for byte, the QR fields, the UBL element order, totals and rounding, the hash, the facade and the artisan command.

One test validates the document against the official UBL 2.1 schema. The schema is not bundled; point the test at a local copy:

```bash
curl -O http://docs.oasis-open.org/ubl/os-UBL-2.1/UBL-2.1.zip
unzip UBL-2.1.zip 'xsd/*'
ZATCA_UBL_XSD=$PWD/xsd/maindoc/UBL-Invoice-2.1.xsd composer test
```

Without the schema that test skips itself.

## Contributing

Issues and pull requests are welcome. Please add a test for a change in behaviour, keep the output byte-identical for the same input, and run `composer test` before opening a pull request.

## Licence

MIT. Not affiliated with, endorsed by, or supported by ZATCA.
