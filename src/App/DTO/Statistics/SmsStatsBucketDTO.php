<?php
/**
 * Description of SmsStatsBucketDTO.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO\Statistics;

use Dots\Data\DTO;

/**
 * SMS of one bucket (or the totals) by status group: successful (20), failed (30, 35),
 * declinedByLimit (70: the account hourly / daily SMS cap) and other.
 */
class SmsStatsBucketDTO extends DTO
{
    protected int $bucketStart = 0;

    protected string $date = '';

    protected int $successful = 0;

    protected int $failed = 0;

    protected int $declinedByLimit = 0;

    protected int $other = 0;

    protected int $total = 0;

    public function getBucketStart(): int
    {
        return $this->bucketStart;
    }

    public function getDate(): string
    {
        return $this->date;
    }

    public function getSuccessful(): int
    {
        return $this->successful;
    }

    public function getFailed(): int
    {
        return $this->failed;
    }

    public function getDeclinedByLimit(): int
    {
        return $this->declinedByLimit;
    }

    public function getOther(): int
    {
        return $this->other;
    }

    public function getTotal(): int
    {
        return $this->total;
    }
}
