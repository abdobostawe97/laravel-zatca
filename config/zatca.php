<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Seller
    |--------------------------------------------------------------------------
    |
    | The seller details are printed on every invoice and, except for the
    | address, encoded in the QR code. The VAT registration number must be
    | the 15 digit number ZATCA issued to the business.
    |
    */

    'seller' => [
        'name' => env('ZATCA_SELLER_NAME', ''),
        'vat_number' => env('ZATCA_VAT_NUMBER', ''),
        'crn' => env('ZATCA_CRN'),
        'street' => env('ZATCA_STREET'),
        'building_number' => env('ZATCA_BUILDING_NUMBER'),
        'city' => env('ZATCA_CITY'),
        'postal_code' => env('ZATCA_POSTAL_CODE'),
        'country' => env('ZATCA_COUNTRY', 'SA'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | SAR is the currency ZATCA requires for domestic invoices. The package
    | writes the same code to DocumentCurrencyCode and TaxCurrencyCode.
    |
    */

    'currency' => env('ZATCA_CURRENCY', 'SAR'),

    /*
    |--------------------------------------------------------------------------
    | Default VAT rate
    |--------------------------------------------------------------------------
    |
    | The standard Saudi VAT rate, used for any line that does not name its
    | own rate. Zero-rated, exempt and out-of-scope lines should set their
    | own rate and tax category.
    |
    */

    'vat_rate' => 15.0,

];
