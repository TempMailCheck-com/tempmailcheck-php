<?php

/*
 * A local stand-in for https://api.tempmailcheck.com/v1, run with `php -S` by tests/bootstrap.php.
 * Response shapes follow https://tempmailcheck.com/docs.
 *
 * API keys:
 *   test_key, pro_key       valid (Free and Pro plan; bulk needs pro_key)
 *   key_402                 402 limit reached
 *   key_429                 429 with Retry-After: 7 and retry_after 6.2 in the body
 *   key_429_body            429 with retry_after 2.5 in the body only
 *   key_500                 500 with a JSON error
 *   key_503_html            503 with an HTML body
 *   key_200_html            200 with an HTML body
 *   key_200_no_verdict      200 JSON without is_legit
 *   anything else           401
 *
 * Emails and domains pick the verdict: mailinator.com is disposable, nomx.example is undeliverable,
 * privaterelay.appleid.com is a privacy relay (risky), gmail.com is a free provider, other valid
 * domains are legit. slow@example.com trickles its answer for 5 seconds (for timeout tests).
 */

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$key = $_SERVER['HTTP_X_API_KEY'] ?? '';
$received = [
    'api_key' => $key,
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null,
    'query' => $_SERVER['QUERY_STRING'] ?? '',
];

/**
 * @param array<string, mixed>|string $body
 * @param string[]                    $headers
 */
function respond(int $status, $body, array $headers = []): void
{
    http_response_code($status);
    header(is_string($body) ? 'Content-Type: text/html' : 'Content-Type: application/json; charset=utf-8');
    foreach ($headers as $header) {
        header($header);
    }
    if (is_array($body) && !isset($body['status'])) {
        $body = ['status' => $status] + $body;
    }
    echo is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function error_response(int $status, string $message, array $extra = [], array $headers = []): void
{
    respond($status, array_merge(['status' => $status, 'error' => $message], $extra), $headers);
}

/**
 * The verdict fields for a domain.
 *
 * @return array<string, mixed>
 */
function verdict_for(string $domain): array
{
    $base = ['disposable' => false, 'free_provider' => false, 'privacy_relay' => false, 'relay_service' => null, 'has_mx' => true];
    switch ($domain) {
        case 'mailinator.com':
            return ['disposable' => true] + $base + ['is_legit' => false, 'verdict' => 'disposable',
                'reason' => 'mailinator.com is a disposable (temporary) email provider.', 'flags' => ['disposable_domain'], 'score' => 0.2];
        case 'nomx.example':
            return ['has_mx' => false] + $base + ['is_legit' => false, 'verdict' => 'undeliverable',
                'reason' => 'nomx.example has no mail server, so it cannot receive email.', 'flags' => ['no_mx_records'], 'score' => 0.1];
        case 'privaterelay.appleid.com':
            return ['privacy_relay' => true, 'relay_service' => 'Apple Hide My Email'] + $base + ['is_legit' => true, 'verdict' => 'risky',
                'reason' => 'This is an Apple Hide My Email forwarding address.', 'flags' => ['privacy_relay'], 'score' => 0.7];
        case 'gmail.com':
            return ['free_provider' => true] + $base + ['is_legit' => true, 'verdict' => 'legit',
                'reason' => 'gmail.com accepts email and is not a disposable provider.', 'flags' => ['free_provider'], 'score' => 0.9];
        default:
            return $base + ['is_legit' => true, 'verdict' => 'legit',
                'reason' => $domain . ' accepts email and is not a disposable provider.', 'flags' => [], 'score' => 1.0];
    }
}

if (strncmp($path, '/v1/', 4) !== 0) {
    error_response(404, 'Not found.');
}
$route = substr($path, 3);

// Authentication and account-level errors, in the API's order.
$plans = ['test_key' => 'free', 'pro_key' => 'pro'];
switch ($key) {
    case 'key_402':
        error_response(402, 'Daily limit reached. Upgrade your plan.', ['daily_limit' => 100, 'requests_today' => 100]);
        break;
    case 'key_429':
        error_response(429, 'Rate limit exceeded.', ['retry_after' => 6.2], ['Retry-After: 7']);
        break;
    case 'key_429_body':
        error_response(429, 'Rate limit exceeded.', ['retry_after' => 2.5]);
        break;
    case 'key_500':
        error_response(500, 'Internal server error.');
        break;
    case 'key_503_html':
        respond(503, '<html><body>Service Unavailable</body></html>');
        break;
    case 'key_200_html':
        respond(200, '<html><body>Hello from a captive portal</body></html>');
        break;
    case 'key_200_no_verdict':
        respond(200, ['email' => 'jane@example.com']);
        break;
    default:
        if (!isset($plans[$key])) {
            error_response(401, $key === '' ? 'Missing API key. Provide via X-API-Key header or api_key query parameter.' : 'Invalid API key.');
        }
}
$plan = $plans[$key];

if ($route === '/check') {
    if ($method !== 'GET') {
        error_response(405, 'Method not allowed. Use GET.');
    }
    $email = trim($_GET['email'] ?? '');
    if ($email === '') {
        error_response(400, 'Missing required parameter: email');
    }
    if (strlen($email) > 254) {
        error_response(422, 'Email address too long.');
    }
    if ($email === 'slow@example.com') {
        header('Content-Type: application/json');
        while (ob_get_level() > 0) {
            ob_end_flush(); // php.ini may buffer output, which would hide the trickle
        }
        for ($i = 0; $i < 100; $i++) {
            echo ' '; // the server stops as soon as the client hangs up
            flush();
            usleep(50000);
        }
        echo json_encode(['status' => 200] + verdict_for('example.com'));
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        error_response(422, 'Invalid email format.', [
            'email' => strtolower($email),
            'valid_syntax' => false,
            'is_legit' => false,
            'verdict' => 'invalid',
            'reason' => 'Not a valid email address format.',
            'flags' => ['invalid_syntax'],
        ]);
    }
    $domain = strtolower(substr($email, strrpos($email, '@') + 1));
    $verdict = verdict_for($domain);
    respond(200, [
        'email' => strtolower($email),
        'domain' => $domain,
        'is_legit' => $verdict['is_legit'],
        'verdict' => $verdict['verdict'],
        'reason' => $verdict['reason'],
        'valid_syntax' => true,
        'disposable' => $verdict['disposable'],
        'free_provider' => $verdict['free_provider'],
        'privacy_relay' => $verdict['privacy_relay'],
        'relay_service' => $verdict['relay_service'],
        'has_mx' => $verdict['has_mx'],
        'flags' => $verdict['flags'],
        'score' => $verdict['score'],
        'credits_remaining' => 950,
        'ms' => 14,
        '_received' => $received,
    ]);
}

if ($route === '/domain') {
    $domain = trim(strtolower($_GET['domain'] ?? ''));
    if ($domain === '') {
        error_response(400, 'Missing required parameter: domain');
    }
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/', $domain)) {
        error_response(422, 'Invalid domain format.');
    }
    $verdict = verdict_for($domain);
    respond(200, [
        'domain' => $domain,
        'is_legit' => $verdict['is_legit'],
        'verdict' => $verdict['verdict'],
        'reason' => $verdict['reason'],
        'disposable' => $verdict['disposable'],
        'free_provider' => $verdict['free_provider'],
        'privacy_relay' => $verdict['privacy_relay'],
        'relay_service' => $verdict['relay_service'],
        'has_mx' => $verdict['has_mx'],
        'flags' => $verdict['flags'],
        'credits_remaining' => 949,
        'ms' => 9,
    ]);
}

