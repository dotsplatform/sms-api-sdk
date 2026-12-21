<?php
/**
 * Description of SmsStatsTest.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Tests\Http;

use Dotsplatform\Sms\DTO\Statistics\SmsStatsFiltersDTO;
use Dotsplatform\Sms\SmsHttpClient;
use Dotsplatform\Sms\Tests\TestCase;
use Dotsplatform\Sms\Tests\TestConfig;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

class SmsStatsTest extends TestCase
{
    public function testGetSmsStatsSendsTheFiltersAndReadsTheBuckets(): void
    {
        TestConfig::set('sms-api-sdk.sms-server.url', 'https://sms-lambda.example.test/');
        $requestHistory = [];
        $smsHttpClient = $this->makeClientWithMockedResponse(new Response(200, [], json_encode([
            'bucket' => 'hour',
            'timezone' => 'Europe/Kyiv',
            'totals' => ['successful' => 5, 'failed' => 1, 'declinedByLimit' => 126, 'other' => 0, 'total' => 132],
            'items' => [
                [
                    'bucketStart' => 1765472400,
                    'date' => '2026-12-11 19:00',
                    'successful' => 5,
                    'failed' => 1,
                    'declinedByLimit' => 126,
                    'other' => 0,
                    'total' => 132,
                ],
            ],
        ])), $requestHistory);

        $smsStats = $smsHttpClient->getSmsStats(SmsStatsFiltersDTO::fromArray([
            'accountId' => 'account-id',
            'from' => 1765400000,
            'to' => 1765486400,
            'bucket' => SmsStatsFiltersDTO::BUCKET_HOUR,
            'timezone' => 'Europe/Kyiv',
        ]));

        $request = $requestHistory[0]['request'];
        $this->assertSame('/api/accounts/account-id/sms/stats', $request->getUri()->getPath());
        parse_str($request->getUri()->getQuery(), $query);
        $this->assertSame([
            'from' => '1765400000',
            'to' => '1765486400',
            'bucket' => 'hour',
            'timezone' => 'Europe/Kyiv',
        ], $query);
        $this->assertSame(126, $smsStats->getTotals()->getDeclinedByLimit());
        $this->assertCount(1, $smsStats->getItems());
        $this->assertSame('2026-12-11 19:00', $smsStats->getItems()[0]->getDate());
        $this->assertSame(132, $smsStats->getItems()[0]->getTotal());
    }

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
