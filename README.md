# Laravel DPD

[![tests](https://github.com/beziworld/laravel-dpd/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-dpd/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-dpd.svg)](https://packagist.org/packages/beziworld/laravel-dpd)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-dpd.svg)](LICENSE.md)

[DPD Polska](https://www.dpd.com/pl/) client for Laravel:

- shipments through the DPDServices REST API, with COD, declared value, DPD Pickup delivery and any DPD service
- labels (PDF, ZPL, EPL; A4 or label printer) and handover protocols
- courier pickup windows, ordering and cancellation; postal code routing check
- tracking through DPD InfoServices (SOAP, without `ext-soap`)
- DPD Pickup points from MyPudo

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-dpd
php artisan vendor:publish --tag=dpd-config   # optional
```

```dotenv
DPD_LOGIN=...                  # DPDServices credentials configured by DPD
DPD_PASSWORD=...
DPD_MASTER_FID=...
DPD_PAYER_FID=                 # numkat; the master FID when empty
DPD_SANDBOX=false              # true = dpdservicesdemo.dpd.com.pl (test / thetu4Ee / 1495)

DPD_SENDER_COMPANY="ACME Sp. z o.o."
DPD_SENDER_NAME="Jan Nowak"
DPD_SENDER_ADDRESS="ul. Prosta 1"
DPD_SENDER_CITY=Warszawa
DPD_SENDER_POSTAL_CODE=00-001
DPD_SENDER_PHONE=500600700

DPD_TRACKING_LOGIN=...         # InfoServices: separate credentials and channel
DPD_TRACKING_PASSWORD=...
DPD_TRACKING_CHANNEL=...
DPD_PUDO_KEY=...               # MyPudo key from your DPD account manager
```

## Send a package

```php
use Beziworld\Dpd\Data\Address;
use Beziworld\Dpd\Data\Package;
use Beziworld\Dpd\Data\Parcel;
use Beziworld\Dpd\Facades\Dpd;

$package = Dpd::createPackage(new Package(
    receiver: new Address('ul. Długa 5/3', 'Kraków', '30-001', name: 'Anna Kowalska', phone: '600700800', email: 'anna@example.com'),
    parcels: [new Parcel(weight: 2.5, sizeX: 30, sizeY: 20, sizeZ: 10, content: 'Books')],
    ref1: 'ORDER-1',               // your order or invoice number, printed on the label
    codAmount: 149.99,
    services: ['B2C' => ['VALUE' => '10:00-13:00']],   // any DPD service with its attributes
));

$package->waybills;               // ['0000899447393Q']

$pdf = Dpd::labels($package->waybills);              // PDF for a label printer by default
$protocol = Dpd::protocol($package->waybills);       // handover protocol for the courier
```

Deliver to a DPD Pickup point with `pickupPoint: 'PL11523'`. `createPackages()` sends many packages in one session;
with the `IGNORE_ERRORS` policy the valid ones are registered and each `GeneratedPackage` carries its own `errors`.

## Courier, tracking and points

```php
Dpd::courierAvailability('00-001');   // [['offset' => 360, 'range' => '09:00-17:00'], ...]
$order = Dpd::orderPickup('2026-11-05', '10:00', '15:00', parcelCount: 2, totalWeight: 5, maxWeight: 3);
Dpd::cancelPickup($order);            // keep $order->orderNumber and $order->checkSum

foreach (Dpd::tracking('0000899447393Q') as $event) {
    $event->code;          // six-digit business code, e.g. 190101 delivered
    $event->description;
    $event->occurredAt;
    $event->isDelivered();
}

Dpd::pickupPoints('Warszawa', '01-390');           // list<PickupPoint>
Dpd::pickupPointsNear(52.2277, 20.9894, 500);      // within 500 m
Dpd::pickupPoint('PL11523');
```

## Status tracking

DPD has no status webhook, so `dpd:track` polls InfoServices and dispatches `ShipmentStatusChanged` whenever the
latest event of a waybill has a new business code (the first check of a waybill dispatches too). The last seen code
is kept in the cache (`DPD_TRACKING_CACHE_STORE`, `DPD_TRACKING_TTL` seconds, 30 days by default). An error for one
waybill is reported and the others are still checked; the command then exits with a failure code.

```bash
php artisan dpd:track 0000899447393Q 0000899447394Q
```

Without arguments the command tracks the waybills returned by a resolver configured in `dpd.tracking.resolver`
(an invokable class resolved from the container):

```php
// config/dpd.php: 'tracking' => [..., 'resolver' => App\Shipping\UndeliveredDpdWaybills::class],
final class UndeliveredDpdWaybills
{
    public function __invoke(): iterable
    {
        return Order::query()->whereNotNull('dpd_waybill')->whereNull('delivered_at')
            ->where('shipped_at', '>=', now()->subDays(30))->pluck('dpd_waybill');
    }
}

// routes/console.php
Schedule::command('dpd:track')->everyThirtyMinutes()->withoutOverlapping();

// a listener
Event::listen(function (Beziworld\Dpd\Events\ShipmentStatusChanged $event) {
    if ($event->isDelivered()) {
        Order::where('dpd_waybill', $event->trackingNumber)->update(['delivered_at' => $event->event->occurredAt]);
    }
});
```

## Testing your application

`Dpd::fake()` replaces DPDServices, InfoServices and MyPudo responses with canned ones, so the real client and data
objects run in your tests without network access. Assertions see only requests sent to DPD.

```php
use Beziworld\Dpd\Facades\Dpd;

Dpd::fake();                                                        // waybill 0000899447393Q, labels, delivered event
Dpd::fake(['/public/routing/v1/postalCode*' => ['status' => 'POSTAL_CODE_NOT_FOUND']]);  // override any endpoint
Dpd::fake(['tracking' => $soapEnvelope]);                          // InfoServices answer as a SOAP string

$this->post('/orders/1001/ship');

Dpd::assertShipmentCreated(fn (array $body) => $body['packages'][0]['reference'] === 'ORDER-1001');
Dpd::assertLabelRequested('0000899447393Q');
Dpd::assertPickupOrdered();
Dpd::assertSentCount(2);
Dpd::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of tracking, pickup point, postal code and pickup window
  lookups and of label downloads are retried with an exponential delay (`DPD_RETRY_ATTEMPTS=3`,
  `DPD_RETRY_SLEEP=200` ms, `1` disables it). SOAP faults are answers, not transient failures, and are not repeated.
  Registering packages, generating protocols and ordering or cancelling pickups are never retried, because DPD has
  no idempotency key and a retry could create a duplicate.
- **Logging:** set `DPD_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of every
  request. Bodies, headers and credentials (including the MyPudo key) are never logged.
- **Health check:** `php artisan dpd:ping` verifies the DPDServices credentials with a read-only postal code lookup.
- **About:** `php artisan about` shows the environment, which credentials are set, the tracking resolver and the log
  channel.

## Errors

| Exception | When |
|---|---|
| `ApiException` | DPD rejected the request: `status()` (e.g. `INCORRECT_DATA`), field `errors()`, `httpStatus()`, `traceId()` for DPD support |
| `InvalidConfiguration` | missing credentials, sender, tracking channel or MyPudo key |

Shipment registration is never retried automatically. DPD offers no API to cancel a registered shipment; unused
waybills are simply not handed over.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-dpd/issues)

Need a shipping integration for your shop? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-dhl-parcel](https://github.com/beziworld/laravel-dhl-parcel) ·
[laravel-orlen-paczka](https://github.com/beziworld/laravel-orlen-paczka) ·
[laravel-furgonetka](https://github.com/beziworld/laravel-furgonetka) ·
[laravel-apaczka](https://github.com/beziworld/laravel-apaczka)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with DPD.
