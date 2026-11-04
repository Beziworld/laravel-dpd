<?php

declare(strict_types=1);

use Beziworld\Dpd\DpdClient;
use Beziworld\Dpd\DpdConfig;
use Beziworld\Dpd\Exceptions\ApiException;
use Beziworld\Dpd\Exceptions\InvalidConfiguration;
use Beziworld\Dpd\Facades\Dpd;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function events(string $events): string
{
    return '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><ns2:getEventsForWaybillV1Response xmlns:ns2="http://events.dpdinfoservices.dpd.com.pl/"><return><confirmId>1</confirmId>'
        . $events . '</return></ns2:getEventsForWaybillV1Response></S:Body></S:Envelope>';
}

it('reads tracking events from InfoServices', function (): void {
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::response(events(
        '<eventsList><businessCode>190101</businessCode><country>PL</country><depot>1301</depot><depotName>Warszawa</depotName><description>Przesyłka doręczona</description><eventTime>2026-11-04 12:30:00</eventTime><waybill>0000899447393Q</waybill><eventDataList><code>RECEIVER</code><value>J. Test</value></eventDataList></eventsList>'
        . '<eventsList><businessCode>230402</businessCode><description>Zmiana numeru</description><eventTime>2026-11-03 08:00:00</eventTime><eventDataList><code>NEW_WAYBILL</code><value>0000899447999Q</value></eventDataList><eventDataList><code>X</code><value>Y</value></eventDataList></eventsList>',
    ))]);

    $events = Dpd::tracking('0000899447393Q');

    expect($events)->toHaveCount(2)
        ->and($events[0]->isDelivered())->toBeTrue()
        ->and($events[0]->depot)->toBe('Warszawa')
        ->and($events[0]->occurredAt?->toIso8601String())->toBe('2026-11-04T12:30:00+01:00')
        ->and($events[0]->data)->toBe(['RECEIVER' => 'J. Test'])
        ->and($events[1]->data)->toBe(['NEW_WAYBILL' => '0000899447999Q', 'X' => 'Y'])
        ->and($events[1]->isDelivered())->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        $body = $request->body();

        return str_contains($body, '<ns1:getEventsForWaybillV1 xmlns:ns1="http://events.dpdinfoservices.dpd.com.pl/">')
            && str_contains($body, '<waybill>0000899447393Q</waybill><eventsSelectType>ALL</eventsSelectType><language>PL</language>')
            && str_contains($body, '<authDataV1><channel>CH1</channel><login>info</login><password>secret</password></authDataV1>');
    });
});

it('returns no events for an unknown waybill and reports faults', function (): void {
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::sequence()
        ->push(events(''))
        ->push('<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><S:Fault><faultcode>S:Server</faultcode><faultstring>Access denied to secured webservice method</faultstring></S:Fault></S:Body></S:Envelope>', 500),
    ]);

    expect(Dpd::tracking('X', onlyLast: true))->toBe([])
        ->and(fn() => Dpd::tracking('X'))->toThrow(ApiException::class, 'Access denied to secured webservice method');
});

it('requires tracking credentials', function (): void {
    config()->set('dpd.tracking', []);
    app()->forgetInstance(DpdConfig::class);
    app()->forgetInstance(DpdClient::class);
    Dpd::clearResolvedInstances();

    expect(fn() => Dpd::tracking('X'))->toThrow(InvalidConfiguration::class, 'DPD_TRACKING_LOGIN');
});

it('finds DPD Pickup points by address, coordinates and id', function (): void {
    $point = [
        'active' => true,
        'pudoId' => 'PL14951',
        'pudoType' => '100',
        'name' => 'KF SYSTEM',
        'address1' => 'Nadbystrzycka 6/3',
        'locationHint' => 'Sklep',
        'zipCode' => '20618',
        'city' => 'Lublin',
        'country' => 'POL',
        'longitude' => '22.55204',
        'latitude' => '51.23855',
        'openingHoursItems' => [['dayId' => 1, 'startTm' => '09:00', 'endTm' => '13:00'], ['dayId' => 1, 'startTm' => '14:00', 'endTm' => '18:00'], ['dayId' => 'x']],
    ];

    Http::fake([DpdConfig::PUDO_URL . '*' => Http::response(['requestID' => '1', 'pudoItems' => [$point, 'broken']])]);

    $byAddress = Dpd::pickupPoints('Lublin', '20-618', 'Nadbystrzycka');
    $near = Dpd::pickupPointsNear(51.23855, 22.55204, 500);
    $one = Dpd::pickupPoint('PL14951');

    expect($byAddress)->toHaveCount(1)
        ->and($byAddress[0]->id)->toBe('PL14951')
        ->and($byAddress[0]->address)->toBe('Nadbystrzycka 6/3')
        ->and($byAddress[0]->latitude)->toBe(51.23855)
        ->and($byAddress[0]->openingHours)->toBe([1 => [['from' => '09:00', 'to' => '13:00'], ['from' => '14:00', 'to' => '18:00']]])
        ->and($near)->toHaveCount(1)
        ->and($one?->city)->toBe('Lublin');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'pudo/list/byaddress?')
        && str_contains($request->url(), 'countryCode=POL&city=Lublin&zipCode=20618&address=Nadbystrzycka&key=pudo-key'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'pudo/list/bylonglat?') && str_contains($request->url(), 'max_distance_search=500'));
    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), 'pudo/details?pudoId=PL14951&key=pudo-key'));
});

it('reports MyPudo errors and a missing key', function (): void {
    Http::fake([DpdConfig::PUDO_URL . '*' => Http::response(['code' => '314', 'message' => 'Niepoprawny klucz lub token autoryzacyjny'])]);

    try {
        Dpd::pickupPoint('PL1');
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->status())->toBe('314')
            ->and($exception->errors())->toBe(['Niepoprawny klucz lub token autoryzacyjny']);
    }

    config()->set('dpd.pudo.key', null);
    app()->forgetInstance(DpdConfig::class);
    app()->forgetInstance(DpdClient::class);
    Dpd::clearResolvedInstances();

    expect(fn() => Dpd::pickupPoint('PL1'))->toThrow(InvalidConfiguration::class, 'DPD_PUDO_KEY');
});
