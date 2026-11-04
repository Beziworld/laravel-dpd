<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

use Carbon\CarbonImmutable;

/**
 * DPD InfoServices event with its six-digit business code.
 *
 * Selected codes: 030103 registered, 040101 collected by the courier,
 * 170101 out for delivery, 170501 sent to a Pickup point, 190101 delivered,
 * 190104 delivered with cash on delivery collected, 200201-200206 receiver
 * absent. Codes 230402, 230403 and 230408 change the waybill; the new
 * number is in $data.
 */
final readonly class TrackingEvent
{
    public const array DELIVERED = ['190101', '190102', '190104', '190202', '190203', '190204', '701901'];

    /**
     * @param array<string, string> $data Additional event data keyed by code.
     */
    public function __construct(
        public string $code,
        public ?string $description,
        public ?CarbonImmutable $occurredAt,
        public ?string $waybill,
        public ?string $depot,
        public ?string $country,
        public array $data = [],
    ) {}

    /**
     * @param array<array-key, mixed> $event
     * @param list<array<array-key, mixed>> $data
     */
    public static function fromArray(array $event, array $data = []): self
    {
        $string = static fn(string $key): ?string => is_scalar($event[$key] ?? null) && trim((string) $event[$key]) !== '' ? trim((string) $event[$key]) : null;
        $time = $string('eventTime');
        $values = [];

        foreach ($data as $item) {
            if (is_scalar($item['code'] ?? null) && is_scalar($item['value'] ?? null)) {
                $values[(string) $item['code']] = (string) $item['value'];
            }
        }

        return new self(
            code: $string('businessCode') ?? '',
            description: $string('description'),
            occurredAt: $time !== null ? CarbonImmutable::parse($time, 'Europe/Warsaw') : null,
            waybill: $string('waybill'),
            depot: $string('depotName') ?? $string('depot'),
            country: $string('country'),
            data: $values,
        );
    }

    public function isDelivered(): bool
    {
        return in_array($this->code, self::DELIVERED, true);
    }
}
