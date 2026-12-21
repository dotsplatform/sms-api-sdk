<?php
/**
 * Description of SmsStatsFiltersDTO.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO\Statistics;

use Dots\Data\DTO;

/**
 * GET accounts/{id}/sms/stats. from / to are unix timestamps; hour buckets accept at most 8 days, day buckets 92.
 * The timezone (IANA name) sets where a day starts.
 */
class SmsStatsFiltersDTO extends DTO
{
    public const BUCKET_HOUR = 'hour';

    public const BUCKET_DAY = 'day';

    protected string $accountId;

    protected int $from;

    protected int $to;

    protected string $bucket = self::BUCKET_HOUR;

    protected string $timezone = 'UTC';

    /**
     * @return array<string, int|string>
     */
    public function toQueryParams(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'bucket' => $this->bucket,
            'timezone' => $this->timezone,
        ];
    }

    public function getAccountId(): string
    {
        return $this->accountId;
    }

    public function getFrom(): int
    {
        return $this->from;
    }

    public function getTo(): int
    {
        return $this->to;
    }

    public function getBucket(): string
    {
        return $this->bucket;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }
}
