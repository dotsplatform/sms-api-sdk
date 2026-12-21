<?php
/**
 * Description of ErrorResponseSummarizerTest.php
 *
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Tests\Http;

use Dotsplatform\Sms\Http\ErrorResponseSummarizer;
use Dotsplatform\Sms\Http\Exception\SmsHttpClientException;
use Dotsplatform\Sms\Http\HttpClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ErrorResponseSummarizerTest extends TestCase
{
    private function summarize(string $responseBody): string
    {
        $response = new Response(400, [], $responseBody);

        return (new ErrorResponseSummarizer())->summarize($response);
    }

    private static function jsonMessage(string $message): string
    {
        return json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function messagesThatStayVisible(): array
    {
        return [
            'uuid' => [
                self::jsonMessage('Account 9f3c2a1e-4b5d-4e6f-8a7b-1c2d3e4f5a6b not found'),
                'Account 9f3c2a1e-4b5d-4e6f-8a7b-1c2d3e4f5a6b not found',
            ],
            'error code' => [
                self::jsonMessage('SMS_PROVIDER_NOT_CONFIGURED for account'),
                'SMS_PROVIDER_NOT_CONFIGURED for account',
            ],
            'snake case' => [
                self::jsonMessage('sms_provider_not_configured'),
                'sms_provider_not_configured',
            ],
            'exception class' => [
                self::jsonMessage('NotFoundHttpException: route'),
                'NotFoundHttpException: route',
            ],
            'iso date and time' => [
                self::jsonMessage('Quota exceeded until 2026-12-08 10:15:30'),
                'Quota exceeded until 2026-12-08 10:15:30',
            ],
            'short order id' => [
                self::jsonMessage('Order #12345 status 422 retry in 60 s'),
                'Order #12345 status 422 retry in 60 s',
            ],
            'counts' => [
                self::jsonMessage('Limit 100 of 100 per 24 h reached'),
                'Limit 100 of 100 per 24 h reached',
            ],
            'plain-English key' => [
                self::jsonMessage('Invalid key: phone'),
                'Invalid key: phone',
            ],
            'provider key' => [
                self::jsonMessage('Unknown provider key: turbosms'),
                'Unknown provider key: turbosms',
            ],
            'price' => [
                self::jsonMessage('Balance 1 234.56 UAH too low, need 10 000'),
                'Balance 1 234.56 UAH too low, need 10 000',
            ],
            'validation message' => [
                self::jsonMessage('The phone field is required.'),
                'The phone field is required.',
            ],
            'not found' => [
                self::jsonMessage('Not Found'),
                'Not Found',
            ],
        ];
    }

    #[DataProvider('messagesThatStayVisible')]
    public function testUsefulTextStaysVisible(string $responseBody, string $expectedSummary): void
    {
        $this->assertSame($expectedSummary, $this->summarize($responseBody));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function messagesWithSensitiveData(): array
    {
        return [
            'plain 7-digit run (accepted: order ids of 6+ digits are hidden too)' => [
                self::jsonMessage('Order 1234567 already has an SMS'),
                'Order *** already has an SMS',
            ],
            'phone with spaces, email and token' => [
                self::jsonMessage('Invalid phone +38 063 435 64 33 for john.doe@example.com token=abcDEF123xyz'),
                'Invalid phone *** for *** token=***',
            ],
            'cyrillic text with dashed phone' => [
                self::jsonMessage('Номер телефону 063-435-64-33 недійсний; ключ доступу: секрет'),
                'Номер телефону *** недійсний; ключ доступу: секрет',
            ],
            'international phone without separators' => [
                self::jsonMessage('Invalid phone +380671234567 for provider'),
                'Invalid phone *** for provider',
            ],
            'phone with parentheses and dots' => [
                self::jsonMessage('Call (063) 435.64.33 later'),
                'Call *** later',
            ],
            'json-quoted secret' => [
                self::jsonMessage('Bad config {"api_key":"abc123","password":"hunter2"}'),
                'Bad config {"api_key":"***","password":"***"}',
            ],
            'header-like secret' => [
                self::jsonMessage('Rejected x-api-key = s3cr3tvalue'),
                'Rejected x-api-key = ***',
            ],
            'long mixed token' => [
                self::jsonMessage('Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6 rejected'),
                'Bearer *** rejected',
            ],
        ];
    }

    #[DataProvider('messagesWithSensitiveData')]
    public function testSensitiveDataIsMasked(string $responseBody, string $expectedSummary): void
    {
        $this->assertSame($expectedSummary, $this->summarize($responseBody));
    }

    public function testJsonLongerThanTheSliceShowsOnlyTheMessage(): void
    {
        $responseBody = json_encode([
            'message' => 'The phone field is required.',
            'errors' => ['phone' => array_fill(0, 300, 'The phone field is required.')],
            'trace' => array_fill(0, 100, ['file' => '/var/task/app/Secret.php']),
        ]);
        $this->assertGreaterThan(4096, strlen($responseBody));

        $this->assertSame('The phone field is required.', $this->summarize($responseBody));
    }

    public function testEmptyJsonMessageFallsBackToRawBody(): void
    {
        $this->assertSame('{"message":"","other":"x"}', $this->summarize('{"message":"","other":"x"}'));
    }

    public function testMultibyteCharacterCutAtTheSliceEndGivesValidUtf8(): void
    {
        $summary = $this->summarize(str_repeat('я', 2049));

        $this->assertTrue(mb_check_encoding($summary, 'UTF-8'));
        $this->assertSame(300 + 3, mb_strlen($summary));
    }

    public function testLongWordWithoutDigitsIsNotMaskedButCut(): void
    {
        $summary = $this->summarize(str_repeat('A', 4096));

        $this->assertSame(str_repeat('A', 300) . '...', $summary);
    }

    public function testLongDashedWordWithoutDigitsIsNotMasked(): void
    {
        $summary = $this->summarize(str_repeat('ab-', 1365));

        $this->assertStringStartsWith('ab-ab-ab-', $summary);
        $this->assertStringNotContainsString('***', $summary);
    }

    public function testLatin1BodyIsScrubbedToValidUtf8(): void
    {
        $summary = $this->summarize("Erreur caf\xE9");

        $this->assertTrue(mb_check_encoding($summary, 'UTF-8'));
        $this->assertSame('Erreur caf?', $summary);
    }

    public function testBinaryBody(): void
    {
        $this->assertSame('non-text body', $this->summarize("abc\0def"));
    }

    public function testEmptyBody(): void
    {
        $this->assertSame('empty response body', $this->summarize(''));
    }

    public function testBodyStreamIsRewoundAfterReading(): void
    {
        $response = new Response(400, [], '{"message":"Not Found"}');

        (new ErrorResponseSummarizer())->summarize($response);

        $this->assertSame('{"message":"Not Found"}', $response->getBody()->getContents());
    }

    public function testClientErrorExceptionKeepsStatusCodeAndShowsSummary(): void
    {
        $httpClient = new class () extends HttpClient {
            public function __construct()
            {
            }

            public function checkStatus(Response $response): void
            {
                $this->parseResponseStatus($response);
            }
        };

        try {
            $httpClient->checkStatus(new Response(404, [], '{"message":"Not Found"}'));
            $this->fail('A 404 must throw.');
        } catch (SmsHttpClientException $exception) {
            $this->assertSame(404, $exception->getCode());
            $this->assertSame('Sms Request failed with status code 404: Not Found', $exception->getMessage());
        }
    }
}
