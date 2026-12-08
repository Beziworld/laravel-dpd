<?php

declare(strict_types=1);

use Beziworld\Dpd\DpdConfig;
use Beziworld\Dpd\Events\ShipmentStatusChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

function trackingEnvelope(string $code): string
{
    return '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><ns2:getEventsForWaybillV1Response xmlns:ns2="http://events.dpdinfoservices.dpd.com.pl/"><return>'
        . ($code === '' ? '' : '<eventsList><businessCode>' . $code . '</businessCode><description>Status ' . $code . '</description><eventTime>2026-11-05 12:30:00</eventTime><waybill>W1</waybill></eventsList>')
        . '</return></ns2:getEventsForWaybillV1Response></S:Body></S:Envelope>';
}

final class UndeliveredDpdWaybills
{
    public function __invoke(): iterable
    {
        return ['W1', '', 'W1', 'W2'];
    }
}

beforeEach(function (): void {
    config()->set('dpd.retry.sleep', 1);
    config()->set('cache.default', 'array');
    Event::fake([ShipmentStatusChanged::class]);
});

it('dispatches the first sighting and then only changes', function (): void {
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::sequence()
        ->push(trackingEnvelope('040101'))
        ->push(trackingEnvelope('040101'))
        ->push(trackingEnvelope('190101'))]);

    $this->artisan('dpd:track', ['numbers' => ['W1']])->expectsOutputToContain('1 status change(s)')->assertSuccessful();
    $this->artisan('dpd:track', ['numbers' => ['W1']])->expectsOutputToContain('0 status change(s)')->assertSuccessful();
    $this->artisan('dpd:track', ['numbers' => ['W1'], '-v' => true])->expectsOutputToContain('W1: 040101 → 190101')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'W1'
        && $event->previousStatus === null && $event->status() === '040101');
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === '040101'
        && $event->isDelivered() && $event->event->description === 'Status 190101');

    Http::assertSent(fn($request): bool => str_contains($request->body(), '<eventsSelectType>ONLY_LAST</eventsSelectType>'));
});

it('skips waybills without events', function (): void {
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::response(trackingEnvelope(''))]);

    $this->artisan('dpd:track', ['numbers' => ['W1']])->assertSuccessful();

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('tracks the numbers of the configured resolver', function (): void {
    config()->set('dpd.tracking.resolver', UndeliveredDpdWaybills::class);
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::response(trackingEnvelope('170101'))]);

    $this->artisan('dpd:track')->expectsOutputToContain('Checked 2 waybill(s), 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
});

it('reports errors per number and keeps going', function (): void {
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::sequence()
        ->push('<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><S:Fault><faultcode>S:Server</faultcode><faultstring>Unknown waybill</faultstring></S:Fault></S:Body></S:Envelope>', 500)
        ->push(trackingEnvelope('190101'))]);

    $this->artisan('dpd:track', ['numbers' => ['BAD', 'W2']])
        ->expectsOutputToContain('BAD: DPD getEventsForWaybillV1 failed')
        ->expectsOutputToContain('1 status change(s)')
        ->assertFailed();

    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'W2');
});

it('requires numbers or a resolver', function (): void {
    $this->artisan('dpd:track')->expectsOutputToContain('dpd.tracking.resolver')->assertFailed();

    config()->set('dpd.tracking.resolver', stdClass::class);

    $this->artisan('dpd:track')->expectsOutputToContain('must be an invokable class')->assertFailed();
});

it('keeps the status for the next run when a listener fails', function (): void {
    Event::fake(['none']);
    Event::listen(ShipmentStatusChanged::class, fn() => throw new RuntimeException('listener failed'));
    Http::fake([DpdConfig::INFO_ENDPOINT => Http::response(trackingEnvelope('190101'))]);

    $this->artisan('dpd:track', ['numbers' => ['W1']])->expectsOutputToContain('W1: listener failed')->assertFailed();

    expect(cache()->get('dpd:tracking:W1'))->toBeNull();
});
