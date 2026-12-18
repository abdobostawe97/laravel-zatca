<?php

declare(strict_types=1);

namespace Zatca\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Zatca\ZatcaManager;

class GenerateInvoiceCommand extends Command
{
    protected $signature = 'zatca:invoice
        {number : The invoice number, for example INV-1001}
        {--item=* : A line as name:quantity:unit-price[:vat-rate], repeatable}
        {--date= : Issue date and time, defaults to now}
        {--out= : Write the XML to this file instead of printing it}';

    protected $description = 'Generate a ZATCA Phase 1 simplified tax invoice: UBL 2.1 XML, QR code and hash';

    public function handle(ZatcaManager $zatca): int
    {
        $invoice = $zatca->invoice()
            ->withNumber((string) $this->argument('number'))
            ->withIssuedAt($this->issuedAt());

        /** @var array<int, string> $items */
        $items = $this->option('item');

        foreach ($items as $item) {
            $invoice->addLine(...$this->parseItem($item));
        }

        $xml = $zatca->xml($invoice);
        $path = $this->option('out');

        if (is_string($path) && $path !== '') {
            file_put_contents($path, $xml);
            $this->info("Wrote {$path}");
        } else {
            $this->line($xml);
        }

        $this->newLine();
        $this->line('QR (TLV base64): '.$zatca->qr($invoice));
        $this->line('Invoice hash: '.$zatca->hash($invoice));

        return self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: float, 2: float, 3: float|null}
     */
    private function parseItem(string $item): array
    {
        $parts = explode(':', $item);

        if (count($parts) < 3) {
            throw new \InvalidArgumentException("An item looks like name:quantity:unit-price[:vat-rate]; got \"{$item}\".");
        }

        return [
            $parts[0],
            (float) $parts[1],
            (float) $parts[2],
            isset($parts[3]) && $parts[3] !== '' ? (float) $parts[3] : null,
        ];
    }

    private function issuedAt(): Carbon
    {
        $date = $this->option('date');

        return is_string($date) && $date !== '' ? Carbon::parse($date) : Carbon::now();
    }
}
