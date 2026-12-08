# Laravel DPD

[![tests](https://github.com/beziworld/laravel-dpd/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-dpd/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-dpd.svg)](https://packagist.org/packages/beziworld/laravel-dpd)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-dpd.svg)](LICENSE.md)

Klient [DPD Polska](https://www.dpd.com/pl/) dla Laravela:

- nadawanie przesyłek przez DPDServices REST, z pobraniem, wartością deklarowaną, dostawą do DPD Pickup i dowolną usługą DPD
- etykiety (PDF, ZPL, EPL; A4 lub drukarka etykiet) i protokoły przekazania
- okna odbioru, zamawianie i anulowanie kuriera; weryfikacja kodu pocztowego
- śledzenie przez DPD InfoServices (SOAP, bez `ext-soap`)
- punkty DPD Pickup z MyPudo

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-dpd
php artisan vendor:publish --tag=dpd-config   # opcjonalnie
```

```dotenv
DPD_LOGIN=...                  # dane DPDServices konfigurowane przez DPD
DPD_PASSWORD=...
DPD_MASTER_FID=...
DPD_PAYER_FID=                 # numkat; pusty = master FID
DPD_SANDBOX=false              # true = dpdservicesdemo.dpd.com.pl (test / thetu4Ee / 1495)

DPD_SENDER_COMPANY="ACME Sp. z o.o."
DPD_SENDER_NAME="Jan Nowak"
DPD_SENDER_ADDRESS="ul. Prosta 1"
DPD_SENDER_CITY=Warszawa
DPD_SENDER_POSTAL_CODE=00-001
DPD_SENDER_PHONE=500600700

DPD_TRACKING_LOGIN=...         # InfoServices: osobne dane i kanał
DPD_TRACKING_PASSWORD=...
DPD_TRACKING_CHANNEL=...
DPD_PUDO_KEY=...               # klucz MyPudo od opiekuna w DPD
```

## Nadanie przesyłki

```php
use Beziworld\Dpd\Data\Address;
use Beziworld\Dpd\Data\Package;
use Beziworld\Dpd\Data\Parcel;
use Beziworld\Dpd\Facades\Dpd;

$package = Dpd::createPackage(new Package(
    receiver: new Address('ul. Długa 5/3', 'Kraków', '30-001', name: 'Anna Kowalska', phone: '600700800', email: 'anna@example.com'),
    parcels: [new Parcel(weight: 2.5, sizeX: 30, sizeY: 20, sizeZ: 10, content: 'Książki')],
    ref1: 'ZAMOWIENIE-1',          // numer zamówienia lub faktury, drukowany na etykiecie
    codAmount: 149.99,
    services: ['B2C' => ['VALUE' => '10:00-13:00']],   // dowolna usługa DPD z atrybutami
));

$package->waybills;               // ['0000899447393Q']

$pdf = Dpd::labels($package->waybills);              // domyślnie PDF na drukarkę etykiet
$protocol = Dpd::protocol($package->waybills);       // protokół przekazania dla kuriera
```

Dostawę do punktu DPD Pickup ustawisz przez `pickupPoint: 'PL11523'`. `createPackages()` wysyła wiele paczek w jednej
sesji; z polityką `IGNORE_ERRORS` poprawne paczki są rejestrowane, a każda `GeneratedPackage` ma własne `errors`.

## Kurier, śledzenie i punkty

```php
Dpd::courierAvailability('00-001');   // [['offset' => 360, 'range' => '09:00-17:00'], ...]
$order = Dpd::orderPickup('2026-11-05', '10:00', '15:00', parcelCount: 2, totalWeight: 5, maxWeight: 3);
Dpd::cancelPickup($order);            // zachowaj $order->orderNumber i $order->checkSum

foreach (Dpd::tracking('0000899447393Q') as $event) {
    $event->code;          // sześciocyfrowy kod zdarzenia, np. 190101 doręczona
    $event->description;
    $event->occurredAt;
    $event->isDelivered();
}

Dpd::pickupPoints('Warszawa', '01-390');           // list<PickupPoint>
Dpd::pickupPointsNear(52.2277, 20.9894, 500);      // w promieniu 500 m
Dpd::pickupPoint('PL11523');
```

## Śledzenie statusów

DPD nie wysyła webhooków ze statusami, więc `dpd:track` odpytuje InfoServices i wysyła event `ShipmentStatusChanged`,
gdy ostatnie zdarzenie listu przewozowego ma nowy kod (pierwsze sprawdzenie numeru też wysyła event). Ostatnio
widziany kod jest trzymany w cache (`DPD_TRACKING_CACHE_STORE`, `DPD_TRACKING_TTL` w sekundach, domyślnie 30 dni).
Błąd jednego numeru jest raportowany, a pozostałe są sprawdzane dalej; komenda kończy się wtedy kodem błędu.

```bash
php artisan dpd:track 0000899447393Q 0000899447394Q
```

Bez argumentów komenda śledzi numery zwrócone przez resolver ustawiony w `dpd.tracking.resolver` (klasa wywoływalna
rozwiązywana z kontenera):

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
```

## Testy w aplikacji

`Dpd::fake()` podmienia odpowiedzi DPDServices, InfoServices i MyPudo na przygotowane, więc w testach działa
prawdziwy klient i obiekty danych, bez połączenia z siecią. Asercje widzą tylko zapytania wysłane do DPD.

```php
use Beziworld\Dpd\Facades\Dpd;

Dpd::fake();                                                        // list 0000899447393Q, etykiety, doręczenie
Dpd::fake(['/public/routing/v1/postalCode*' => ['status' => 'POSTAL_CODE_NOT_FOUND']]);  // nadpisanie endpointu

Dpd::assertShipmentCreated(fn (array $body) => $body['packages'][0]['reference'] === 'ORDER-1001');
Dpd::assertLabelRequested('0000899447393Q');
Dpd::assertPickupOrdered();
Dpd::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx śledzenia, wyszukiwania punktów, kodów pocztowych i okien odbioru
  oraz pobierania etykiet są ponawiane z rosnącym opóźnieniem (`DPD_RETRY_ATTEMPTS=3`, `DPD_RETRY_SLEEP=200` ms,
  `1` wyłącza). Błędy SOAP (Fault) są odpowiedzią usługi i nie są ponawiane. Rejestracja paczek, generowanie
  protokołów oraz zamawianie i anulowanie kuriera nigdy nie są ponawiane, bo DPD nie ma klucza idempotencji
  i ponowienie mogłoby utworzyć duplikat.
- **Logi:** `DPD_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego zapytania.
  Treść, nagłówki i dane dostępowe (także klucz MyPudo) nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan dpd:ping` weryfikuje dane DPDServices zapytaniem o kod pocztowy, tylko do
  odczytu.
- **About:** `php artisan about` pokazuje środowisko, obecność danych dostępowych, resolver śledzenia i kanał logów.

## Błędy

| Wyjątek | Kiedy |
|---|---|
| `ApiException` | DPD odrzucił żądanie: `status()` (np. `INCORRECT_DATA`), błędy pól `errors()`, `httpStatus()`, `traceId()` dla wsparcia DPD |
| `InvalidConfiguration` | brak danych dostępowych, nadawcy, kanału śledzenia lub klucza MyPudo |

Nadawanie przesyłek nigdy nie jest automatycznie ponawiane. DPD nie udostępnia API do anulowania zarejestrowanej
przesyłki; niewykorzystanych listów przewozowych po prostu nie przekazuje się kurierowi.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji wysyłek dla swojego sklepu? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z DPD.
