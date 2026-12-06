<?php
/**
 * Description of TestSendSmsDTO.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO;

use Dots\Data\DTO;

class TestSendSmsDTO extends DTO
{
    protected string $accountId;

    protected string $providerType;

    protected string $phone;

    protected string $message;

    public function getAccountId(): string
    {
        return $this->accountId;
    }

    public function getProviderType(): string
    {
        return $this->providerType;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
