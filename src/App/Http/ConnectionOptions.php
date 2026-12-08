<?php
/**
 * Description of ConnectionOptions.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Http;

/**
 * The connection part of the SDK's Guzzle client config:
 * - connect_timeout / timeout: before them the client waited forever, so a hung connection or gateway held the
 *   caller (a livesite request, a verification job) until its Lambda limit;
 * - curl: the worker's persistent curl share (CurlConnectionShareResolver), when the host has it.
 *
 * Timeouts come from the host's config/sms-api-sdk.php (sms-server.connect_timeout_seconds,
 * sms-server.timeout_seconds); a missing, empty or non-positive value falls back to the defaults below.
 *
 * The total timeout is 15 s, not less: test send and provider balance wait for the SMS provider inside the sms
 * service, and that wait can take several seconds. Sending an SMS is queued by the sms service, so it answers fast.
 * 15 s stays below livesite's 20 s web Lambda limit.
 */
class ConnectionOptions
{
    public const DEFAULT_CONNECT_TIMEOUT_SECONDS = 2.0;

    public const DEFAULT_TIMEOUT_SECONDS = 15.0;

    public function __construct(
        private readonly CurlConnectionShareResolver $curlConnectionShareResolver,
    ) {
    }

    /**
     * @return array<string, mixed> Guzzle client options
     */
    public function build(): array
    {
        $options = [
            'connect_timeout' => $this->getConnectTimeoutSeconds(),
            'timeout' => $this->getTimeoutSeconds(),
        ];

        $curlOptions = $this->curlConnectionShareResolver->buildCurlOptions();
        if ($curlOptions !== []) {
            $options['curl'] = $curlOptions;
        }

        return $options;
    }

    private function getConnectTimeoutSeconds(): float
    {
        return $this->getSecondsConfig(
            'sms-api-sdk.sms-server.connect_timeout_seconds',
            self::DEFAULT_CONNECT_TIMEOUT_SECONDS,
        );
    }

    private function getTimeoutSeconds(): float
    {
        return $this->getSecondsConfig(
            'sms-api-sdk.sms-server.timeout_seconds',
            self::DEFAULT_TIMEOUT_SECONDS,
        );
    }

    private function getSecondsConfig(string $configKey, float $defaultSeconds): float
    {
        $configValue = config($configKey);
        if (! is_numeric($configValue)) {
            return $defaultSeconds;
        }

        $seconds = (float) $configValue;
        if ($seconds <= 0) {
            return $defaultSeconds;
        }

        return $seconds;
    }
}
