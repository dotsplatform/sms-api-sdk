# Review — DEV-19187 SMS protection page: sms-api-sdk part

Client method for `GET /api/accounts/{id}/sms/stats`, added in sms PR #59
(https://bitbucket.org/dotsplatform/sms/pull-requests/59).

## What changes

- `SmsHttpClient::getSmsStats(SmsStatsFiltersDTO): SmsStatsDTO` and the same on `SmsService`.
- DTOs in `DTO/Statistics`: `SmsStatsFiltersDTO` (accountId, from, to, bucket hour|day, timezone),
  `SmsStatsDTO` (bucket, timezone, totals, items), `SmsStatsBucketDTO`
  (bucketStart, date, successful, failed, declinedByLimit, other, total).

## Breaking changes / migrations

None. Additive.

## Risks

- Throws Guzzle exceptions on HTTP errors; the caller shows "unavailable".
- Totals include every SMS of the account (codes and order SMS).

## Performance

One GET per call, uses the existing pooled client and timeouts. **Low.**

## Tests

`vendor/bin/phpunit`: 44 tests pass (1 new: query params, DTO mapping). PHPStan does not start under PHP 8.5 here
("severe errors"), the same on clean master.

## Release

Tag v2.10.0 after merge; livesite bumps `dotsplatform/sms-api-sdk`.
