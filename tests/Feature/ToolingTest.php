<?php

declare(strict_types=1);

use Beziworld\Dpd\Data\Address;
use Beziworld\Dpd\Data\Package;
use Beziworld\Dpd\Data\Parcel;
use Beziworld\Dpd\Data\PickupOrder;
use Beziworld\Dpd\DpdClient;
use Beziworld\Dpd\DpdConfig;
use Beziworld\Dpd\Exceptions\ApiException;
use Beziworld\Dpd\Facades\Dpd;
use Beziworld\Dpd\Support\HttpLogger;
use Beziworld\Dpd\Support\RetryPolicy;
use Beziworld\Dpd\Testing\DpdFake;
use Beziworld\Dpd\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('dpd.retry.sleep', 1);
});

function toolingPackage(): Package
{
    return new Package(
        receiver: new Address('ul. Mineralna 15', 'Warszawa', '02-274', name: 'Jan Test', phone: '600700800'),
        parcels: [new Parcel(2.5, 30, 20, 10, 'Książki', 'P-1')],
        reference: 'ORDER-7',
    );
}

it('retries transient failures of lookups and labels', function (): void {
    Http::fake([
        TestCase::API . '/public/routing/v1/postalCode*' => Http::sequence()->push('', 503)->push(['status' => 'OK']),
        TestCase::API . '/public/shipment/v1/generateSpedLabels' => Http::sequence()->push('', 502)->push(['status' => 'OK', 'documentData' => base64_encode('%PDF')]),
    ]);

    expect(Dpd::postalCodeExists('02-274'))->toBeTrue()
        ->and(Dpd::labels(['W1']))->toBe('%PDF');

    Http::assertSentCount(4);
});

it('retries tracking but not SOAP faults', function (): void {
    $fault = '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><S:Fault><faultcode>S:Server</faultcode><faultstring>Access denied</faultstring></S:Fault></S:Body></S:Envelope>';
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::sequence()->push('Bad gateway', 502)->push($fault, 500)]);

    expect(fn() => Dpd::tracking('W1'))->toThrow(ApiException::class, 'Access denied');

    Http::assertSentCount(2);
});

it('never retries registering packages, protocols or pickups', function (): void {
    Http::fake(['*' => Http::response(['status' => 'SERVICE_UNAVAILABLE'], 503)]);

    expect(fn() => Dpd::createPackage(toolingPackage()))->toThrow(ApiException::class)
        ->and(fn() => Dpd::protocol(['W1']))->toThrow(ApiException::class)
        ->and(fn() => Dpd::orderPickup('2026-11-05', '10:00', '16:00', 1, 2.5, 2.5))->toThrow(ApiException::class)
        ->and(fn() => Dpd::cancelPickup(new PickupOrder('1', '2')))->toThrow(ApiException::class);

    Http::assertSentCount(4);
});

