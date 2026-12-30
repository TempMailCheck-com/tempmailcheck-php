<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * HTTP 402: the daily or monthly limit is reached, a bulk batch needs more credits than are left,
 * or the endpoint needs a higher plan (bulk is Pro and Premium only).
 */
class LimitReachedException extends TempMailCheckException
{
}
