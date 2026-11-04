<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Exceptions;

/**
 * Raised when the package configuration is incomplete.
 */
final class InvalidConfiguration extends DpdException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('DPD "%s" is not configured. Set %s in the environment.', $key, $env));
    }
}
