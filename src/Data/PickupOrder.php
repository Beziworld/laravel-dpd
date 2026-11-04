<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

/**
 * Courier pickup order; keep both values to cancel or update it.
 */
final readonly class PickupOrder
{
    public function __construct(
        public string $orderNumber,
        public string $checkSum,
    ) {}
}
