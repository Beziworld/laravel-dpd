<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Facades;

use Beziworld\Dpd\DpdClient;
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
    protected static function getFacadeAccessor(): string
    {
        return DpdClient::class;
    }
}
