<?php
/**
 * Description of SmsHttpClientConnectionTest.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Tests\Http;

use Dotsplatform\Sms\DTO\SmsMessageDTO;
use Dotsplatform\Sms\SmsHttpClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Dotsplatform\Sms\Tests\TestCase;
use Dotsplatform\Sms\Tests\TestConfig;

class SmsHttpClientConnectionTest extends TestCase
{
    public function testMakeClientExpectTimeoutsBaseUriAndGatewayToken(): void
    {
        TestConfig::set('sms-api-sdk.sms-server.url', 'https://sms-lambda.example.test/');
        TestConfig::set('sms-api-sdk.sms-server.token', 'gateway-token');
        TestConfig::set('sms-api-sdk.sms-server.timeout_seconds', 4);

        $guzzleClient = $this->makeExposedClient()->exposeGuzzleClient();

        $this->assertSame(2.0, $guzzleClient->getConfig('connect_timeout'));
        $this->assertSame(4.0, $guzzleClient->getConfig('timeout'));
        $this->assertSame('https://sms-lambda.example.test/', (string) $guzzleClient->getConfig('base_uri'));
        $headers = $guzzleClient->getConfig('headers');
        $this->assertSame('gateway-token', $headers['X-Internal-Gateway-Token']);
        $this->assertSame('application/json', $headers['Accept']);
    }

    public function testMakeClientExpectTheShareWhenTheHostEnablesReuse(): void
    {
        if (!function_exists('curl_share_init_persistent')) {
            $this->markTestSkipped('The persistent curl share needs PHP 8.5+.');
        }
        TestConfig::set('sms-api-sdk.sms-server.url', 'https://sms-lambda.example.test/');
        TestConfig::set('http-connections.reuse_enabled', true);

        $guzzleClient = $this->makeExposedClient()->exposeGuzzleClient();

        $this->assertArrayHasKey(CURLOPT_SHARE, $guzzleClient->getConfig('curl'));
    }

    public function testSendSmsExpectTheTimeoutsOnTheRequest(): void
    {
        TestConfig::set('sms-api-sdk.sms-server.url', 'https://sms-lambda.example.test/');
        TestConfig::set('sms-api-sdk.sms-server.token', 'gateway-token');
        $requestHistory = [];

        $smsHttpClient = $this->makeClientWithMockedResponse(
            new Response(200, [], '{"message":"ok"}'),
            $requestHistory,
        );
        $smsHttpClient->sendSms(SmsMessageDTO::fromArray([
            'accountId' => 'account-id',
            'phone' => '380501112233',
            'message' => 'Code 1234',
        ]));

        $this->assertCount(1, $requestHistory);
        $this->assertSame(2.0, $requestHistory[0]['options']['connect_timeout']);
        $this->assertSame(15.0, $requestHistory[0]['options']['timeout']);
        $this->assertSame('/api/accounts/account-id/sms', $requestHistory[0]['request']->getUri()->getPath());
        $this->assertSame('gateway-token', $requestHistory[0]['request']->getHeaderLine('X-Internal-Gateway-Token'));
    }

    private function makeExposedClient(): object
    {
        return new class() extends SmsHttpClient {
            public function exposeGuzzleClient(): GuzzleClient
            {
                return $this->makeClient();
            }
        };
    }

    /**
     * @param array<int, array<string, mixed>> $requestHistory
     */
    private function makeClientWithMockedResponse(Response $response, array &$requestHistory): SmsHttpClient
    {
        $handlerStack = HandlerStack::create(new MockHandler([$response]));
        $handlerStack->push(Middleware::history($requestHistory));

        return new class($handlerStack) extends SmsHttpClient {
            public function __construct(
                private readonly HandlerStack $handlerStack,
            ) {
                parent::__construct();
            }

            protected function buildClientConfig(): array
            {
                $clientConfig = parent::buildClientConfig();
                $clientConfig['handler'] = $this->handlerStack;

                return $clientConfig;
            }
        };
    }
}
