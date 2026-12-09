# Review: status code and error details in SmsHttpClientException (sms-api-sdk)

Branch `fix/DEV-18868-sms-error-status`, task DEV-18868. Pairs with verification `fix/DEV-18868-sms-4xx`
(which does not depend on this release: it reads `getCode()`). **No tag yet** — proposed tag `v2.8.1`
(latest tag `v2.8.0` = current master; patch release, no API change).

## Why
On 2026-12-08 account NORI was missing in the sms service; `POST /api/accounts/{id}/sms` answered 404 and Sentry
showed only "Sms Request failed with status code" — the status sat in `getCode()` only, which Sentry does not show.

## Changes
`Http/HttpClient::parseResponseStatus()` (called by `post()`, `put()`, `delete()`) now builds the message with the
new `Http/ErrorResponseSummarizer`: `Sms Request failed with status code %d: %s`, e.g.
`Sms Request failed with status code 404: Not Found`,
`Sms Request failed with status code 422: The phone field is required.`

- **Only 4xx answers get the new message.** Guzzle's `http_errors` is on, so a 5xx throws
  `GuzzleHttp\Exception\ServerException` inside `$client->post()`; `post()/put()/delete()` catch only
  `ClientException`, so 5xx never reaches this method (unchanged). Connection errors are `ConnectException`.
- Reads at most 4096 bytes of the body (rewind, read, rewind) — the body is never copied whole.
- Body with NUL bytes → `non-text body`; otherwise `mb_scrub` to valid UTF-8 (a slice cut mid-character is fine).
- Details, in order: the JSON `message` of the decoded slice; when the slice does not decode (JSON longer than
  4096 bytes), the `"message": "..."` string found by regex and unescaped; otherwise the raw slice. An empty
  `message` also falls back to the raw slice. Validation `errors` and debug `trace` never appear when a `message`
  exists (Laravel puts `message` first).
- Masking (`***`):
  - `key=value` and JSON `"key":"value"` where the key is identifier-like: api_key, x-api-key, access_token,
    refresh_token, auth_token, token, client_secret, secret, private_key, password, passwd (also with a prefix,
    e.g. `sms_api_key`). Plain-English `key: phone` stays;
  - emails;
  - runs of 20+ `[A-Za-z0-9_-]` that mix letters **and** digits (tokens). UUIDs, `SNAKE_CASE`/`snake_case` codes and
    class names stay;
  - phone-like numbers: 7+ digits that start with `+` or have separators (space, dash, dot, parentheses) inside —
    `+38 063 435 64 33`, `063-435-64-33`, `(063) 435.64.33`, `+380634356433`. ISO dates/times
    (`2026-12-08 10:15:30`) are never touched;
  - plain runs of 6+ digits (`1234567`) — on purpose: an unformatted phone or code looks the same as a long order
    id, so long ids are hidden too. Digits inside words, UUIDs and dash-joined values stay.
- Whitespace collapsed, cut to 300 characters (+ `...`), `empty response body` when there is nothing.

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
New PHPUnit suite (`composer test`, phpunit ^11.5 added to require-dev; composer.lock only gains phpunit and its
dependencies, no existing package changed): `tests/Http/ErrorResponseSummarizerTest.php`, 30 tests — 12 messages
that must stay visible (UUID, error codes, snake_case, class name, ISO date/time, short ids, counts, "key: phone",
provider key, price, validation, Not Found), 8 that must be masked (7-digit run, spaced/dashed/parenthesised/
international phones, email, `token=`, JSON-quoted secrets, `x-api-key =`, long mixed token), JSON over 4096 bytes,
empty message, multibyte cut, long non-token words, Latin-1, binary, empty body, stream rewind, and the 404
exception message + code. PHPStan 2 on `src` (level-6 config): no new errors (the bundled phpstan 1.x does not start
on PHP 8.5 — pre-existing).
