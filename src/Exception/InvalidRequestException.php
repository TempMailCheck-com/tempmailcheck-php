<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * The API rejected the request: HTTP 400 (missing parameter or bad body), 404 (bulk job not found),
 * 405, or 422 from an endpoint that has no verdict for it. An invalid email from check() is not an
 * error: it comes back as a result with the "invalid" verdict.
 */
class InvalidRequestException extends TempMailCheckException
{
}
