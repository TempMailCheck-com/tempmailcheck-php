<?php

declare(strict_types=1);

namespace TempMailCheck\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use TempMailCheck\Client;

// Declared only where Laravel is installed, so class_exists() is false (not a fatal error) elsewhere.
if (class_exists(Facade::class)) {
    /**
     * @method static \TempMailCheck\Decision isAllowed(string $email)
     * @method static \TempMailCheck\CheckResult check(string $email)
     * @method static \TempMailCheck\CheckResult checkDomain(string $domain)
     * @method static \TempMailCheck\BulkJob bulk(string[] $emails)
     * @method static \TempMailCheck\BulkJob bulkStatus(string $jobId)
     * @method static \TempMailCheck\Account account()
     *
     * @see \TempMailCheck\Client
     */
    class TempMailCheck extends Facade
    {
        /**
         * @return string
         */
        protected static function getFacadeAccessor()
        {
            return Client::class;
        }
    }
}
