# Review: status code and error details in SmsHttpClientException (sms-api-sdk)

Branch `fix/DEV-18868-sms-error-status`, task DEV-18868. Pairs with verification `fix/DEV-18868-sms-4xx`
(which does not depend on this release: it reads `getCode()`). **No tag yet** — proposed tag `v2.8.1`
(latest tag `v2.8.0` = current master; patch release, no API change).

## Why
On 2026-12-08 account NORI was missing in the sms service; `POST /api/accounts/{id}/sms` answered 404 and Sentry
showed only "Sms Request failed with status code" — the status sat in `getCode()` only, which Sentry does not show.

## Changes
`Http/HttpClient::parseResponseStatus()` (called by `post()`, `put()`, `delete()`):
- message is now `Sms Request failed with status code %d: %s`, e.g.
  `Sms Request failed with status code 404: Not Found`,
  `Sms Request failed with status code 422: The phone field is required.`;
- **only 4xx answers get the new message.** Guzzle's `http_errors` is on, so a 5xx throws
  `GuzzleHttp\Exception\ServerException` inside `$client->post()`; `post()/put()/delete()` catch only
  `ClientException`, so 5xx never reaches this method (unchanged behaviour). Connection errors are `ConnectException`;
- reads at most 4096 bytes of the body (rewind, read, rewind) — the body is never copied whole; `json_decode` runs
  on that slice only;
- body with NUL bytes → `non-text body`; otherwise `mb_scrub` to valid UTF-8 (a slice cut mid-character is fine);
- details = the JSON `message` field; the raw slice when the body is not JSON, has no string `message`, or the
  message is empty;
- masking: `key=value` / `"key":"value"` secrets whose key contains token|key|secret|password (key kept, value `***`),
  emails, alphanumeric tokens of 20+ characters, phone-like numbers (digit groups joined by spaces, dashes, dots or
  parentheses with 7+ digits in total, e.g. `+38 063 435 64 33`, `063-435-64-33`, `(063) 435.64.33`), and any
  remaining run of 6+ digits. Side effect: dates like `2026-12-08` (8 digits) are masked too;
- whitespace collapsed, cut to 300 characters (+ `...`), `empty response body` when there is nothing;
- validation `errors` and debug `trace` are never included (only `message` is read).

Unchanged: exception class `SmsHttpClientException`, `getCode()` = HTTP status.
Left alone (pre-existing): `get()` has no try/catch, so a 4xx there throws Guzzle's `ClientException`, and its
`if ($statusCode === 404) return [];` branch is unreachable with `http_errors` on.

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
(the bundled phpstan 1.x does not start on PHP 8.5 — pre-existing). Smoke script calling `parseResponseStatus()`
directly: 200, 404, 422, phone in message (plain and with separators), email/token/password/JWT-like token,
empty message, 18 KB HTML (read capped at 4096 bytes), binary (PNG header), multibyte char cut at the 4096 boundary,
Latin-1 byte, empty body — all messages valid UTF-8, nothing sensitive left, codes unchanged.
