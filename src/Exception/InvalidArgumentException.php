<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Exception;

/**
 * Thrown when an invalid argument or option is passed to the CheckHost client.
 */
class InvalidArgumentException extends \InvalidArgumentException implements CheckHostException
{
}
