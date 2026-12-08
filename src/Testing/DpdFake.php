<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Testing;

use Beziworld\Dpd\DpdConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the DPD client.
 *
 * It works at the HTTP layer: it registers canned DPDServices, InfoServices
 * (SOAP) and MyPudo responses on the application's HTTP client factory, so
 * the real client and its data objects run unchanged while no request leaves
 * the test. Assertions inspect only the requests sent to the DPD hosts.
 */
final class DpdFake
{
    public const string WAYBILL = '0000899447393Q';

    private const string DEMO_URL = 'https://dpdservicesdemo.dpd.com.pl';

    private const string PRODUCTION_URL = 'https://dpdservices.dpd.com.pl';

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|string|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by a DPDServices path pattern such as "/public/shipment/v1/generatePackagesNumbers",
     *        "tracking" for the InfoServices SOAP endpoint or a MyPudo path such as "pudo/details*". An array becomes
     *        a JSON response and a string a SOAP response, both with HTTP 200. Overrides are matched before the defaults.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            $response = match (true) {
                is_array($response) => HttpFactory::response($response),
                is_string($response) => HttpFactory::response($response, 200, ['Content-Type' => 'text/xml; charset=utf-8']),
                default => $response,
            };

            foreach (self::urls($path) as $url) {
                $stubs[$url] = $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one DPD request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching DPD request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected DPD request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d DPD requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that packages were registered, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => str_ends_with(self::path($request), '/generatePackagesNumbers')
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that labels were generated, optionally including the given waybill.
     */
    public function assertLabelRequested(?string $waybill = null): void
    {
        $this->assertSent(static fn(Request $request): bool => str_ends_with(self::path($request), '/generateSpedLabels')
            && ($waybill === null || str_contains($request->body(), '"waybill":"' . $waybill . '"')));
    }

    /**
     * Asserts that a courier pickup was ordered.
     */
    public function assertPickupOrdered(): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), '/packagesPickupCall'));
    }

    /**
     * Requests sent to DPD, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), [self::DEMO_URL, self::PRODUCTION_URL, DpdConfig::INFO_ENDPOINT, DpdConfig::PUDO_URL]);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * @return list<string>
     */
    private static function urls(string $path): array
    {
        if ($path === 'tracking') {
            return [DpdConfig::INFO_ENDPOINT];
        }

        if (str_starts_with($path, 'pudo/')) {
            return [DpdConfig::PUDO_URL . $path];
        }

        return [self::DEMO_URL . '/' . ltrim($path, '/'), self::PRODUCTION_URL . '/' . ltrim($path, '/')];
    }

    /**
     * @return array<string, array<array-key, mixed>|string|PromiseInterface|(Closure(Request): mixed)>
     */
    private static function defaults(): array
    {
        $point = [
            'active' => true,
            'pudoId' => 'PL14951',
            'pudoType' => '100',
            'name' => 'KF SYSTEM',
            'address1' => 'Nadbystrzycka 6/3',
            'zipCode' => '20618',
            'city' => 'Lublin',
            'country' => 'POL',
            'longitude' => '22.55204',
            'latitude' => '51.23855',
            'openingHoursItems' => [['dayId' => 1, 'startTm' => '09:00', 'endTm' => '18:00']],
        ];

        return [
            '/public/shipment/v1/generatePackagesNumbers' => [
                'status' => 'OK',
                'sessionId' => 1001,
                'packages' => [['status' => 'OK', 'packageId' => 2001, 'reference' => 'PKG-1', 'parcels' => [['status' => 'OK', 'parcelId' => 3001, 'reference' => 'P-1', 'waybill' => self::WAYBILL]]]],
                'traceId' => 'fake',
            ],
            '/public/shipment/v1/generateSpedLabels' => ['status' => 'OK', 'documentData' => base64_encode("%PDF-1.4\n% fake DPD label\n"), 'documentId' => 'D1', 'traceId' => 'fake'],
            '/public/shipment/v1/generateProtocol' => ['status' => 'OK', 'documentData' => base64_encode("%PDF-1.4\n% fake DPD protocol\n"), 'documentId' => 'D2', 'traceId' => 'fake'],
            '/public/courierorder/v1/courierOrderAvailability*' => ['status' => 'OK', 'ranges' => [['offset' => 360, 'range' => '09:00-17:00']], 'traceId' => 'fake'],
            '/public/courierorder/v1/packagesPickupCall*' => static fn(Request $request): PromiseInterface => $request->method() === 'DELETE'
                ? HttpFactory::response(['status' => ['status' => 'OK'], 'traceId' => 'fake'])
                : HttpFactory::response(['checkSum' => '38900418', 'orderNumber' => '20261104800120', 'status' => ['status' => 'OK'], 'traceId' => 'fake']),
            '/public/routing/v1/postalCode*' => ['status' => 'OK', 'traceId' => 'fake'],
            'tracking' => '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body>'
                . '<ns2:getEventsForWaybillV1Response xmlns:ns2="http://events.dpdinfoservices.dpd.com.pl/"><return><confirmId>1</confirmId>'
                . '<eventsList><businessCode>190101</businessCode><country>PL</country><depot>1301</depot><depotName>Warszawa</depotName>'
                . '<description>Przesyłka doręczona do odbiorcy</description><eventTime>2026-11-05 12:30:00</eventTime><waybill>' . self::WAYBILL . '</waybill></eventsList>'
                . '</return></ns2:getEventsForWaybillV1Response></S:Body></S:Envelope>',
            'pudo/details*' => ['requestID' => 'fake', 'pudoItems' => [$point]],
            'pudo/list/*' => ['requestID' => 'fake', 'pudoItems' => [$point]],
        ];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
