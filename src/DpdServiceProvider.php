<?php

declare(strict_types=1);

namespace Beziworld\Dpd;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the DPD client.
 */
final class DpdServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/dpd.php', 'dpd');

        $this->app->singleton(DpdConfig::class, static function (Application $app): DpdConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('dpd', []);

            return DpdConfig::fromArray($config);
        });

        $this->app->singleton(DpdClient::class, static fn(Application $app): DpdClient => new DpdClient(
            $app->make(HttpFactory::class),
            $app->make(DpdConfig::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/dpd.php' => $this->app->configPath('dpd.php')], 'dpd-config');
        }
    }
}
