<?php
/**
 * Description of ErrorResponseSummarizer.php
 *
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Turns an sms service error response into a short text that is safe for logs and Sentry:
 * the JSON "message" field (or the start of the raw body), with personal data and secrets masked.
 *
 * Masked: key=value / "key":"value" secrets with identifier-like keys (api_key, access_token,
 * x-api-key, secret, password, ...), emails, tokens of 20+ characters that mix letters and digits,
 * phone-like numbers (7+ digits with a leading "+" or separators inside), plain runs of 6+ digits.
 * Kept: UUIDs, ISO dates and times, error codes, class names, short numbers, plain-English "key: value".
 */
class ErrorResponseSummarizer
{
    private const MAX_LENGTH = 300;

    private const BODY_READ_LIMIT_BYTES = 4096;

    private const PHONE_MIN_DIGITS = 7;

    private const MASK = '***';

    private const SECRET_KEY_NAMES = 'api[_-]?key|x-api-key|access[_-]?token|refresh[_-]?token|auth[_-]?token|token'
        . '|client[_-]?secret|secret|private[_-]?key|password|passwd';

    private const JSON_MESSAGE_PATTERN = '/"message"\s*:\s*"((?:[^"\\\\]|\\\\.)*+)"/';

    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function summarize(ResponseInterface $response): string
    {
        $bodySlice = $this->readBodySlice($response);
        if ($this->isBinary($bodySlice)) {
            return 'non-text body';
        }
        $bodySlice = mb_scrub($bodySlice, 'UTF-8');

        $errorDetails = $this->extractErrorMessage($bodySlice);
        $errorDetails = preg_replace('/\s+/u', ' ', $errorDetails) ?? '';
        $errorDetails = $this->maskSensitiveData($errorDetails);
        $errorDetails = trim($errorDetails);
        if ($errorDetails === '') {
            return 'empty response body';
        }

        if (mb_strlen($errorDetails) > self::MAX_LENGTH) {
            return mb_substr($errorDetails, 0, self::MAX_LENGTH) . '...';
        }

        return $errorDetails;
    }

    /**
     * Reads only the start of the body, so a huge error page is never copied into memory.
     */
    private function readBodySlice(ResponseInterface $response): string
    {
        $bodyStream = $response->getBody();
        if ($bodyStream->isSeekable()) {
            $bodyStream->rewind();
        }

        $bodySlice = $bodyStream->read(self::BODY_READ_LIMIT_BYTES);

        if ($bodyStream->isSeekable()) {
            $bodyStream->rewind();
        }

        return $bodySlice;
    }

    private function isBinary(string $bodySlice): bool
    {
        return str_contains($bodySlice, "\0");
    }

    private function extractErrorMessage(string $bodySlice): string
    {
        $decodedBody = json_decode($bodySlice, true);
        if (is_array($decodedBody)) {
            return $this->extractMessageFromDecodedBody($decodedBody, $bodySlice);
        }

        // A JSON body longer than the slice does not decode; its "message" usually comes first.
        $messageFromCutJson = $this->extractMessageFromCutJson($bodySlice);
        if ($messageFromCutJson !== null) {
            return $messageFromCutJson;
        }

        return $bodySlice;
    }

    /**
     * @param array<mixed> $decodedBody
     */
    private function extractMessageFromDecodedBody(array $decodedBody, string $bodySlice): string
    {
        $errorMessage = $decodedBody['message'] ?? null;
        if (!is_string($errorMessage)) {
            return $bodySlice;
        }
        if (trim($errorMessage) === '') {
            return $bodySlice;
        }

        return $errorMessage;
    }

    private function extractMessageFromCutJson(string $bodySlice): ?string
    {
        if (preg_match(self::JSON_MESSAGE_PATTERN, $bodySlice, $matches) !== 1) {
            return null;
        }

        $errorMessage = json_decode('"' . $matches[1] . '"');
        if (!is_string($errorMessage)) {
            return null;
        }
        if (trim($errorMessage) === '') {
            return null;
        }

        return $errorMessage;
    }

