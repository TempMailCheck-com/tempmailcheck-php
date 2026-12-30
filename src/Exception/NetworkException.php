<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * The API could not be reached: DNS failure, refused connection, TLS error and so on.
 */
class NetworkException extends TempMailCheckException
{
}
