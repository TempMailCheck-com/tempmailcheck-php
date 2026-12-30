<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Fixtures/laravel-contracts.php';

/*
 * Start tests/Fixtures/mock-api.php with PHP's built-in server for the whole run.
 * Tests reach it through TMC_MOCK_URL, e.g. http://127.0.0.1:54321/v1.
 */
(static function (): void {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException("Could not find a free port: {$errstr}");
    }
    $address = (string) stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr($address, strrpos($address, ':') + 1);

    $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $process = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/Fixtures/mock-api.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the mock API server.');
    }

    $deadline = microtime(true) + 10;
    while (true) {
        $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($connection !== false) {
            fclose($connection);
            break;
        }
        if (microtime(true) > $deadline) {
            proc_terminate($process);
            throw new RuntimeException('The mock API server did not start.');
        }
        usleep(50000);
    }

    define('TMC_MOCK_URL', "http://127.0.0.1:{$port}/v1");
    // Nothing listens on port 1, so connections are refused at once.
    define('TMC_DEAD_URL', 'http://127.0.0.1:1/v1');

    register_shutdown_function(static function () use ($process, $pipes): void {
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_terminate($process);
        proc_close($process);
    });
})();
