# DEV-18868 sms-api-sdk: shared connection pool and timeouts (review)

## What changed
- `Http/HttpClient::makeClient()` builds its Guzzle client from `buildClientConfig()`: the same base URI and headers
  as before, plus `Http/ConnectionOptions`:
  - `connect_timeout` 2 s and `timeout` 15 s (config `sms-api-sdk.sms-server.connect_timeout_seconds` /
    `timeout_seconds`; missing, non-numeric or non-positive values fall back to the defaults). Before: no timeout.
  - `curl`: the worker's persistent curl share (`Http/CurlConnectionShareResolver`, PHP 8.5
    `curl_share_init_persistent`, DNS + connections + TLS sessions, never cookies) with the same limits as the host
    apps (32 cached connections, idle 300 s, lifetime 900 s, read from the host's `config/http-connections.php`).
    Off when the host has no `http-connections.reuse_enabled` or PHP < 8.5: the behaviour before.
- Tests (new): PHPUnit 11 dev dependency, `tests/` with a minimal `config()` helper (the package has no Laravel app).

## Why 15 s and not 5 s
Test send and provider balance wait for the SMS provider inside the sms service (TurboSMS client allows 20 s).
Sending an SMS is queued by the sms service, so it answers in ~0.3 s. 15 s keeps a hang below livesite's 20 s web
Lambda limit. Hosts that only send (verification) can set a shorter `timeout_seconds` in their config.

## Not changed
- PR #33 (v2.8.1, error details in `parseResponseStatus()`): different hunks of the same file; a trial merge of both
  branches is clean.
- `SmsApiServiceProvider::register()` merges the package config under the key `sms-server`, not `sms-api-sdk`, so the
  package defaults are never read; every host has its own `config/sms-api-sdk.php`. Left as is (pre-existing).

## Risks
- Low. A host that relied on waiting longer than 15 s for the sms service now gets a `ConnectException` /
  `RequestException`; every SDK caller already handles Guzzle exceptions the same way as before.
- Performance: no queries; removes one TCP + TLS handshake (~25-30 ms) per call when the pooled connection is warm.

## Tests
`vendor/bin/phpunit`: 13 tests green on PHP 8.5 (share tests run) and PHP 8.3 (5 share tests skipped).
PHPStan (level 6, run on PHP 8.3; PHPStan 1.11 crashes on PHP 8.5): no new errors (2 pre-existing).
