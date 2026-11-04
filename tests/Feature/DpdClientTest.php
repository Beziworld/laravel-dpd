<?php

declare(strict_types=1);

use Beziworld\Dpd\Data\Address;
use Beziworld\Dpd\Data\Package;
use Beziworld\Dpd\Data\Parcel;
use Beziworld\Dpd\Data\PickupOrder;
use Beziworld\Dpd\DpdClient;
use Beziworld\Dpd\DpdConfig;
use Beziworld\Dpd\Exceptions\ApiException;
use Beziworld\Dpd\Exceptions\InvalidConfiguration;
use Beziworld\Dpd\Facades\Dpd;
use Beziworld\Dpd\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function dpdPackage(string $reference = 'PKG-1'): Package
{
    return new Package(
        receiver: new Address('ul. Mineralna 15', 'Warszawa', '02-274', name: 'Jan Test', phone: '600700800', email: 'jan@example.com'),
        parcels: [new Parcel(2.5, 30, 20, 10, 'Książki', 'P-1')],
        reference: $reference,
        ref1: 'ORDER-1',
        codAmount: 99.9,
        declaredValue: 200,
        services: ['B2C' => ['VALUE' => '10:00-13:00'], 'ROD' => []],
    );
}

function generated(string $status = 'OK', array $packages = []): array
{
    return [
        'status' => $status,
        'sessionId' => 244468216,
        'packages' => $packages !== [] ? $packages : [['status' => 'OK', 'reference' => 'PKG-1', 'parcels' => [['status' => 'OK', 'reference' => 'P-1', 'waybill' => '0000899447393Q']]]],
        'traceId' => 'trace-1',
    ];
}

it('registers a package with Basic auth, the FID header and mapped services', function (): void {
    Http::fake([TestCase::API . '/public/shipment/v1/generatePackagesNumbers' => Http::response(generated())]);

    $package = Dpd::createPackage(dpdPackage());

    expect($package->waybills)->toBe(['0000899447393Q'])
        ->and($package->sessionId)->toBe(244468216)
        ->and($package->isSuccessful())->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();
        $package = $body['packages'][0];

        return $request->hasHeader('Authorization', 'Basic ' . base64_encode('test:thetu4Ee'))
            && $request->hasHeader('x-dpd-fid', '1495')
            && $body['generationPolicy'] === 'STOP_ON_FIRST_ERROR'
            && $package['payerFID'] === 1495
            && $package['reference'] === 'PKG-1'
            && $package['ref1'] === 'ORDER-1'
            && $package['receiver'] === ['name' => 'Jan Test', 'address' => 'ul. Mineralna 15', 'city' => 'Warszawa', 'countryCode' => 'PL', 'postalCode' => '02274', 'phone' => '600700800', 'email' => 'jan@example.com']
            && $package['sender']['company'] === 'ACME Sp. z o.o.'
            && $package['sender']['postalCode'] === '00001'
            && $package['parcels'][0] === ['reference' => 'P-1', 'weight' => 2.5, 'sizeX' => 30.0, 'sizeY' => 20.0, 'sizeZ' => 10.0, 'content' => 'Książki']
            && $package['services'] === [
                ['code' => 'B2C', 'attributes' => [['code' => 'VALUE', 'value' => '10:00-13:00']]],
                ['code' => 'ROD'],
                ['code' => 'COD', 'attributes' => [['code' => 'AMOUNT', 'value' => '99.90'], ['code' => 'CURRENCY', 'value' => 'PLN']]],
                ['code' => 'DECLARED_VALUE', 'attributes' => [['code' => 'AMOUNT', 'value' => '200.00'], ['code' => 'CURRENCY', 'value' => 'PLN']]],
            ];
    });
});

it('delivers to a DPD Pickup point', function (): void {
    Http::fake([TestCase::API . '/*' => Http::response(generated())]);

    Dpd::createPackage(new Package(new Address('ul. Długa 5', 'Kraków', '30-001', name: 'Anna'), [new Parcel(1)], pickupPoint: 'PL11523'));

    Http::assertSent(fn(Request $request): bool => ($request->data()['packages'][0]['services'] ?? null) === [['code' => 'DPD_PICKUP', 'attributes' => [['code' => 'PUDO', 'value' => 'PL11523']]]]);
});

it('reports validation errors from HTTP 400 with the trace id', function (): void {
    Http::fake([TestCase::API . '/*' => Http::response([
        'errors' => [
            ['code' => 'MIN', 'userMessage' => 'must be greater than or equal to 0.01', 'field' => 'packages[0].parcels[0].weight', 'rejectedValue' => 0],
            ['code' => 'NAME', 'userMessage' => 'Name or company is required', 'field' => 'packages[0].receiver'],
        ],
        'traceId' => 'trace-400',
    ], 400)]);

    try {
        Dpd::createPackage(dpdPackage());
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->httpStatus())->toBe(400)
            ->and($exception->traceId())->toBe('trace-400')
            ->and($exception->errors())->toBe(['packages[0].parcels[0].weight: must be greater than or equal to 0.01', 'packages[0].receiver: Name or company is required']);
    }
});

