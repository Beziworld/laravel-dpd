<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

/**
 * Package (one or more parcels to one receiver) for generatePackagesNumbers.
 *
 * $services takes the raw DPD services, for example
 * ['B2C' => ['VALUE' => '10:00-13:00'], 'ROD' => []]. Delivery to a DPD
 * Pickup point is set with $pickupPoint (service DPD_PICKUP).
 * Put order or invoice numbers in $ref1..$ref3 and keep $reference for a
 * technical unique key.
 */
final readonly class Package
{
    /**
     * @param list<Parcel> $parcels
     * @param array<string, array<string, string>> $services
     */
    public function __construct(
        public Address $receiver,
        public array $parcels,
        public ?Address $sender = null,
        public ?string $reference = null,
        public ?string $ref1 = null,
        public ?string $ref2 = null,
        public ?string $ref3 = null,
        public ?float $codAmount = null,
        public string $codCurrency = 'PLN',
        public ?float $declaredValue = null,
        public ?string $pickupPoint = null,
        public array $services = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(Address $defaultSender, int $payerFid): array
    {
        $services = $this->services;

        if ($this->codAmount !== null) {
            $services['COD'] = ['AMOUNT' => number_format($this->codAmount, 2, '.', ''), 'CURRENCY' => $this->codCurrency];
        }

        if ($this->declaredValue !== null) {
            $services['DECLARED_VALUE'] = ['AMOUNT' => number_format($this->declaredValue, 2, '.', ''), 'CURRENCY' => 'PLN'];
        }

        if ($this->pickupPoint !== null) {
            $services['DPD_PICKUP'] = ['PUDO' => $this->pickupPoint];
        }

        $serviceList = [];

        foreach ($services as $code => $attributes) {
            $service = ['code' => $code];

            if ($attributes !== []) {
                $service['attributes'] = array_map(
                    static fn(string $name, string $value): array => ['code' => $name, 'value' => $value],
                    array_keys($attributes),
                    array_values($attributes),
                );
            }

            $serviceList[] = $service;
        }

        return array_filter([
            'reference' => $this->reference,
            'receiver' => $this->receiver->toArray(),
            'sender' => ($this->sender ?? $defaultSender)->toArray(),
            'payerFID' => $payerFid,
            'ref1' => $this->ref1,
            'ref2' => $this->ref2,
            'ref3' => $this->ref3,
            'services' => $serviceList !== [] ? $serviceList : null,
            'parcels' => array_map(static fn(Parcel $parcel): array => $parcel->toArray(), $this->parcels),
        ], static fn(mixed $value): bool => $value !== null);
    }
}
