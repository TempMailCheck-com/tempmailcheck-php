<?php

declare(strict_types=1);

namespace TempMailCheck\Laravel;

use Illuminate\Support\ServiceProvider;
use TempMailCheck\Client;
use TempMailCheck\Laravel\Rules\NotDisposableExtension;

// Declared only where Laravel is installed, so class_exists() is false (not a fatal error) elsewhere.
if (class_exists(ServiceProvider::class)) {
    /**
     * Laravel integration, registered by package auto-discovery.
     *
     * - Binds TempMailCheck\Client as a singleton (also as 'tempmailcheck', used by the facade).
     * - Adds the 'not_disposable' validation rule.
     * - Publishes config/tempmailcheck.php: php artisan vendor:publish --tag=tempmailcheck-config
     */
    class TempMailCheckServiceProvider extends ServiceProvider
    {
        public function register(): void
        {
            $this->mergeConfigFrom(self::configFile(), 'tempmailcheck');

            $this->app->singleton(Client::class, static function ($app): Client {
                $config = $app->make('config');
                $options = [];
                $baseUrl = $config->get('tempmailcheck.base_url');
                if (is_string($baseUrl) && $baseUrl !== '') {
                    $options['base_url'] = $baseUrl;
                }
                $timeout = $config->get('tempmailcheck.timeout');
                if (is_numeric($timeout) && (float) $timeout > 0) {
                    $options['timeout'] = (float) $timeout;
                }
                // Fall back to config/services.php, where our guides used to put the key.
                $key = $config->get('tempmailcheck.key') ?: $config->get('services.tempmailcheck.key');

                return new Client(is_string($key) ? $key : null, $options);
            });
            $this->app->alias(Client::class, 'tempmailcheck');

            $this->app->singleton(EmailChecker::class, static function ($app): EmailChecker {
                $ttl = (int) $app->make('config')->get('tempmailcheck.cache_ttl', 600);

                return new EmailChecker(
                    $app->make(Client::class),
                    $ttl > 0 ? $app->make('cache.store') : null,
                    $ttl,
                    $app->bound('log') ? $app->make('log') : null
                );
            });
        }

        public function boot(): void
        {
            if ($this->app->runningInConsole()) {
                $this->publishes(
                    [self::configFile() => $this->app->configPath('tempmailcheck.php')],
                    'tempmailcheck-config'
                );
            }

            $this->callAfterResolving('validator', function ($factory): void {
                (new NotDisposableExtension(function (): EmailChecker {
                    return $this->app->make(EmailChecker::class);
                }))->register($factory);
            });
        }

        private static function configFile(): string
        {
            return dirname(__DIR__, 2) . '/config/tempmailcheck.php';
        }
    }
}
