<?php
/**
 * Description of SenderGeDTO.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Eduard Danylov <eduard.danylov@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO;

use Dots\Data\DTO;

class SenderGeDTO extends DTO
{
    public const SMS_NO_ADVERTISING = 1;
    public const SMS_NO_INFORMATIONAL = 2;

    protected ?string $apiKey = null;

    protected int $smsNo = self::SMS_NO_INFORMATIONAL;

    protected bool $priority = false;

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function getSmsNo(): int
    {
        return $this->smsNo;
    }

    public function isPriority(): bool
    {
        return $this->priority;
    }
}
