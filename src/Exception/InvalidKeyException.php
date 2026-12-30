<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * HTTP 401: the API key is missing or wrong. Also thrown, without a request, when no key is configured.
 */
class InvalidKeyException extends TempMailCheckException
{
}
