<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

/**
 * Package registered by generatePackagesNumbers, with the waybill of each parcel.
 */
final readonly class GeneratedPackage
{
    /**
     * @param list<string> $waybills
     * @param list<string> $errors
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $status,
        public ?string $reference,
        public array $waybills,
        public array $errors,
        public ?int $sessionId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data, ?int $sessionId = null): self
    {
        $waybills = [];
        $errors = self::errors($data['validationInfo'] ?? null);

        foreach (is_array($data['parcels'] ?? null) ? $data['parcels'] : [] as $parcel) {
            if (! is_array($parcel)) {
                continue;
            }

            if (is_scalar($parcel['waybill'] ?? null) && (string) $parcel['waybill'] !== '') {
                $waybills[] = (string) $parcel['waybill'];
            }

            array_push($errors, ...self::errors($parcel['validationInfo'] ?? null));
        }

        return new self(
            status: is_string($data['status'] ?? null) ? $data['status'] : 'UNKNOWN',
            reference: is_scalar($data['reference'] ?? null) ? (string) $data['reference'] : null,
            waybills: $waybills,
            errors: $errors,
            sessionId: $sessionId,
            raw: $data,
        );
    }

    public function isSuccessful(): bool
    {
        return $this->status === 'OK' && $this->waybills !== [];
    }

    /**
     * @return list<string>
     */
    private static function errors(mixed $info): array
    {
        $errors = [];

        foreach (is_array($info) ? $info : [] as $item) {
            if (is_array($item)) {
                $code = $item['errorCode'] ?? $item['ErrorCode'] ?? null;
                $text = $item['info'] ?? $item['Info'] ?? null;
                $errors[] = trim((is_scalar($code) ? $code . ': ' : '') . (is_scalar($text) ? (string) $text : ''), ': ');
            }
        }

        return $errors;
    }
}
