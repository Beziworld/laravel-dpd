<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Data;

/**
 * Sender or receiver address. Postal codes are sent without the dash.
 */
final readonly class Address
{
    public function __construct(
        public string $address,
        public string $city,
        public string $postalCode,
        public ?string $company = null,
        public ?string $name = null,
        public string $countryCode = 'PL',
        public ?string $phone = null,
        public ?string $email = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'company' => $this->company,
            'name' => $this->name,
            'address' => mb_substr($this->address, 0, 100),
            'city' => mb_substr($this->city, 0, 50),
            'countryCode' => strtoupper($this->countryCode),
            'postalCode' => self::postalCode($this->postalCode),
            'phone' => $this->phone,
            'email' => $this->email,
        ], static fn(?string $value): bool => $value !== null && $value !== '');
    }

    public static function postalCode(string $postalCode): string
    {
        return preg_replace('/[\s-]/', '', $postalCode) ?? $postalCode;
    }
}
