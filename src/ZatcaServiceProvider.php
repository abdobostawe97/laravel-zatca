<?php

declare(strict_types=1);

namespace Zatca;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Zatca\Console\GenerateInvoiceCommand;

class ZatcaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/zatca.php', 'zatca');

        $this->app->singleton(ZatcaManager::class, static function (Application $app): ZatcaManager {
            $config = $app->make('config')->get('zatca');

            return new ZatcaManager(is_array($config) ? $config : []);
        });

        $this->app->alias(ZatcaManager::class, 'zatca');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/zatca.php' => $this->app->configPath('zatca.php'),
        ], 'zatca-config');

        $this->commands([
            GenerateInvoiceCommand::class,
        ]);
    }
}
