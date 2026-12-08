<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Facades;

use Beziworld\Dpd\DpdClient;
use Beziworld\Dpd\Testing\DpdFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Dpd\Data\GeneratedPackage createPackage(\Beziworld\Dpd\Data\Package $package)
 * @method static list<\Beziworld\Dpd\Data\GeneratedPackage> createPackages(list<\Beziworld\Dpd\Data\Package> $packages, string $policy = 'STOP_ON_FIRST_ERROR')
 * @method static string labels(list<string> $waybills, string $sessionType = 'DOMESTIC', ?string $format = null, ?string $page = null, ?string $type = null)
 * @method static string protocol(list<string> $waybills, string $sessionType = 'DOMESTIC', ?string $format = null, ?\Beziworld\Dpd\Data\Address $sender = null)
 * @method static list<array{offset: int, range: string}> courierAvailability(string $postalCode, string $countryCode = 'PL')
 * @method static \Beziworld\Dpd\Data\PickupOrder orderPickup(\DateTimeInterface|string $date, string $from, string $to, int $parcelCount, float $totalWeight, float $maxWeight, float $maxDepth = 60, float $maxWidth = 40, float $maxHeight = 40, ?\Beziworld\Dpd\Data\Address $sender = null, string $orderType = 'DOMESTIC', int $documentCount = 0)
 * @method static void cancelPickup(\Beziworld\Dpd\Data\PickupOrder $order)
 * @method static bool postalCodeExists(string $postalCode, string $countryCode = 'PL')
 * @method static list<\Beziworld\Dpd\Data\TrackingEvent> tracking(string $waybill, bool $onlyLast = false)
 * @method static list<\Beziworld\Dpd\Data\PickupPoint> pickupPoints(string $city, string $postalCode, ?string $address = null, string $countryCode = 'POL')
 * @method static list<\Beziworld\Dpd\Data\PickupPoint> pickupPointsNear(float $latitude, float $longitude, ?int $maxDistance = null)
 * @method static ?\Beziworld\Dpd\Data\PickupPoint pickupPoint(string $id)
 * @method static \Beziworld\Dpd\DpdConfig config()
 *
 * @see DpdClient
 */
final class Dpd extends Facade
{
    /**
     * Replaces DPD HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see DpdFake::fake().
     */
    public static function fake(array $responses = []): DpdFake
    {
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertLabelRequested(?string $waybill = null): void
    {
        self::testDouble()->assertLabelRequested($waybill);
    }

    public static function assertPickupOrdered(): void
    {
        self::testDouble()->assertPickupOrdered();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return DpdClient::class;
    }

    private static function testDouble(): DpdFake
    {
        return new DpdFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
