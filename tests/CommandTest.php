<?php

declare(strict_types=1);

namespace Zatca\Tests;

use Illuminate\Container\Container;
use Symfony\Component\Console\Tester\CommandTester;
use Zatca\Console\GenerateInvoiceCommand;
use Zatca\ZatcaManager;

class CommandTest extends TestCase
{
    private function tester(): CommandTester
    {
        $container = new Container();
        $container->instance(ZatcaManager::class, new ZatcaManager($this->config));

        $command = new GenerateInvoiceCommand();
        $command->setLaravel($container);

        return new CommandTester($command);
    }

    public function test_it_prints_the_document_the_qr_code_and_the_hash(): void
    {
        $tester = $this->tester();

        $tester->execute([
            'number' => 'INV-1001',
            '--item' => ['Cable:2:100', 'Adapter:1:50'],
            '--date' => '2026-12-18 10:30:00',
        ]);

        $output = $tester->getDisplay();

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('<cbc:ID>INV-1001</cbc:ID>', $output);
        $this->assertStringContainsString('<cbc:PayableAmount currencyID="SAR">287.50</cbc:PayableAmount>', $output);
        $this->assertStringContainsString('QR (TLV base64): ', $output);
        $this->assertStringContainsString('Invoice hash: ', $output);
    }

    public function test_it_writes_the_document_to_a_file(): void
    {
        $path = sys_get_temp_dir().'/zatca-command-test.xml';
        @unlink($path);

        $tester = $this->tester();

        $tester->execute([
            'number' => 'INV-2002',
            '--item' => ['Cable:1:10'],
            '--date' => '2026-12-18 10:30:00',
            '--out' => $path,
        ]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString("Wrote {$path}", $tester->getDisplay());
        $this->assertFileExists($path);
        $this->assertStringContainsString('<cbc:ID>INV-2002</cbc:ID>', (string) file_get_contents($path));

        @unlink($path);
    }
}
