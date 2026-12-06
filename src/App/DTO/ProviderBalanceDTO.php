<?php
/**
 * Description of ProviderBalanceDTO.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Oleksandr Polosmak <o.polosmak@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO;

use Dots\Data\DTO;

class ProviderBalanceDTO extends DTO
{
    protected ?float $balance = null;

    protected ?string $currency = null;

    /** Why the provider gave no balance (bad key, provider down), when the sms service knows. */
    protected ?string $error = null;

    public function getBalance(): ?float
    {
        return $this->balance;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getError(): ?string
    {
        return $this->error;
    }
}
