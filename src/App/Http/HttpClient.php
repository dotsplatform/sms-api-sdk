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
     * field when present, the raw body otherwise. Long digit runs are masked
     * so a phone number echoed by the sms service never reaches the logs.
     */
    private function makeSafeErrorDetails(ResponseInterface $response): string
    {
        $responseBody = (string)$response->getBody();
        $errorDetails = $this->extractErrorMessageFromBody($responseBody);

        $errorDetails = preg_replace('/\s+/', ' ', $errorDetails) ?? '';
        $errorDetails = preg_replace('/\d{6,}/', '***', $errorDetails) ?? '';
        $errorDetails = trim($errorDetails);
        if ($errorDetails === '') {
            return 'empty response body';
        }

        if (mb_strlen($errorDetails) > self::ERROR_DETAILS_MAX_LENGTH) {
            return mb_substr($errorDetails, 0, self::ERROR_DETAILS_MAX_LENGTH) . '...';
        }

        return $errorDetails;
    }

    private function extractErrorMessageFromBody(string $responseBody): string
    {
        $decodedBody = json_decode($responseBody, true);
        if (!is_array($decodedBody)) {
            return $responseBody;
        }

        $errorMessage = $decodedBody['message'] ?? null;
        if (!is_string($errorMessage)) {
            return $responseBody;
        }

        return $errorMessage;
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
