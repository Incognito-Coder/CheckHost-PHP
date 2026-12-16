<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Exception;

use Throwable;

/**
 * Thrown when Check-Host returns malformed JSON or an unexpected payload shape.
 */
class InvalidResponseException extends \RuntimeException implements CheckHostException
{
    public function __construct(
        string $message,
        private readonly string $responseBody = '',
        private readonly ?int $statusCode = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }
}