it('reports rejected packages per package or throws, depending on the policy', function (): void {
    $rejected = generated('INCORRECT_DATA', [
        ['status' => 'OK', 'reference' => 'A', 'parcels' => [['status' => 'OK', 'waybill' => 'W1']]],
        ['status' => 'INCORRECT_DATA', 'reference' => 'B', 'validationInfo' => [['errorCode' => 'POSTAL_CODE', 'info' => 'Nieprawidłowy kod pocztowy']], 'parcels' => [['status' => 'NOT_PROCESSED', 'validationInfo' => [['errorCode' => 'WEIGHT', 'info' => 'Za duża waga']]]]],
    ]);

    Http::fake([TestCase::API . '/*' => Http::response($rejected)]);

    $packages = Dpd::createPackages([dpdPackage('A'), dpdPackage('B')], 'IGNORE_ERRORS');

    expect($packages[0]->isSuccessful())->toBeTrue()
        ->and($packages[1]->isSuccessful())->toBeFalse()
        ->and($packages[1]->errors)->toBe(['POSTAL_CODE: Nieprawidłowy kod pocztowy', 'WEIGHT: Za duża waga'])
        ->and(fn() => Dpd::createPackages([dpdPackage('A'), dpdPackage('B')]))->toThrow(ApiException::class, 'INCORRECT_DATA');
});

it('throws when a single package is not registered', function (): void {
    Http::fake([TestCase::API . '/*' => Http::response(generated('OK', [['status' => 'NOT_PROCESSED', 'parcels' => []]]))]);

    expect(fn() => Dpd::createPackage(dpdPackage()))->toThrow(ApiException::class, 'NOT_PROCESSED');
});

it('requires a sender', function (): void {
    config()->set('dpd.sender', []);
    app()->forgetInstance(DpdConfig::class);
    app()->forgetInstance(DpdClient::class);
    Dpd::clearResolvedInstances();

    expect(fn() => Dpd::createPackage(dpdPackage()))->toThrow(InvalidConfiguration::class, 'sender')
        ->and(fn() => Dpd::protocol(['W1']))->toThrow(InvalidConfiguration::class, 'sender')
        ->and(fn() => Dpd::orderPickup('2026-11-05', '10:00', '15:00', 1, 1, 1))->toThrow(InvalidConfiguration::class, 'sender');
});

it('downloads labels and protocols', function (): void {
    Http::fake([
        TestCase::API . '/public/shipment/v1/generateSpedLabels' => Http::response(['status' => 'OK', 'documentData' => base64_encode('%PDF-label'), 'documentId' => 'D1', 'traceId' => 't']),
        TestCase::API . '/public/shipment/v1/generateProtocol' => Http::response(['status' => 'OK', 'documentData' => base64_encode('%PDF-protocol'), 'traceId' => 't']),
    ]);

    expect(Dpd::labels(['W1', 'W2'], format: 'ZPL'))->toBe('%PDF-label')
        ->and(Dpd::protocol(['W1']))->toBe('%PDF-protocol');

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'generateSpedLabels')
        && $request->data()['labelSearchParams']['session'] === ['type' => 'DOMESTIC', 'packages' => [['parcels' => [['waybill' => 'W1'], ['waybill' => 'W2']]]]]
        && $request->data()['outputDocFormat'] === 'ZPL'
        && $request->data()['format'] === 'LBL_PRINTER'
        && $request->data()['outputType'] === 'BIC3');
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'generateProtocol')
        && $request->data()['protocolSearchParams']['pickupAddress']['fid'] === 1495
        && $request->data()['protocolSearchParams']['pickupAddress']['company'] === 'ACME Sp. z o.o.');
});

it('fails when no document is returned', function (): void {
    Http::fake([TestCase::API . '/*' => Http::response(['status' => 'NOT_FOUND', 'session' => ['statusInfo' => ['status' => 'NOT_FOUND', 'errorDetails' => [['code' => 'NOT_FOUND', 'description' => 'Brak paczki']]]], 'traceId' => 't'])]);

    expect(fn() => Dpd::labels(['W1']))->toThrow(ApiException::class, 'NOT_FOUND: Brak paczki');
});

it('fails when a successful response has no document', function (): void {
    Http::fake([TestCase::API . '/*' => Http::response(['status' => 'OK', 'traceId' => 't'])]);

    expect(fn() => Dpd::protocol(['W1']))->toThrow(ApiException::class, 'NO_DOCUMENT');
});

