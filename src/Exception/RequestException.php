<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Exception;

use Throwable;

/**
 * Thrown when an HTTP transport or unexpected HTTP status error occurs.
 */
class RequestException extends \RuntimeException implements CheckHostException
{
    public function __construct(
        string $message,
        private readonly ?int $statusCode = null,
        private readonly ?string $responseBody = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }
}
