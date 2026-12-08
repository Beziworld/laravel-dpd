# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `Dpd::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertLabelRequested()` and `assertPickupOrdered()` for application tests.
- Retries of connection errors, HTTP 429 and 5xx responses of lookups, tracking and labels with an exponential delay
  (`dpd.retry`); registering packages, protocols and pickups are never retried.
- Optional request logging to a log channel without bodies or credentials (`dpd.log.channel`).
- `dpd:ping` command and a DPD section in `php artisan about`.
- `dpd:track` command and `ShipmentStatusChanged` event for status tracking by polling, with an optional resolver
  of waybills (`dpd.tracking.resolver`).

## [1.0.0] - 2026-11-04

### Added

- Initial release.
