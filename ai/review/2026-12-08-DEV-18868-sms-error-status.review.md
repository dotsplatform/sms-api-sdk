# Review: status code and error details in SmsHttpClientException (sms-api-sdk)

Branch `fix/DEV-18868-sms-error-status`, task DEV-18868. Pairs with verification `fix/DEV-18868-sms-4xx`
(which does not depend on this release: it reads `getCode()`). **No tag yet** — proposed tag `v2.8.1`
(latest tag `v2.8.0` = current master; patch release, no API change).

## Why
On 2026-12-08 account NORI was missing in the sms service; `POST /api/accounts/{id}/sms` answered 404 and Sentry
showed only "Sms Request failed with status code" — the status sat in `getCode()` only, which Sentry does not show.

## Changes
`Http/HttpClient::parseResponseStatus()` (used by `post()`, `put()`, `delete()`):
- message is now `Sms Request failed with status code %d: %s`, e.g.
  `Sms Request failed with status code 404: Not Found`,
  `Sms Request failed with status code 422: The phone field is required.`;
- details = the JSON `message` field of the response, or the raw body when it is not JSON with a string `message`;
- whitespace collapsed, runs of 6+ digits masked as `***` (a phone number echoed by the sms service never reaches
  logs/Sentry), cut to 300 characters (+ `...`), `empty response body` when there is nothing;
- validation `errors` and debug `trace` are never included (only `message` is read).

Unchanged: exception class `SmsHttpClientException`, `getCode()` = HTTP status, `get()` behaviour.

## What the sms service returns
- unknown account: `Controller::findAccountOrFail()` → `abort(404)` → `{"message":"Not Found"}`;
- validation: `{"message":"The phone field is required.", "errors":{...}}` — messages do not echo values;
- 500 in production (debug off): `{"message":"Server Error"}`.

## Breaking changes
None, unless a caller matches the exact old message text (none found in ~/Work).

## Performance
None: string work only on the error path.

## Tests
The package has no test suite. PHPStan 2 on `src` (level 6 config): no new errors in `HttpClient.php`
(the bundled phpstan 1.x does not start on PHP 8.5 — pre-existing). Smoke script with Guzzle responses
200/404/422/500 (phone in message)/502 (long HTML)/503 (empty) — output as described above, codes unchanged.
