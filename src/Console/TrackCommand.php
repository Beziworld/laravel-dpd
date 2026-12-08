<?php

declare(strict_types=1);

namespace Beziworld\Dpd\Console;

use Beziworld\Dpd\Polling\TrackingPoller;
use Illuminate\Console\Command;
use Throwable;

/**
 * Polls the tracking of waybills and dispatches ShipmentStatusChanged for changed statuses; meant for the scheduler.
 */
final class TrackCommand extends Command
{
    /** @var string */
    protected $signature = 'dpd:track
        {numbers?* : Waybills to track (the configured resolver is used when omitted)}';

    /** @var string */
    protected $description = 'Check DPD tracking and dispatch an event for every changed shipment status';

    public function handle(TrackingPoller $poller): int
    {
        $numbers = $this->argument('numbers');
        $numbers = is_array($numbers) ? array_values(array_filter($numbers, is_string(...))) : [];

        if ($numbers === []) {
            try {
                $resolved = $poller->resolveNumbers();
            } catch (Throwable $exception) {
                $this->components->error($exception->getMessage());

                return self::FAILURE;
            }

            if ($resolved === null) {
                $this->components->error('Pass waybills or configure dpd.tracking.resolver.');

                return self::FAILURE;
            }

            $numbers = $resolved;
        }

        $status = self::SUCCESS;
        $changed = 0;

        foreach ($numbers as $number) {
            try {
                $event = $poller->poll($number);
            } catch (Throwable $exception) {
                $this->components->error(sprintf('%s: %s', $number, $exception->getMessage()));
                $status = self::FAILURE;

                continue;
            }

            if ($event !== null) {
                $changed++;
                $this->line(sprintf('%s: %s → %s', $number, $event->previousStatus ?? 'new', $event->status()), verbosity: 'v');
            }
        }

        $this->components->info(sprintf('Checked %d waybill(s), %d status change(s).', count($numbers), $changed));

        return $status;
    }
}
