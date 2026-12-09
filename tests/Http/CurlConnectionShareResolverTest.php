<?php
/**
 * Description of CurlConnectionShareResolverTest.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\Tests\Http;

use CurlSharePersistentHandle;
use Dotsplatform\Sms\Http\CurlConnectionShareResolver;
use Dotsplatform\Sms\Tests\TestCase;
use Dotsplatform\Sms\Tests\TestConfig;

class CurlConnectionShareResolverTest extends TestCase
{
    public function testResolveExpectNullWithoutHostConfig(): void
    {
        $resolver = new CurlConnectionShareResolver();

        $this->assertNull($resolver->resolve());
        $this->assertSame([], $resolver->buildCurlOptions());
    }

    public function testResolveExpectNullWhenReuseIsDisabled(): void
    {
        TestConfig::set('http-connections.reuse_enabled', false);

        $resolver = new CurlConnectionShareResolver();

        $this->assertNull($resolver->resolve());
        $this->assertSame([], $resolver->buildCurlOptions());
    }

    public function testResolveExpectAPersistentShareWhenReuseIsEnabled(): void
    {
        $this->skipWithoutPersistentShare();
        TestConfig::set('http-connections.reuse_enabled', true);

        $curlShare = (new CurlConnectionShareResolver())->resolve();

        $this->assertInstanceOf(CurlSharePersistentHandle::class, $curlShare);
    }

    public function testBuildCurlOptionsExpectDefaultLimits(): void
    {
        $this->skipWithoutPersistentShare();
        TestConfig::set('http-connections.reuse_enabled', true);

        $curlOptions = (new CurlConnectionShareResolver())->buildCurlOptions();

        $this->assertInstanceOf(CurlSharePersistentHandle::class, $curlOptions[CURLOPT_SHARE]);
        $this->assertSame(32, $curlOptions[CURLOPT_MAXCONNECTS]);
        $this->assertSame(300, $curlOptions[CURLOPT_MAXAGE_CONN]);
        $this->assertSame(900, $curlOptions[CURLOPT_MAXLIFETIME_CONN]);
    }

    public function testBuildCurlOptionsExpectLimitsFromHostConfig(): void
    {
        $this->skipWithoutPersistentShare();
        TestConfig::set('http-connections.reuse_enabled', true);
        TestConfig::set('http-connections.max_idle_seconds', 120);
        TestConfig::set('http-connections.max_lifetime_seconds', '600');

        $curlOptions = (new CurlConnectionShareResolver())->buildCurlOptions();

        $this->assertSame(120, $curlOptions[CURLOPT_MAXAGE_CONN]);
        $this->assertSame(600, $curlOptions[CURLOPT_MAXLIFETIME_CONN]);
    }

    private function skipWithoutPersistentShare(): void
    {
        if (!function_exists('curl_share_init_persistent')) {
            $this->markTestSkipped('The persistent curl share needs PHP 8.5+.');
        }
    }
}