if ($route === '/bulk') {
    if ($method !== 'POST') {
        error_response(405, 'Method not allowed. Use POST.');
    }
    if ($plan === 'free') {
        error_response(402, 'Bulk endpoint requires Pro or Premium plan.');
    }
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!$input || empty($input['emails']) || !is_array($input['emails']) || array_values($input['emails']) !== $input['emails']) {
        error_response(400, 'Invalid request body. Provide {"emails": ["email1@example.com", ...]}');
    }
    respond(200, [
        'job_id' => 'bulk_' . str_repeat('a', 32),
        'total' => count($input['emails']),
        'job_status' => 'pending',
        'estimated_seconds' => (int) ceil(count($input['emails']) / 10),
        'poll_url' => '/api/v1/bulk/bulk_' . str_repeat('a', 32),
        '_received' => $received + ['body' => $input],
    ]);
}

if (preg_match('#^/bulk/(.+)$#', $route, $m)) {
    $jobId = rawurldecode($m[1]);
    if (!preg_match('/^bulk_[a-f0-9]{32}$/', $jobId)) {
        error_response(400, 'Invalid job_id format.');
    }
    if ($jobId === 'bulk_' . str_repeat('a', 32)) {
        $results = [];
        foreach (['jane@gmail.com', 'test@mailinator.com'] as $email) {
            $verdict = verdict_for(substr($email, strpos($email, '@') + 1));
            $results[] = ['email' => $email, 'valid_syntax' => true] + $verdict + ['role_account' => false];
        }
        $results[] = ['email' => 'jane@@example', 'valid_syntax' => false, 'is_legit' => false, 'verdict' => 'invalid',
            'reason' => 'Not a valid email address format.', 'flags' => ['invalid_syntax'], 'disposable' => null, 'score' => 0.0];
        respond(200, ['job_id' => $jobId, 'job_status' => 'completed', 'total' => 3, 'processed' => 3, 'results' => $results]);
    }
    if ($jobId === 'bulk_' . str_repeat('b', 32)) {
        respond(200, ['job_id' => $jobId, 'job_status' => 'processing', 'total' => 3, 'processed' => 1]);
    }
    error_response(404, 'Job not found.');
}

if ($route === '/account') {
    respond(200, [
        'plan' => $plan,
        'requests_today' => 50,
        'requests_month' => 350,
        'daily_limit' => 100,
        'monthly_limit' => 1000,
        'rate_limit_per_second' => 1,
        'credits_remaining' => 50,
    ]);
}

error_response(404, 'Not found.');
