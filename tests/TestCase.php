<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Tests;

use Beziworld\Dpd\DpdServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string API = 'https://dpdservicesdemo.dpd.com.pl';

    protected function getPackageProviders($app): array
    {
        return [DpdServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('dpd.login', 'test');
        $app['config']->set('dpd.password', 'thetu4Ee');
        $app['config']->set('dpd.master_fid', '1495');
        $app['config']->set('dpd.sandbox', true);
        $app['config']->set('dpd.sender', [
            'company' => 'ACME Sp. z o.o.',
            'name' => 'Jan Nadawca',
            'address' => 'ul. Prosta 1',
            'city' => 'Warszawa',
            'postal_code' => '00-001',
            'country_code' => 'PL',
            'phone' => '500600700',
            'email' => 'shop@acme.pl',
        ]);
        $app['config']->set('dpd.tracking', ['login' => 'info', 'password' => 'secret', 'channel' => 'CH1', 'language' => 'PL']);
        $app['config']->set('dpd.pudo.key', 'pudo-key');
    }
}
