<?php
/**
 * Description of CurlConnectionShareResolver.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Http;

/**
 * The persistent curl share of this PHP process (PHP 8.5 curl_share_init_persistent): DNS cache, open connections
 * and TLS sessions only. Cookies are never shared (no CURL_LOCK_DATA_COOKIE), and the gateway token travels with
 * every request in a header, so nothing of one request or account reaches another.
 *
 * PHP keeps the handle for the life of the process and returns the same one for the same options, so a client built
 * by a later Octane request or queue job reuses the connection to the sms service an earlier one opened, instead of a
 * new TCP + TLS handshake (~25-30 ms to an API Gateway). This class keeps no state of its own.
 *
 * The host app's kill switch and limits are read from its config/http-connections.php (livesite, clients-api,
 * verification, payments have it). A host without that config keeps the behaviour before: no share.
 */
class CurlConnectionShareResolver
{
    /**
     * How many idle connections the shared pool keeps, all hosts together (curl's default is 5). Same limit as the
     * host apps: every user of the share must set the same limits, because curl closes the idle connections of the
     * whole shared pool by the limits of the call that looks at the pool.
     */
    public const MAX_CACHED_CONNECTIONS = 32;

    private const DEFAULT_MAX_IDLE_SECONDS = 300;

    private const DEFAULT_MAX_LIFETIME_SECONDS = 900;

    /**
     * Null when reuse is switched off (config http-connections.reuse_enabled, off when the host has no such config)
     * or PHP is older than 8.5.
     */
    public function resolve(): ?object
    {
        if (! $this->isReuseEnabled()) {
            return null;
        }

        if (! function_exists('curl_share_init_persistent')) {
            return null;
        }

        return curl_share_init_persistent([
            CURL_LOCK_DATA_DNS,
            CURL_LOCK_DATA_CONNECT,
            CURL_LOCK_DATA_SSL_SESSION,
        ]);
    }

    /**
     * The Guzzle "curl" options that put a client on the share. Empty when there is no share.
     *
     * @return array<int, mixed> curl options by CURLOPT_* constant
     */
    public function buildCurlOptions(): array
    {
        $curlShare = $this->resolve();
        if ($curlShare === null) {
            return [];
        }

        $curlOptions = [
            CURLOPT_SHARE => $curlShare,
            CURLOPT_MAXCONNECTS => self::MAX_CACHED_CONNECTIONS,
            // The VPC NAT gateway drops a connection idle for 350 s, so the idle limit stays below that.
            CURLOPT_MAXAGE_CONN => $this->getMaxIdleSeconds(),
        ];

        // Defined by PHP built with curl 7.80+. Replaces even a busy connection, so a rotated API Gateway IP is picked up.
        if (defined('CURLOPT_MAXLIFETIME_CONN')) {
            $curlOptions[CURLOPT_MAXLIFETIME_CONN] = $this->getMaxLifetimeSeconds();
        }

        return $curlOptions;
    }

    protected function isReuseEnabled(): bool
    {
        return (bool) config('http-connections.reuse_enabled', false);
    }

    private function getMaxIdleSeconds(): int
    {
        return $this->getIntegerConfig('http-connections.max_idle_seconds', self::DEFAULT_MAX_IDLE_SECONDS);
    }

    private function getMaxLifetimeSeconds(): int
    {
        return $this->getIntegerConfig('http-connections.max_lifetime_seconds', self::DEFAULT_MAX_LIFETIME_SECONDS);
    }

    private function getIntegerConfig(string $configKey, int $defaultValue): int
    {
        $configValue = config($configKey);
        if (! is_numeric($configValue)) {
            return $defaultValue;
        }

        return (int) $configValue;
    }
}
