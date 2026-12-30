<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * HTTP 5xx, or a response the client could not understand (not JSON, missing fields,
 * an unexpected status).
 */
class ServerException extends TempMailCheckException
{
}
