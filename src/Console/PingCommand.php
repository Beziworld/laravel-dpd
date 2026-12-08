<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Console;

use Beziworld\Dpd\DpdClient;
use Beziworld\Dpd\Exceptions\DpdException;
use Illuminate\Console\Command;

/**
 * Verifies the DPDServices credentials with a read-only postal code lookup.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'dpd:ping';

    /** @var string */
    protected $description = 'Check the DPD credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(DpdClient::class);
            $postalCode = $client->config()->sender->postalCode ?? '00-001';
            $served = $client->postalCodeExists($postalCode, $client->config()->sender->countryCode ?? 'PL');
        } catch (DpdException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to DPD (%s): postal code %s is %s.',
            $client->config()->sandbox ? 'sandbox' : 'production',
            $postalCode,
            $served ? 'served' : 'not served',
        ));

        return self::SUCCESS;
    }
}
