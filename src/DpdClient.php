<?php

declare(strict_types=1);

namespace Beziworld\Dpd;

use Beziworld\Dpd\Data\Address;
use Beziworld\Dpd\Data\GeneratedPackage;
use Beziworld\Dpd\Data\Package;
use Beziworld\Dpd\Data\PickupOrder;
use Beziworld\Dpd\Data\PickupPoint;
use Beziworld\Dpd\Data\TrackingEvent;
use Beziworld\Dpd\Exceptions\ApiException;
use Beziworld\Dpd\Exceptions\InvalidConfiguration;
use Beziworld\Dpd\Support\HttpLogger;
use Beziworld\Dpd\Support\Soap;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;

/**
 * DPD Polska client.
 *
 * Shipments, labels, protocols and courier pickups use the DPDServices REST
 * API (HTTP Basic plus the x-dpd-fid header); tracking uses the
 * InfoServices SOAP API; pickup points come from MyPudo.
 *
 * Transient failures (connection errors, HTTP 429 and 5xx) are retried only
 * for requests that are safe to repeat: tracking, pickup points, postal code
 * and pickup window lookups and labels of registered parcels. Registering
 * packages, generating protocols and ordering or cancelling courier pickups
 * have no idempotency key, so they are sent exactly once.
 */
final class DpdClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly DpdConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): DpdConfig
    {
        return $this->config;
    }

    /**
     * Registers one package and returns its waybills.
     *
     * @throws ApiException When DPD rejects the package.
     */
    public function createPackage(Package $package): GeneratedPackage
    {
        $generated = $this->createPackages([$package])[0] ?? null;

        if ($generated === null || ! $generated->isSuccessful()) {
            throw ApiException::rejected('generatePackagesNumbers', $generated->status ?? 'UNKNOWN', $generated->errors ?? []);
        }

        return $generated;
    }

    /**
     * Registers packages in one session.
     *
     * With IGNORE_ERRORS the valid packages are registered and the invalid
     * ones are returned with their errors; with STOP_ON_FIRST_ERROR or
     * ALL_OR_NOTHING a rejected session throws.
     *
     * @param list<Package> $packages
     * @param 'STOP_ON_FIRST_ERROR'|'IGNORE_ERRORS'|'ALL_OR_NOTHING' $policy
     * @return list<GeneratedPackage>
     */
    public function createPackages(array $packages, string $policy = 'STOP_ON_FIRST_ERROR'): array
    {
        $defaultSender = $this->config->sender;
        $body = [
            'generationPolicy' => $policy,
            'packages' => array_map(function (Package $package) use ($defaultSender): array {
                return $package->toArray($package->sender ?? $defaultSender ?? throw InvalidConfiguration::missing('sender', 'DPD_SENDER_*'), $this->config->payerFid);
            }, $packages),
        ];

        $data = $this->rest('generatePackagesNumbers', fn(): Response => $this->api()->post('/public/shipment/v1/generatePackagesNumbers', $body));
        $sessionId = is_numeric($data['sessionId'] ?? null) ? (int) $data['sessionId'] : null;
        $generated = [];

        foreach (is_array($data['packages'] ?? null) ? $data['packages'] : [] as $package) {
            if (is_array($package)) {
                $generated[] = GeneratedPackage::fromArray($package, $sessionId);
            }
        }

        $status = is_string($data['status'] ?? null) ? $data['status'] : 'UNKNOWN';

        if ($status !== 'OK' && $policy !== 'IGNORE_ERRORS') {
            throw ApiException::rejected('generatePackagesNumbers', $status, array_merge(...array_map(static fn(GeneratedPackage $package): array => $package->errors, $generated)), traceId: self::traceId($data));
        }

        return $generated;
    }

    /**
     * Labels of registered parcels, as one document.
     *
     * @param list<string> $waybills
     * @param 'DOMESTIC'|'INTERNATIONAL' $sessionType
     */
    public function labels(array $waybills, string $sessionType = 'DOMESTIC', ?string $format = null, ?string $page = null, ?string $type = null): string
    {
        $data = $this->rest('generateSpedLabels', fn(): Response => $this->api(retry: true)->post('/public/shipment/v1/generateSpedLabels', [
            'labelSearchParams' => [
                'policy' => 'STOP_ON_FIRST_ERROR',
                'session' => ['type' => $sessionType, 'packages' => [['parcels' => self::parcels($waybills)]]],
            ],
            'outputDocFormat' => $format ?? $this->config->labelFormat,
            'format' => $page ?? $this->config->labelPage,
            'outputType' => $type ?? $this->config->labelType,
        ]));

        return $this->document('generateSpedLabels', $data);
    }

    /**
     * Handover protocol for registered parcels, as one document; the pickup address defaults to the configured sender.
     *
     * @param list<string> $waybills
     */
    public function protocol(array $waybills, string $sessionType = 'DOMESTIC', ?string $format = null, ?Address $sender = null): string
    {
        $sender ??= $this->config->sender ?? throw InvalidConfiguration::missing('sender', 'DPD_SENDER_*');
        $data = $this->rest('generateProtocol', fn(): Response => $this->api()->post('/public/shipment/v1/generateProtocol', [
            'protocolSearchParams' => [
                'policy' => 'STOP_ON_FIRST_ERROR',
                'session' => ['type' => $sessionType, 'packages' => [['parcels' => self::parcels($waybills)]]],
                'pickupAddress' => ['fid' => $this->config->payerFid] + $sender->toArray(),
            ],
            'outputDocFormat' => $format ?? 'PDF',
        ]));

        return $this->document('generateProtocol', $data);
    }

    /**
     * Courier pickup windows for a postal code.
     *
     * @return list<array{offset: int, range: string}>
     */
    public function courierAvailability(string $postalCode, string $countryCode = 'PL'): array
    {
        $data = $this->rest('courierOrderAvailability', fn(): Response => $this->api(retry: true)->get('/public/courierorder/v1/courierOrderAvailability', [
            'countryCode' => $countryCode,
            'zipCode' => Address::postalCode($postalCode),
        ]));

        $ranges = [];

        foreach (is_array($data['ranges'] ?? null) ? $data['ranges'] : [] as $range) {
            if (is_array($range) && is_string($range['range'] ?? null)) {
                $ranges[] = ['offset' => is_numeric($range['offset'] ?? null) ? (int) $range['offset'] : 0, 'range' => $range['range']];
            }
        }

        return $ranges;
    }

    /**
     * Orders a courier pickup of parcels from the sender.
     *
     * Weights in kilograms, dimensions in centimetres (maxima of the largest parcel).
     *
     * @param 'DOMESTIC'|'INTERNATIONAL_EXPRESS'|'INTERNATIONAL_AIR' $orderType
     */
    public function orderPickup(
        DateTimeInterface|string $date,
        string $from,
        string $to,
        int $parcelCount,
        float $totalWeight,
        float $maxWeight,
        float $maxDepth = 60,
        float $maxWidth = 40,
        float $maxHeight = 40,
        ?Address $sender = null,
        string $orderType = 'DOMESTIC',
        int $documentCount = 0,
    ): PickupOrder {
        $sender ??= $this->config->sender ?? throw InvalidConfiguration::missing('sender', 'DPD_SENDER_*');
        $name = $sender->company ?? $sender->name ?? '';
        $fullName = $sender->name ?? $sender->company ?? '';
        $phone = $sender->phone ?? '';

        $data = $this->rest('packagesPickupCall', fn(): Response => $this->api()->post('/public/courierorder/v1/packagesPickupCall', [
            'pickupDate' => CarbonImmutable::parse($date)->format('Y-m-d'),
            'pickupTimeFrom' => $from,
            'pickupTimeTo' => $to,
            'orderType' => $orderType,
            'waybillsReady' => true,
            'packagesForCollection' => [
                'payer' => ['number' => $this->config->payerFid],
                'orderer' => ['name' => $name, 'fullName' => $fullName, 'phone' => $phone],
                'sender' => [
                    'name' => $name,
                    'fullName' => $fullName,
                    'address' => $sender->address,
                    'city' => $sender->city,
                    'postalCode' => Address::postalCode($sender->postalCode),
                    'phone' => $phone,
                ],
                'packagesParams' => [
                    'doxCount' => $documentCount,
                    'parcel' => [
                        'count' => $parcelCount,
                        'weight' => $totalWeight,
                        'maxWeight' => $maxWeight,
                        'maxDepth' => $maxDepth,
                        'maxWidth' => $maxWidth,
                        'maxHeight' => $maxHeight,
                    ],
                ],
            ],
        ]));

        return self::pickupOrder('packagesPickupCall', $data);
    }

    public function cancelPickup(PickupOrder $order): void
    {
        $this->rest('packagesPickupCall', fn(): Response => $this->api()->delete(
            '/public/courierorder/v1/packagesPickupCall?' . http_build_query(['orderNumber' => $order->orderNumber, 'checkSum' => $order->checkSum]),
        ));
    }

    /**
     * Whether DPD serves the postal code.
     */
    public function postalCodeExists(string $postalCode, string $countryCode = 'PL'): bool
    {
        try {
            $this->rest('postalCode', fn(): Response => $this->api(retry: true)->get('/public/routing/v1/postalCode', [
                'countryCode' => $countryCode,
                'zipCode' => Address::postalCode($postalCode),
            ]));
        } catch (ApiException $exception) {
            if (in_array($exception->status(), ['POSTAL_CODE_NOT_FOUND', 'WRONG_POSTAL_CODE_PATTERN', 'COUNTRY_CODE_NOT_FOUND'], true)) {
                return false;
            }

            throw $exception;
        }

        return true;
    }

    /**
     * Tracking events of a waybill from InfoServices.
     *
     * @return list<TrackingEvent>
     */
    public function tracking(string $waybill, bool $onlyLast = false): array
    {
        $login = $this->config->trackingLogin ?? throw InvalidConfiguration::missing('tracking.login', 'DPD_TRACKING_LOGIN');
        $envelope = Soap::envelope(DpdConfig::INFO_NAMESPACE, 'getEventsForWaybillV1', [
            'waybill' => $waybill,
            'eventsSelectType' => $onlyLast ? 'ONLY_LAST' : 'ALL',
            'language' => $this->config->trackingLanguage,
            'authDataV1' => [
                'channel' => $this->config->trackingChannel ?? throw InvalidConfiguration::missing('tracking.channel', 'DPD_TRACKING_CHANNEL'),
                'login' => $login,
                'password' => $this->config->trackingPassword ?? throw InvalidConfiguration::missing('tracking.password', 'DPD_TRACKING_PASSWORD'),
            ],
        ]);

        try {
            $response = $this->request(retry: true)
                ->withHeaders(['SOAPAction' => '""'])
                ->withBody($envelope, 'text/xml; charset=utf-8')
                ->post(DpdConfig::INFO_ENDPOINT);
        } catch (ConnectionException $exception) {
            throw ApiException::transport('InfoServices', $exception);
        }

        $parsed = Soap::parse($response->body());

        if ($parsed['fault'] !== null) {
            throw ApiException::rejected('getEventsForWaybillV1', 'FAULT', [$parsed['fault']['message']], $response->status());
        }

        $result = is_array($parsed['body']['return'] ?? null) ? $parsed['body']['return'] : [];
        $events = [];

        foreach (Soap::items($result, 'eventsList') as $event) {
            $events[] = TrackingEvent::fromArray($event, Soap::items($event, 'eventDataList'));
        }

        return $events;
    }

    /**
     * DPD Pickup points near an address.
     *
     * @return list<PickupPoint>
     */
    public function pickupPoints(string $city, string $postalCode, ?string $address = null, string $countryCode = 'POL'): array
    {
        return $this->pudo('pudo/list/byaddress', array_filter([
            'requestID' => bin2hex(random_bytes(4)),
            'countryCode' => $countryCode,
            'city' => $city,
            'zipCode' => Address::postalCode($postalCode),
            'address' => $address,
        ], static fn(?string $value): bool => $value !== null));
    }

    /**
     * DPD Pickup points near coordinates, within the distance in metres.
     *
     * @return list<PickupPoint>
     */
    public function pickupPointsNear(float $latitude, float $longitude, ?int $maxDistance = null): array
    {
        return $this->pudo('pudo/list/bylonglat', array_filter([
            'requestID' => bin2hex(random_bytes(4)),
            'latitude' => (string) $latitude,
            'longitude' => (string) $longitude,
            'max_distance_search' => $maxDistance !== null ? (string) $maxDistance : null,
        ], static fn(?string $value): bool => $value !== null));
    }

    public function pickupPoint(string $id): ?PickupPoint
    {
        return $this->pudo('pudo/details', ['pudoId' => $id])[0] ?? null;
    }

    /**
     * @param array<string, string> $query
     * @return list<PickupPoint>
     */
    private function pudo(string $path, array $query): array
    {
        $key = $this->config->pudoKey ?? throw InvalidConfiguration::missing('pudo.key', 'DPD_PUDO_KEY');

        try {
            $response = $this->request(retry: true)
                ->acceptJson()
                ->get(DpdConfig::PUDO_URL . $path, $query + ['key' => $key]);
        } catch (ConnectionException $exception) {
            throw ApiException::transport('MyPudo', $exception);
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if (! $response->successful() || isset($data['code'])) {
            $message = is_scalar($data['message'] ?? null) ? (string) $data['message'] : sprintf('HTTP status %d', $response->status());

            throw ApiException::rejected($path, is_scalar($data['code'] ?? null) ? (string) $data['code'] : 'HTTP_' . $response->status(), [$message], $response->status());
        }

        $points = [];

        foreach (is_array($data['pudoItems'] ?? null) ? $data['pudoItems'] : [] as $item) {
            if (is_array($item)) {
                $points[] = PickupPoint::fromArray($item);
            }
        }

        return $points;
    }

    private function api(bool $retry = false): PendingRequest
    {
        return $this->request($retry)
            ->baseUrl($this->config->baseUrl())
            ->withBasicAuth($this->config->login, $this->config->password)
            ->withHeaders(['x-dpd-fid' => (string) $this->config->masterFid])
            ->acceptJson()
            ->asJson();
    }

    /**
     * Base request with the timeout, the optional request logger and, for requests that are safe to repeat, the retry policy.
     */
    private function request(bool $retry): PendingRequest
    {
        $request = $this->http->createPendingRequest()->timeout($this->config->timeout);

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'DPD'));
        }

        return $retry ? $this->config->retryPolicy()->apply($request) : $request;
    }

    /**
     * @param Closure(): Response $request
     * @return array<array-key, mixed>
     */
    private function rest(string $operation, Closure $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw ApiException::transport('DPDServices', $exception);
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if (! $response->successful()) {
            $errors = [];

            foreach (is_array($data['errors'] ?? null) ? $data['errors'] : [] as $error) {
                if (is_array($error)) {
                    $field = is_scalar($error['field'] ?? null) ? $error['field'] . ': ' : '';
                    $message = $error['userMessage'] ?? $error['code'] ?? 'invalid value';
                    $errors[] = $field . (is_scalar($message) ? (string) $message : 'invalid value');
                }
            }

            $status = is_string($data['status'] ?? null) ? $data['status'] : ($response->status() === 401 ? 'UNAUTHORIZED' : 'HTTP_' . $response->status());

            throw ApiException::rejected($operation, $status, $errors, $response->status(), self::traceId($data));
        }

        $status = $data['status'] ?? null;
        $status = is_array($status) ? ($status['status'] ?? null) : $status;

        if (is_string($status) && $status !== 'OK' && $operation !== 'generatePackagesNumbers') {
            throw ApiException::rejected($operation, $status, self::errorDetails($data), $response->status(), self::traceId($data));
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function document(string $operation, array $data): string
    {
        $document = is_string($data['documentData'] ?? null) ? base64_decode($data['documentData'], true) : false;

        if ($document === false || $document === '') {
            throw ApiException::rejected($operation, 'NO_DOCUMENT', self::errorDetails($data), traceId: self::traceId($data));
        }

        return $document;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function pickupOrder(string $operation, array $data): PickupOrder
    {
        $orderNumber = is_scalar($data['orderNumber'] ?? null) ? (string) $data['orderNumber'] : '';
        $checkSum = is_scalar($data['checkSum'] ?? null) ? (string) $data['checkSum'] : '';

        if ($orderNumber === '') {
            throw ApiException::rejected($operation, 'NO_ORDER_NUMBER', self::errorDetails($data), traceId: self::traceId($data));
        }

        return new PickupOrder($orderNumber, $checkSum);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    private static function errorDetails(array $data): array
    {
        $status = is_array($data['status'] ?? null) ? $data['status'] : (is_array($data['session'] ?? null) && is_array($data['session']['statusInfo'] ?? null) ? $data['session']['statusInfo'] : []);
        $errors = [];

        foreach (is_array($status['errorDetails'] ?? null) ? $status['errorDetails'] : [] as $detail) {
            if (is_array($detail)) {
                $errors[] = trim((is_scalar($detail['code'] ?? null) ? $detail['code'] . ': ' : '') . (is_scalar($detail['description'] ?? null) ? (string) $detail['description'] : ''), ': ');
            }
        }

        if (is_scalar($status['description'] ?? null) && (string) $status['description'] !== '') {
            $errors[] = (string) $status['description'];
        }

        return $errors;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function traceId(array $data): ?string
    {
        return is_scalar($data['traceId'] ?? null) ? (string) $data['traceId'] : null;
    }

    /**
     * @param list<string> $waybills
     * @return list<array{waybill: string}>
     */
    private static function parcels(array $waybills): array
    {
        return array_map(static fn(string $waybill): array => ['waybill' => $waybill], $waybills);
    }
}
