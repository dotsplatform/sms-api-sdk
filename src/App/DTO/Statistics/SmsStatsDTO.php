<?php
/**
 * Description of SmsStatsDTO.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Yehor Herasymchuk <yehor@dotsplatform.com>
 */

namespace Dotsplatform\Sms\DTO\Statistics;

use Dots\Data\DTO;

/**
 * The answer of GET accounts/{id}/sms/stats: totals and every bucket of the range (empty ones with zeros).
 * Includes every SMS of the account (codes and order SMS: the service does not tell them apart).
 */
class SmsStatsDTO extends DTO
{
    protected string $bucket = SmsStatsFiltersDTO::BUCKET_HOUR;

    protected string $timezone = 'UTC';

    protected SmsStatsBucketDTO $totals;

    /**
     * @var list<SmsStatsBucketDTO>
     */
    protected array $items = [];

    public static function fromArray(array $data): static
    {
        $data['totals'] = $data['totals'] ?? [];
        $data['items'] = self::makeItems($data['items'] ?? []);

        return parent::fromArray($data);
    }

    public function getBucket(): string
    {
        return $this->bucket;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function getTotals(): SmsStatsBucketDTO
    {
        return $this->totals;
    }

    /**
     * @return list<SmsStatsBucketDTO>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @param array<mixed> $itemsData
     *
     * @return list<SmsStatsBucketDTO>
     */
    private static function makeItems(array $itemsData): array
    {
        $items = [];
        foreach ($itemsData as $itemData) {
            if (!is_array($itemData)) {
                continue;
            }
            $items[] = SmsStatsBucketDTO::fromArray($itemData);
        }

        return $items;
    }
}
