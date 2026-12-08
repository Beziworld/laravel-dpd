<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Events;

use Beziworld\Dpd\Data\TrackingEvent;

/**
 * Dispatched by "dpd:track" when the latest tracking event of a waybill has a new business code.
 *
 * The first sighting of a waybill is dispatched as well, with a null previous status.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
    ) {}

    public function status(): string
    {
        return $this->event->code;
    }

    public function isDelivered(): bool
    {
        return $this->event->isDelivered();
    }
}
