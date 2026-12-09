<?php
/**
 * Description of ConnectionOptionsTest.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Tests\Http;

use Dotsplatform\Sms\Http\ConnectionOptions;
use Dotsplatform\Sms\Http\CurlConnectionShareResolver;
use Dotsplatform\Sms\Tests\TestCase;
use Dotsplatform\Sms\Tests\TestConfig;

class ConnectionOptionsTest extends TestCase
{
    public function testBuildExpectDefaultTimeoutsWithoutConfig(): void
    {
        $options = $this->makeConnectionOptions()->build();

        $this->assertSame(2.0, $options['connect_timeout']);
        $this->assertSame(15.0, $options['timeout']);
    }

    public function testBuildExpectTimeoutsFromConfig(): void
    {
        TestConfig::set('sms-api-sdk.sms-server.connect_timeout_seconds', '1.5');
        TestConfig::set('sms-api-sdk.sms-server.timeout_seconds', 5);

        $options = $this->makeConnectionOptions()->build();

        $this->assertSame(1.5, $options['connect_timeout']);
        $this->assertSame(5.0, $options['timeout']);
    }

    public function testBuildExpectDefaultTimeoutsForInvalidConfig(): void
    {
        TestConfig::set('sms-api-sdk.sms-server.connect_timeout_seconds', 0);
        TestConfig::set('sms-api-sdk.sms-server.timeout_seconds', 'not-a-number');

        $options = $this->makeConnectionOptions()->build();

        $this->assertSame(2.0, $options['connect_timeout']);
        $this->assertSame(15.0, $options['timeout']);
    }

    public function testBuildExpectNoCurlOptionsWhenReuseIsDisabled(): void
    {
        TestConfig::set('http-connections.reuse_enabled', false);

        $options = $this->makeConnectionOptions()->build();

        $this->assertArrayNotHasKey('curl', $options);
    }

    public function testBuildExpectTheShareWhenReuseIsEnabled(): void
    {
        if (!function_exists('curl_share_init_persistent')) {
            $this->markTestSkipped('The persistent curl share needs PHP 8.5+.');
        }
        TestConfig::set('http-connections.reuse_enabled', true);

        $options = $this->makeConnectionOptions()->build();

        $this->assertArrayHasKey(CURLOPT_SHARE, $options['curl']);
    }

    private function makeConnectionOptions(): ConnectionOptions
    {
        return new ConnectionOptions(new CurlConnectionShareResolver());
    }
}
