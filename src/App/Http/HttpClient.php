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
            $this->client = new GuzzleClient($this->buildClientConfig());
        }

        return $this->client;
    }

    protected function makeConnectionOptions(): ConnectionOptions
    {
        return new ConnectionOptions(new CurlConnectionShareResolver());
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildClientConfig(): array
    {
        $clientConfig = [
            'base_uri' => $this->serviceHost,
            'headers' => [
                'Accept' => 'application/json',
                self::INTERNAL_GATEWAY_TOKEN_HEADER => $this->gatewayToken,
            ],
        ];

        return array_merge($clientConfig, $this->makeConnectionOptions()->build());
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

    protected function makeErrorResponseSummarizer(): ErrorResponseSummarizer
    {
        return new ErrorResponseSummarizer();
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
            $this->makeErrorResponseSummarizer()->summarize($response),
        );

        // The status code stays in getCode(): callers already branch on it.
        throw new SmsHttpClientException($exceptionMessage, $statusCode);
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