it('orders and cancels a courier pickup', function (): void {
    Http::fake([TestCase::API . '/public/courierorder/v1/*' => Http::sequence()
        ->push(['status' => 'OK', 'ranges' => [['offset' => 360, 'range' => '09:00-17:00'], ['offset' => 180, 'range' => '11:00-14:00']], 'traceId' => 't'])
        ->push(['checkSum' => '38900418', 'orderNumber' => '20261104800120', 'status' => ['status' => 'OK'], 'traceId' => 't'])
        ->push(['status' => ['status' => 'OK'], 'traceId' => 't']),
    ]);

    $ranges = Dpd::courierAvailability('02-274');
    $order = Dpd::orderPickup('2026-11-05', '10:00', '15:00', 2, 5.0, 3.0);
    Dpd::cancelPickup($order);

    expect($ranges)->toBe([['offset' => 360, 'range' => '09:00-17:00'], ['offset' => 180, 'range' => '11:00-14:00']])
        ->and($order)->toEqual(new PickupOrder('20261104800120', '38900418'));

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'courierOrderAvailability?countryCode=PL&zipCode=02274'));
    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->method() === 'POST'
            && ($body['pickupDate'] ?? null) === '2026-11-05'
            && $body['packagesForCollection']['payer'] === ['number' => 1495]
            && $body['packagesForCollection']['sender']['name'] === 'ACME Sp. z o.o.'
            && $body['packagesForCollection']['sender']['fullName'] === 'Jan Nadawca'
            && $body['packagesForCollection']['sender']['postalCode'] === '00001'
            && $body['packagesForCollection']['packagesParams']['parcel'] === ['count' => 2, 'weight' => 5.0, 'maxWeight' => 3.0, 'maxDepth' => 60.0, 'maxWidth' => 40.0, 'maxHeight' => 40.0];
    });
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), 'orderNumber=20261104800120&checkSum=38900418'));
});

it('reports pickup errors', function (): void {
    Http::fake([TestCase::API . '/*' => Http::sequence()
        ->push(['status' => ['status' => 'VALIDATION_ERROR', 'errorDetails' => [['code' => 'PICKUP_DATE', 'description' => 'Data odbioru z przeszłości']]], 'traceId' => 't'])
        ->push(['status' => ['status' => 'OK'], 'traceId' => 't']),
    ]);

    expect(fn() => Dpd::orderPickup('2020-01-01', '10:00', '15:00', 1, 1, 1))->toThrow(ApiException::class, 'PICKUP_DATE: Data odbioru z przeszłości')
        ->and(fn() => Dpd::orderPickup('2026-11-05', '10:00', '15:00', 1, 1, 1))->toThrow(ApiException::class, 'NO_ORDER_NUMBER');
});

it('checks postal codes', function (): void {
    Http::fake([TestCase::API . '/public/routing/v1/postalCode*' => Http::sequence()
        ->push(['status' => 'OK', 'traceId' => 't'])
        ->push(['status' => 'POSTAL_CODE_NOT_FOUND', 'traceId' => 't'])
        ->push(['status' => 'DISABLED_API', 'traceId' => 't']),
    ]);

    expect(Dpd::postalCodeExists('02-274'))->toBeTrue()
        ->and(Dpd::postalCodeExists('99-999'))->toBeFalse()
        ->and(fn() => Dpd::postalCodeExists('00-001'))->toThrow(ApiException::class, 'DISABLED_API');
});

it('reports authorisation and connection errors', function (): void {
    Http::fake([TestCase::API . '/*' => Http::response(['status' => 'MISSING_PERMISSION'], 401)]);

    try {
        Dpd::courierAvailability('00-001');
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->status())->toBe('MISSING_PERMISSION')
            ->and($exception->httpStatus())->toBe(401);
    }
});

it('reports connection errors', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));

    expect(fn() => Dpd::labels(['W1']))->toThrow(ApiException::class, 'Could not connect to DPD DPDServices: timeout')
        ->and(fn() => Dpd::tracking('W1'))->toThrow(ApiException::class, 'Could not connect to DPD InfoServices')
        ->and(fn() => Dpd::pickupPoint('PL1'))->toThrow(ApiException::class, 'Could not connect to DPD MyPudo');
});

it('reads the configuration', function (): void {
    $config = DpdConfig::fromArray(['login' => 'a', 'password' => 'b', 'master_fid' => '1495', 'payer_fid' => '2000', 'labels' => ['format' => 'zpl']]);

    expect($config->payerFid)->toBe(2000)
        ->and($config->labelFormat)->toBe('ZPL')
        ->and($config->baseUrl())->toBe('https://dpdservices.dpd.com.pl')
        ->and($config->sender)->toBeNull()
        ->and(Dpd::config()->payerFid)->toBe(1495)
        ->and(fn() => DpdConfig::fromArray(['login' => 'a', 'password' => 'b']))->toThrow(InvalidConfiguration::class, 'DPD_MASTER_FID')
        ->and(fn() => DpdConfig::fromArray(['master_fid' => '1']))->toThrow(InvalidConfiguration::class, 'DPD_LOGIN')
        ->and(fn() => DpdConfig::fromArray(['master_fid' => '1', 'login' => 'a']))->toThrow(InvalidConfiguration::class, 'DPD_PASSWORD');
});
