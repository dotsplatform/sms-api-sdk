<?php
/**
 * Description of HttpClient.php
 * @copyright Copyright (c) MISTER.AM, LLC
 * @author    Liuba Kalyta <kalyta@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Http;

use Dotsplatform\Sms\Http\Exception\SmsHttpClientException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ClientException;
use Psr\Http\Message\ResponseInterface;

abstract class HttpClient
{
    private const INTERNAL_GATEWAY_TOKEN_HEADER = 'X-Internal-Gateway-Token';

    private const ERROR_DETAILS_MAX_LENGTH = 300;

    private const ERROR_BODY_READ_LIMIT_BYTES = 4096;

    private const PHONE_MIN_DIGITS = 7;

    private const MASK = '***';

    protected string $serviceHost;

    protected string $gatewayToken;
    protected GuzzleClient $client;


    public function __construct(
    ) {
        $this->serviceHost = config('sms-api-sdk.sms-server.url');
        $this->gatewayToken = $this->resolveGatewayToken();
    }

    private function resolveGatewayToken(): string
    {
        $token = config('sms-api-sdk.sms-server.token');
        if (!is_string($token)) {
            return '';
        }

        return $token;
    }

    protected function makeClient(): GuzzleClient
    {
        if (!isset($this->client)) {
            $this->client = new GuzzleClient(
                [
                    'base_uri' => $this->serviceHost,
                    'headers' => [
                        'Accept' => 'application/json',
                        self::INTERNAL_GATEWAY_TOKEN_HEADER => $this->gatewayToken,
                    ]
                ]
            );
        }

        return $this->client;
    }

    protected function get(string $uri, array $params = []): array
    {
        $client = $this->makeClient();
        $response = $client->get($uri, $params);
        $statusCode = $response->getStatusCode();
        if ($statusCode === 404) {
            return [];
        }
        return $this->decodeResponse($response);
    }

    protected function post(string $uri, ?array $body = null, array $params = []): array
    {
        $client = $this->makeClient();
        $params = $this->prepareRequestBody($body, $params);

        try {
            $response = $client->post($uri, $params);
        } catch (ClientException $e) {
            $response = $e->getResponse();
        }
        $this->parseResponseStatus($response);
        return $this->decodeResponse($response);
    }

    protected function put(string $uri, ?array $body = null, array $params = []): array
    {
        $client = $this->makeClient();
        $params = $this->prepareRequestBody($body, $params);

        try {
            $response = $client->put($uri, $params);
        } catch (ClientException $e) {
            $response = $e->getResponse();
        }

        $this->parseResponseStatus($response);
        return $this->decodeResponse($response);
    }

    protected function delete(string $uri, array $params = []): array
    {
        $client = $this->makeClient();

        try {
            $response = $client->delete($uri, $params);
        } catch (ClientException $e) {
            $response = $e->getResponse();
        }

        $this->parseResponseStatus($response);
        return $this->decodeResponse($response);
    }

    protected function parseResponseStatus(ResponseInterface $response): void
    {
        $statusCode = $response->getStatusCode();
        if ($statusCode < 400) {
            return;
        }

        $exceptionMessage = sprintf(
            'Sms Request failed with status code %d: %s',
            $statusCode,
            $this->makeSafeErrorDetails($response),
        );

        // The status code stays in getCode(): callers already branch on it.
        throw new SmsHttpClientException($exceptionMessage, $statusCode);
    }

    /**
     * A short, log-safe description of the error response: the JSON "message"
     * field when present, the start of the raw body otherwise. Personal data and
     * secrets the sms service might echo (phones, emails, tokens) are masked.
     */
    private function makeSafeErrorDetails(ResponseInterface $response): string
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

        if (mb_strlen($errorDetails) > self::ERROR_DETAILS_MAX_LENGTH) {
            return mb_substr($errorDetails, 0, self::ERROR_DETAILS_MAX_LENGTH) . '...';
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

        $bodySlice = $bodyStream->read(self::ERROR_BODY_READ_LIMIT_BYTES);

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
        if (!is_array($decodedBody)) {
            return $bodySlice;
        }

        $errorMessage = $decodedBody['message'] ?? null;
        if (!is_string($errorMessage)) {
            return $bodySlice;
        }
        if (trim($errorMessage) === '') {
            return $bodySlice;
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
     * token=abc, api_key: abc, "password":"abc" → the key stays, the value is masked.
     */
    private function maskKeyValueSecrets(string $text): string
    {
        $secretPattern = '/([\w-]*(?:token|key|secret|password)[\w-]*)("?\s*[=:]\s*"?)[^\s",&;}]+/iu';

        return preg_replace($secretPattern, '$1$2' . self::MASK, $text) ?? '';
    }

    private function maskEmails(string $text): string
    {
        $emailPattern = '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u';

        return preg_replace($emailPattern, self::MASK, $text) ?? '';
    }

    private function maskLongTokens(string $text): string
    {
        $longTokenPattern = '/[A-Za-z0-9_-]{20,}/';

        return preg_replace($longTokenPattern, self::MASK, $text) ?? '';
    }

    /**
     * +38 063 435 64 33, 063-435-64-33, (063) 435.64.33: digit groups joined by
     * spaces, dashes, dots or parentheses, 7 or more digits in total.
     */
    private function maskPhoneLikeNumbers(string $text): string
    {
        $phoneCandidatePattern = '/\+?\(?\d[\d\s().-]*\d\)?/';

        return preg_replace_callback(
            $phoneCandidatePattern,
            function (array $matches): string {
                $digitsCount = preg_match_all('/\d/', $matches[0]);
                if ($digitsCount < self::PHONE_MIN_DIGITS) {
                    return $matches[0];
                }

                return self::MASK;
            },
            $text,
        ) ?? '';
    }

    private function maskLongDigitRuns(string $text): string
    {
        return preg_replace('/\d{6,}/', self::MASK, $text) ?? '';
    }

    private function prepareRequestBody(?array $body, array $params): array
    {
        if (!is_null($body)) {
            if (!empty($params['multipart'])) {
                $params['multipart'] = $body;
            } else {
                if (!empty($params['json'])) {
                    $params['json'] = $body;
                } else {
                    $params['form_params'] = $body;
                }
            }
        }
        return $params;
    }

    private function decodeResponse(ResponseInterface $response): array
    {
        $responseBody = (string)$response->getBody();
        $data = json_decode($responseBody, true);
        if (!$data) {
            return [];
        }
        return $data;
    }
}
