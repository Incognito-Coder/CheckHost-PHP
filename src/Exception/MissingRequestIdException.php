<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Exception;

/**
 * Thrown when results are requested without an explicit or stored request ID.
 */
class MissingRequestIdException extends \RuntimeException implements CheckHostException
{
}
