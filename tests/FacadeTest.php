<?php

declare(strict_types=1);

namespace Zatca\Tests;

use DateTimeImmutable;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Zatca\Facades\Zatca;
use Zatca\ZatcaManager;

/**
 * The facade resolves the same binding name the service provider registers,
 * so an application can call Zatca::xml() once the package is installed.
 */
class FacadeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        $container->instance('zatca', new ZatcaManager($this->config));

        Container::setInstance($container);
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);

        parent::tearDown();
    }

    public function test_the_facade_builds_and_renders_an_invoice(): void
    {
        $invoice = Zatca::invoice()
            ->withNumber('INV-4004')
            ->withIssuedAt(new DateTimeImmutable('2026-12-18 10:30:00'))
            ->addLine('Cable', 1, 100);

        $this->assertStringContainsString('<cbc:ID>INV-4004</cbc:ID>', Zatca::xml($invoice));
        $this->assertNotEmpty(Zatca::qr($invoice));
        $this->assertNotEmpty(Zatca::hash($invoice));
    }

    public function test_the_provider_is_registered_in_the_package_manifest(): void
    {
        $manifest = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true);

        $this->assertSame(['Zatca\\ZatcaServiceProvider'], $manifest['extra']['laravel']['providers']);
        $this->assertSame(['Zatca' => 'Zatca\\Facades\\Zatca'], $manifest['extra']['laravel']['aliases']);
    }
}