it('does not retry client errors', function (): void {
    Http::fake(['*' => Http::response(['status' => 'MISSING_PERMISSION'], 401)]);

    expect(fn() => Dpd::courierAvailability('02-274'))->toThrow(ApiException::class, 'MISSING_PERMISSION');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts', function (): void {
    config()->set('dpd.retry.attempts', 2);
    Http::fake(['*' => Http::response([], 502)]);

    expect(fn() => Dpd::pickupPoint('PL1'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('dpd.retry.attempts', 1);
    Http::fake(['*' => Http::response([], 500)]);

    expect(fn() => Dpd::postalCodeExists('02-274'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    Http::fake(fn() => throw new ConnectionException('timed out'));

    expect(fn() => Dpd::pickupPoint('PL1'))->toThrow(ApiException::class, 'Could not connect to DPD MyPudo');
});

it('classifies transient failures', function (): void {
    $response = fn(string $body, int $status): RequestException => new RequestException(new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response($status, [], $body)));

    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('', 503)))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('<soap:Fault>x</soap:Fault>', 500)))->toBeFalse()
        ->and(RetryPolicy::isTransient($response('', 404)))->toBeFalse()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('dpd.log.channel', 'dpd-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'DPD API request'
        && $context['method'] === 'GET'
        && str_starts_with($context['url'], DpdConfig::PUDO_URL . 'pudo/details?pudoId=PL1&key=***')
        && $context['status'] === 200
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'pudo-key'));
    Log::shouldReceive('channel')->with('dpd-test')->andReturn($logger);
    Http::fake([DpdConfig::PUDO_URL . '*' => Http::response(['pudoItems' => []])]);

    app()->forgetInstance(DpdClient::class);
    Dpd::clearResolvedInstances();

    expect(Dpd::pickupPoint('PL1'))->toBeNull();
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?key=abc&page=2'))
        ->toBe('https://api.test/v1/x?key=***&page=2')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'dpd', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['d_p_d'])->toMatchArray(['environment' => 'sandbox', 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and($about['d_p_d']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('thetu4Ee')->not->toContain('pudo-key');
});

it('pings the API', function (): void {
    Dpd::fake();

    $this->artisan('dpd:ping')->expectsOutputToContain('postal code 00-001 is served')->assertSuccessful();
});

it('reports a failed ping', function (): void {
    Http::fake(['*' => Http::response(['status' => 'MISSING_PERMISSION'], 401)]);

    $this->artisan('dpd:ping')->expectsOutputToContain('MISSING_PERMISSION')->assertFailed();
});

it('fakes the whole shipping flow', function (): void {
    Dpd::fake();

    $package = Dpd::createPackage(toolingPackage());
    $order = Dpd::orderPickup('2026-11-05', '10:00', '16:00', 1, 2.5, 2.5);
    Dpd::cancelPickup($order);

    expect($package->waybills)->toBe([DpdFake::WAYBILL])
        ->and(Dpd::labels($package->waybills))->toStartWith('%PDF')
        ->and(Dpd::protocol($package->waybills))->toStartWith('%PDF')
        ->and(Dpd::courierAvailability('02-274'))->toBe([['offset' => 360, 'range' => '09:00-17:00']])
        ->and(Dpd::postalCodeExists('02-274'))->toBeTrue()
        ->and(Dpd::tracking(DpdFake::WAYBILL)[0]->isDelivered())->toBeTrue()
        ->and(Dpd::pickupPoints('Lublin', '20-618')[0]->id)->toBe('PL14951')
        ->and(Dpd::pickupPoint('PL14951')?->city)->toBe('Lublin')
        ->and($order->orderNumber)->toBe('20261104800120');

    Dpd::assertShipmentCreated(fn(array $body): bool => $body['packages'][0]['reference'] === 'ORDER-7');
    Dpd::assertLabelRequested(DpdFake::WAYBILL);
    Dpd::assertPickupOrdered();
    Dpd::assertSent(fn(Request $request): bool => $request->method() === 'DELETE');
    Dpd::assertSentCount(10);
    expect(Dpd::recorded())->toHaveCount(10);
});

it('fakes production hosts', function (): void {
    config()->set('dpd.sandbox', false);
    app()->forgetInstance(DpdConfig::class);
    app()->forgetInstance(DpdClient::class);
    Dpd::clearResolvedInstances();
    Dpd::fake();

    expect(Dpd::postalCodeExists('02-274'))->toBeTrue();

    Dpd::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://dpdservices.dpd.com.pl/'));
});

it('accepts response overrides', function (): void {
    Dpd::fake([
        '/public/routing/v1/postalCode*' => ['status' => 'POSTAL_CODE_NOT_FOUND'],
        'tracking' => '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><ns2:r xmlns:ns2="http://events.dpdinfoservices.dpd.com.pl/"><return><confirmId>1</confirmId></return></ns2:r></S:Body></S:Envelope>',
    ]);

    expect(Dpd::postalCodeExists('99-999'))->toBeFalse()
        ->and(Dpd::tracking('W1'))->toBe([]);
});

it('fails assertions when nothing matches', function (): void {
    Dpd::fake();
    Dpd::assertNothingSent();
    Dpd::assertNotSent();

    Dpd::labels(['OTHER']);

    expect(fn() => Dpd::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Dpd::assertLabelRequested(DpdFake::WAYBILL))->toThrow(AssertionFailedError::class)
        ->and(fn() => Dpd::assertPickupOrdered())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    Dpd::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Dpd::assertNothingSent();
});
