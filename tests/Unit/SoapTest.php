<?php

declare(strict_types=1);

use Beziworld\Dpd\Support\Soap;

it('serialises nested arrays, lists, booleans and floats', function (): void {
    $xml = Soap::envelope('urn:test', 'op', [
        'a' => ['b' => 'x & y', 'flag' => false, 'skip' => null, 'amount' => 10.5, 'whole' => 3.0],
        'list' => ['item' => ['1', '2']],
        'empty' => [],
    ]);

    expect($xml)->toContain('<ns1:op xmlns:ns1="urn:test"><a><b>x &amp; y</b><flag>false</flag><amount>10.5</amount><whole>3</whole></a><list><item>1</item><item>2</item></list><empty/></ns1:op>');
});

it('qualifies children with the namespace when requested', function (): void {
    expect(Soap::envelope('urn:test', 'op', ['a' => '1'], qualified: true))->toContain('<ns1:op xmlns:ns1="urn:test"><ns1:a>1</ns1:a></ns1:op>');
});

it('parses bodies, nil values and faults', function (): void {
    $body = Soap::parse('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><s:Body><r><x>1</x><y xsi:nil="true"/><z><item>a</item></z></r></s:Body></s:Envelope>');

    expect($body['fault'])->toBeNull()
        ->and($body['body'])->toBe(['x' => '1', 'y' => null, 'z' => ['item' => 'a']])
        ->and(Soap::strings($body['body']['z']))->toBe(['a'])
        ->and(Soap::items(['item' => ['k' => 'v']]))->toBe([['k' => 'v']])
        ->and(Soap::items('text'))->toBe([])
        ->and(Soap::items(['item' => 'scalar']))->toBe([]);

    expect(Soap::parse('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body/></s:Envelope>')['fault']['message'])->toBe('The response has no SOAP body.')
        ->and(Soap::parse('')['fault']['message'])->toBe('The response is not valid XML.')
        ->and(Soap::parse('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><s:Fault><faultstring>Boom</faultstring></s:Fault></s:Body></s:Envelope>')['fault'])
        ->toBe(['code' => 'Server', 'message' => 'Boom', 'detail' => null]);
});
