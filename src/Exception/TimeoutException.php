<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * No answer within the timeout (3 seconds by default).
 */
class TimeoutException extends TempMailCheckException
{
}
