<?php

return [

    /*
    | Your API key from https://tempmailcheck.com/dashboard/login. Keep it in .env, never in code.
    */
    'key' => env('TEMPMAILCHECK_API_KEY'),

    /*
    | Seconds to wait for an answer. When the API is slower, the address is allowed (fail open).
    */
    'timeout' => env('TEMPMAILCHECK_TIMEOUT', 3),

    /*
    | Seconds to cache each address's answer for the not_disposable rule, in your default cache store.
    | 0 turns caching off. Errors are never cached.
    */
    'cache_ttl' => env('TEMPMAILCHECK_CACHE_TTL', 600),

    /*
    | Only change this for testing against a mock server.
    */
    'base_url' => env('TEMPMAILCHECK_BASE_URL', 'https://api.tempmailcheck.com/v1'),

];
