<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Exception;

use Throwable;

/**
 * Thrown when the Check-Host API rejects a request (e.g. invalid_url, limit_exceeded, not_found).
 */
class ApiException extends \RuntimeException implements CheckHostException
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        string $message,
        private readonly string $apiError,
        private readonly array $payload = [],
        private readonly int $statusCode = 200,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function getApiError(): string
    {
        return $this->apiError;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
