<?php
/**
 * Description of TestSendSmsResultDTO.php
 *
 * Answer of the sms service test send: whether one SMS went out through the chosen provider and, when not, why.
 *
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO;

use Dots\Data\DTO;

class TestSendSmsResultDTO extends DTO
{
    public const ERROR_BANNED = 'banned';

    public const ERROR_LIMIT_REACHED = 'limit_reached';

    public const ERROR_PROVIDER_NOT_CONFIGURED = 'provider_not_configured';

    public const ERROR_SENDER_NAME_MISSING = 'sender_name_missing';

    public const ERROR_PROVIDER_FAILED = 'provider_failed';

    /** The sms service could not be reached or answered with an HTTP error. */
    public const ERROR_SERVICE_UNAVAILABLE = 'service_unavailable';

    protected bool $isSent = false;

    protected ?string $error = null;

    protected ?int $status = null;

    protected ?string $messageType = null;

    protected ?string $providerMessageId = null;

    protected ?string $providerResponse = null;

    public static function serviceUnavailable(): self
    {
        return self::fromArray([
            'isSent' => false,
            'error' => self::ERROR_SERVICE_UNAVAILABLE,
        ]);
    }

    public function isSent(): bool
    {
        return $this->isSent;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function getMessageType(): ?string
    {
        return $this->messageType;
    }

    public function getProviderMessageId(): ?string
    {
        return $this->providerMessageId;
    }

    public function getProviderResponse(): ?string
    {
        return $this->providerResponse;
    }
}
