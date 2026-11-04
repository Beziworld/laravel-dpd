<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

/**
 * DPD Pickup point from MyPudo. Pass $id as Package::$pickupPoint.
 */
final readonly class PickupPoint
{
    /**
     * @param array<int, list<array{from: string, to: string}>> $openingHours Keyed by day (1 = Monday).
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $type,
        public ?string $address,
        public ?string $postalCode,
        public ?string $city,
        public ?float $latitude,
        public ?float $longitude,
        public bool $active,
        public ?string $locationHint,
        public array $openingHours = [],
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $hours = [];

        foreach (is_array($data['openingHoursItems'] ?? null) ? $data['openingHoursItems'] : [] as $item) {
            if (is_array($item) && is_numeric($item['dayId'] ?? null) && is_string($item['startTm'] ?? null) && is_string($item['endTm'] ?? null)) {
                $hours[(int) $item['dayId']][] = ['from' => $item['startTm'], 'to' => $item['endTm']];
            }
        }

        $address = trim(implode(' ', array_filter([$string('address1'), $string('address2'), $string('address3')], static fn(?string $part): bool => $part !== null)));

        return new self(
            id: $string('pudoId') ?? '',
            name: $string('name'),
            type: $string('pudoType'),
            address: $address !== '' ? $address : null,
            postalCode: $string('zipCode') ?? $string('zipcode'),
            city: $string('city'),
            latitude: is_numeric($data['latitude'] ?? null) ? (float) $data['latitude'] : null,
            longitude: is_numeric($data['longitude'] ?? null) ? (float) $data['longitude'] : null,
            active: ($data['active'] ?? true) !== false,
            locationHint: $string('locationHint'),
            openingHours: $hours,
            raw: $data,
        );
    }
}
