<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

/**
 * Parcel: weight in kilograms, dimensions in centimetres.
 */
final readonly class Parcel
{
    public function __construct(
        public float $weight,
        public ?float $sizeX = null,
        public ?float $sizeY = null,
        public ?float $sizeZ = null,
        public ?string $content = null,
        public ?string $reference = null,
        public ?string $customerData1 = null,
    ) {}

    /**
     * @return array<string, float|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'reference' => $this->reference,
            'weight' => $this->weight,
            'sizeX' => $this->sizeX,
            'sizeY' => $this->sizeY,
            'sizeZ' => $this->sizeZ,
            'content' => $this->content,
            'customerData1' => $this->customerData1,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