    private function maskSensitiveData(string $text): string
    {
        $text = $this->maskKeyValueSecrets($text);
        $text = $this->maskEmails($text);
        $text = $this->maskLongTokens($text);
        $text = $this->maskPhoneLikeNumbers($text);

        return $this->maskLongDigitRuns($text);
    }

    /**
     * api_key=abc, x-api-key = abc, "password":"abc" → the key stays, the value is masked.
     * Plain-English "key: phone" is not a secret and stays.
     */
    private function maskKeyValueSecrets(string $text): string
    {
        $keyName = '(?<![\w-])((?:[a-z0-9]+[_-])*(?:' . self::SECRET_KEY_NAMES . '))';

        $assignmentPattern = '/' . $keyName . '(\s*=\s*)[^\s",&;}]+/iu';
        $text = preg_replace($assignmentPattern, '$1$2' . self::MASK, $text) ?? '';

        $jsonPairPattern = '/"' . $keyName . '"(\s*:\s*)"(?:[^"\\\\]|\\\\.)*+"/iu';

        return preg_replace($jsonPairPattern, '"$1"$2"' . self::MASK . '"', $text) ?? '';
    }

    private function maskEmails(string $text): string
    {
        $emailPattern = '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u';

        return preg_replace($emailPattern, self::MASK, $text) ?? '';
    }

    /**
     * Only runs that mix letters and digits look like tokens; error codes, snake_case words,
     * class names and UUIDs stay readable.
     */
    private function maskLongTokens(string $text): string
    {
        $longRunPattern = '/(?<![A-Za-z0-9_-])[A-Za-z0-9_-]{20,}(?![A-Za-z0-9_-])/';

        return preg_replace_callback(
            $longRunPattern,
            function (array $matches): string {
                $longRun = $matches[0];
                if ($this->isUuid($longRun)) {
                    return $longRun;
                }
                if (!$this->mixesLettersAndDigits($longRun)) {
                    return $longRun;
                }

                return self::MASK;
            },
            $text,
        ) ?? '';
    }

    private function isUuid(string $value): bool
    {
        return preg_match(self::UUID_PATTERN, $value) === 1;
    }

    private function mixesLettersAndDigits(string $value): bool
    {
        if (preg_match('/[A-Za-z]/', $value) !== 1) {
            return false;
        }

        return preg_match('/\d/', $value) === 1;
    }

    /**
     * +38 063 435 64 33, 063-435-64-33, (063) 435.64.33, +380634356433: 7+ digits that start
     * with "+" or have separators inside. ISO dates and times (2026-12-08 10:15:30) are skipped:
     * a candidate never starts inside a word, a date or a time, and never starts with a date.
     */
    private function maskPhoneLikeNumbers(string $text): string
    {
        $phoneCandidatePattern = '/(?<![\w+.:-])(?!\d{4}-\d{2}-\d{2})\+?\(?\d[\d\s().-]*\d\)?/u';

        return preg_replace_callback(
            $phoneCandidatePattern,
            function (array $matches): string {
                $candidate = $matches[0];
                if (!$this->looksLikePhone($candidate)) {
                    return $candidate;
                }

                return self::MASK;
            },
            $text,
        ) ?? '';
    }

    private function looksLikePhone(string $candidate): bool
    {
        $digitsCount = preg_match_all('/\d/', $candidate);
        if ($digitsCount < self::PHONE_MIN_DIGITS) {
            return false;
        }
        if (str_starts_with($candidate, '+')) {
            return true;
        }

        return preg_match('/\d[\s().-]+\d/', $candidate) === 1;
    }

    /**
     * Plain runs of 6+ digits (an unformatted phone, an SMS code) are masked on purpose,
     * even though order ids of that length are hidden too. Digits inside words, UUIDs and
     * dash-joined values are left alone.
     */
    private function maskLongDigitRuns(string $text): string
    {
        return preg_replace('/(?<![A-Za-z0-9_-])\d{6,}(?![A-Za-z0-9_-])/', self::MASK, $text) ?? '';
    }
}
