<?php
/**
 * Description of bootstrap.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

use Dotsplatform\Sms\Tests\TestConfig;

require __DIR__ . '/../vendor/autoload.php';

/*
 * The SDK reads its settings through Laravel's config() helper, which comes with the host app, not with this
 * package. The tests define a minimal one backed by TestConfig.
 */
if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return TestConfig::get($key, $default);
    }
}
