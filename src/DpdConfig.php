<?php

declare(strict_types=1);

namespace Beziworld\Dpd;

use Beziworld\Dpd\Data\Address;
use Beziworld\Dpd\Exceptions\InvalidConfiguration;
use Beziworld\Dpd\Support\RetryPolicy;

/**
 * Validated, immutable view of the "dpd" configuration file.
 */
final readonly class DpdConfig
{
    public const string INFO_ENDPOINT = 'https://dpdinfoservices.dpd.com.pl/DPDInfoServicesObjEventsService/DPDInfoServicesObjEvents';

    public const string INFO_NAMESPACE = 'http://events.dpdinfoservices.dpd.com.pl/';

    public const string PUDO_URL = 'https://mypudo.dpd.com.pl/api/v2/';

    public function __construct(
        public string $login,
        #[\SensitiveParameter]
        public string $password,
        public int $masterFid,
        public int $payerFid,
        public bool $sandbox = false,
        public int $timeout = 30,
        public string $labelFormat = 'PDF',
        public string $labelPage = 'LBL_PRINTER',
        public string $labelType = 'BIC3',
        public ?Address $sender = null,
        public ?string $trackingLogin = null,
        #[\SensitiveParameter]
        public ?string $trackingPassword = null,
        public ?string $trackingChannel = null,
        public string $trackingLanguage = 'PL',
        #[\SensitiveParameter]
        public ?string $pudoKey = null,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && trim((string) $source[$key]) !== '' ? trim((string) $source[$key]) : null;
        $labels = is_array($config['labels'] ?? null) ? $config['labels'] : [];
        $sender = is_array($config['sender'] ?? null) ? $config['sender'] : [];
        $tracking = is_array($config['tracking'] ?? null) ? $config['tracking'] : [];
        $pudo = is_array($config['pudo'] ?? null) ? $config['pudo'] : [];

        $masterFid = $string($config, 'master_fid');

        if ($masterFid === null || ! ctype_digit($masterFid)) {
            throw InvalidConfiguration::missing('master_fid', 'DPD_MASTER_FID');
        }

        $payerFid = $string($config, 'payer_fid');
        $senderAddress = $string($sender, 'address');
        $senderCity = $string($sender, 'city');
        $senderPostalCode = $string($sender, 'postal_code');

        return new self(
            login: $string($config, 'login') ?? throw InvalidConfiguration::missing('login', 'DPD_LOGIN'),
            password: $string($config, 'password') ?? throw InvalidConfiguration::missing('password', 'DPD_PASSWORD'),
            masterFid: (int) $masterFid,
            payerFid: $payerFid !== null && ctype_digit($payerFid) ? (int) $payerFid : (int) $masterFid,
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            labelFormat: strtoupper($string($labels, 'format') ?? 'PDF'),
            labelPage: strtoupper($string($labels, 'page') ?? 'LBL_PRINTER'),
            labelType: strtoupper($string($labels, 'type') ?? 'BIC3'),
            sender: $senderAddress !== null && $senderCity !== null && $senderPostalCode !== null
                ? new Address(
                    address: $senderAddress,
                    city: $senderCity,
                    postalCode: $senderPostalCode,
                    company: $string($sender, 'company'),
                    name: $string($sender, 'name'),
                    countryCode: $string($sender, 'country_code') ?? 'PL',
                    phone: $string($sender, 'phone'),
                    email: $string($sender, 'email'),
                )
                : null,
            trackingLogin: $string($tracking, 'login'),
            trackingPassword: $string($tracking, 'password'),
            trackingChannel: $string($tracking, 'channel'),
            trackingLanguage: $string($tracking, 'language') ?? 'PL',
            pudoKey: $string($pudo, 'key'),
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: is_string($channel = data_get($config, 'log.channel')) && trim($channel) !== '' ? trim($channel) : null,
        );
    }

    public function baseUrl(): string
    {
        return $this->sandbox ? 'https://dpdservicesdemo.dpd.com.pl' : 'https://dpdservices.dpd.com.pl';
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }
}
