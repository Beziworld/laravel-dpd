<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Exceptions;

use Throwable;

/**
 * Raised when DPD rejects a request or cannot be reached.
 *
 * status() returns the DPD status (for example INCORRECT_DATA,
 * DISALLOWED_FID or POSTAL_CODE_NOT_FOUND) and errors() the field level
 * messages; traceId() identifies the request for DPD support.
 */
final class ApiException extends DpdException
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        string $message,
        private readonly ?string $status = null,
        private readonly array $errors = [],
        private readonly ?int $httpStatus = null,
        private readonly ?string $traceId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * @param list<string> $errors
     */
    public static function rejected(string $operation, string $status, array $errors = [], ?int $httpStatus = null, ?string $traceId = null): self
    {
        return new self(
            sprintf('DPD %s failed with status %s%s', $operation, $status, $errors !== [] ? ': ' . implode('; ', $errors) : '.'),
            $status,
            $errors,
            $httpStatus,
            $traceId,
        );
    }

    public static function transport(string $service, Throwable $previous): self
    {
        return new self(sprintf('Could not connect to DPD %s: %s', $service, $previous->getMessage()), previous: $previous);
    }

    public function status(): ?string
    {
        return $this->status;
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    public function traceId(): ?string
    {
        return $this->traceId;
    }
}
