<?php

declare(strict_types=1);

namespace Beziworld\Dpd;

use Beziworld\Dpd\Console\PingCommand;
use Beziworld\Dpd\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the DPD client, the console commands and the "about" section.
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

        $this->app->singleton(DpdClient::class, static function (Application $app): DpdClient {
            $config = $app->make(DpdConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new DpdClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/dpd.php' => $this->app->configPath('dpd.php')], 'dpd-config');
            $this->commands([PingCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "DPD" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('DPD', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string ...$keys): bool => array_filter(
                $keys,
                static fn(string $key): bool => ! is_scalar($value = $config->get($key)) || trim((string) $value) === '',
            ) === [];
            $status = static fn(bool $ok): string => $ok ? '<fg=green;options=bold>CONFIGURED</>' : '<fg=yellow;options=bold>MISSING</>';

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-dpd')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-dpd')
                    : 'unknown',
                'Environment' => filter_var($config->get('dpd.sandbox', false), FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'Credentials' => $status($configured('dpd.login', 'dpd.password', 'dpd.master_fid')),
                'Tracking credentials' => $status($configured('dpd.tracking.login', 'dpd.tracking.password', 'dpd.tracking.channel')),
                'Pickup points key' => $status($configured('dpd.pudo.key')),
                'Tracking resolver' => is_string($resolver = $config->get('dpd.tracking.resolver')) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('dpd.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
