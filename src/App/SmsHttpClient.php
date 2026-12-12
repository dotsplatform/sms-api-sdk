<?php
/**
 * Description of SmsHttpClient.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Oleksandr Polosmak <o.polosmak@dotsplatform.com>
 */

namespace Dotsplatform\Sms;

use Dotsplatform\Sms\DTO\ProviderBalanceDTO;
use Dotsplatform\Sms\DTO\SendPulseViberSenderNamesList;
use Dotsplatform\Sms\DTO\TestSendSmsDTO;
use Dotsplatform\Sms\DTO\TestSendSmsResultDTO;
use Dotsplatform\Sms\DTO\SmsList;
use Dotsplatform\Sms\DTO\Statistics\SmsCountByPhoneFiltersDTO;
use Dotsplatform\Sms\DTO\Statistics\SmsCountByPhoneList;
use Dotsplatform\Sms\DTO\Statistics\SmsDeliveryCountsList;
use Dotsplatform\Sms\DTO\Statistics\SmsStatsDTO;
use Dotsplatform\Sms\DTO\Statistics\SmsStatsFiltersDTO;
use Dotsplatform\Sms\Http\HttpClient;
use Exception;
use GuzzleHttp\Exception\ClientException;
use Dotsplatform\Sms\DTO\SmsAccountSettingsDTO;
use Dotsplatform\Sms\DTO\SmsMessageDTO;
use Dotsplatform\Sms\DTO\StoreAccountDTO;
use Dotsplatform\Sms\DTO\StoreProviderDTO;
use Dotsplatform\Sms\DTO\SmsFiltersDTO;

class SmsHttpClient extends HttpClient
{
    private const GET_MESSAGES_URL_TEMPLATE = '/api/accounts/%s/sms';
    private const GET_SMS_COUNT_BY_PHONE_URL_TEMPLATE = '/api/accounts/%s/sms/statistics/count-by-phone';
    private const GET_DELIVERY_COUNTS_BY_REFERENCE_URL_TEMPLATE = '/api/accounts/%s/sms/statistics/delivery-by-reference';
    private const SEND_SMS_URL_TEMPLATE = '/api/accounts/%s/sms';
    private const GET_SMS_STATS_URL_TEMPLATE = '/api/accounts/%s/sms/stats';
    private const STORE_ACCOUNT_URL_TEMPLATE = '/api/accounts';
    private const FIND_ACCOUNT_URL_TEMPLATE = '/api/accounts/%s';
    private const FIND_ACCOUNT_PROVIDER_URL_TEMPLATE = '/api/accounts/%s/providers/%s';
    private const GET_PROVIDER_BALANCE_URL_TEMPLATE = '/api/accounts/%s/providers/%s/balance';
    private const STORE_PROVIDER_SMS_URL_TEMPLATE = '/api/accounts/%s/providers/%s';
    private const TEST_SEND_SMS_URL_TEMPLATE = '/api/accounts/%s/providers/%s/test-send';
    private const GET_PROVIDER_SENDPULSE_VIBER_SENDER_NAMES_URL_TEMPLATE = '/api/accounts/%s/providers/send-pulse/viber-names';


    public function sendSms(SmsMessageDTO $dto): void
    {
        $url = $this->generateSendSmsUrl($dto->getAccountId());
        $body = [
            'phone' => $dto->getPhone(),
            'message' => $dto->getMessage(),
        ];
        if ($dto->getExternalReference() !== null) {
            $body['externalReference'] = $dto->getExternalReference();
        }
        $this->post($url, $body);
    }

    /**
     * @param string[] $externalReferences at most 100 per call
     */
    public function getDeliveryCountsByReferences(string $accountId, array $externalReferences): SmsDeliveryCountsList
    {
        if (empty($externalReferences)) {
            return new SmsDeliveryCountsList();
        }
        $url = $this->generateGetDeliveryCountsByReferenceUrl($accountId);
        $response = $this->get($url, [
            'query' => [
                'references' => array_values($externalReferences),
            ],
        ]);

        return SmsDeliveryCountsList::fromArray($response);
    }

    public function getMessages(SmsFiltersDTO $dto): SmsList
    {
        $url = $this->generateGetMessagesUrl($dto->getAccountId());
        $params = $dto->toArray();
        unset($params['accountId']);
        try {
            $response = $this->get($url, [
                'query' => $params,
            ]);
            return SmsList::fromArray($response);
        } catch (Exception) {
            return new SmsList();
        }
    }

    public function getSmsCountByPhones(SmsCountByPhoneFiltersDTO $dto): SmsCountByPhoneList
    {
        $url = $this->generateGetSmsCountByPhones($dto->getAccountId());
        $params = $dto->toArray();
        unset($params['accountId']);
        $response = $this->get($url, [
            'query' => $params,
        ]);
        return SmsCountByPhoneList::fromArray($response);
    }

    /**
     * SMS of one account per hour or per day by status group. Throws on HTTP errors (GuzzleException).
     */
    public function getSmsStats(SmsStatsFiltersDTO $dto): SmsStatsDTO
    {
        $url = sprintf(self::GET_SMS_STATS_URL_TEMPLATE, $dto->getAccountId());
        $response = $this->get($url, [
            'query' => $dto->toQueryParams(),
        ]);

        return SmsStatsDTO::fromArray($response);
    }

    public function storeAccount(StoreAccountDTO $dto): void
    {
        $url = $this->generateStoreAccountUrl();
        $body = [
            'id' => $dto->getId(),
            'name' => $dto->getName(),
            'lang' => $dto->getLang(),
            'settings' => $dto->getSettings(),
        ];
        try {
            $this->post($url, $body);
        } catch (ClientException) {
            return;
        }
    }

    public function findAccountSettings(string $accountId): ?SmsAccountSettingsDTO
    {
        $url = $this->generateFindAccountUrl($accountId);
        try {
            $response = $this->get($url);
            $settings = $response['settings'] ?? [];
            return SmsAccountSettingsDTO::fromArray($settings);
        } catch (ClientException) {
            return null;
        }
    }

    public function storeProvider(StoreProviderDTO $dto): void
    {
        $url = $this->generateStoreAccountProviderUrl($dto);
        $body = [
            'type' => $dto->getType(),
            'data' => $dto->getData(),
        ];
        try {
            $this->post($url, $body);
        } catch (ClientException) {
            return;
        }
    }

    public function findAccountProviderByType(string $accountId, string $providerType): ?array
    {
        $url = $this->generateFindAccountProviderByType($accountId, $providerType);
        try {
            return $this->get($url);
        } catch (ClientException) {
            return null;
        }
    }

    public function getProviderBalance(string $accountId, string $providerType): ?ProviderBalanceDTO
    {
        $url = $this->generateGetProviderBalanceUrl($accountId, $providerType);
        try {
            $response = $this->get($url);
            return ProviderBalanceDTO::fromArray($response);
        } catch (ClientException) {
            return null;
        } catch (Exception) {
            return null;
        }
    }

    /**
     * Sends one SMS now through this provider only and waits for its answer (admin "send test").
     * An unreachable service or an HTTP error comes back as a failed result, never as an exception.
     */
    public function testSend(TestSendSmsDTO $dto): TestSendSmsResultDTO
    {
        $url = $this->generateTestSendSmsUrl($dto->getAccountId(), $dto->getProviderType());
        $body = [
            'phone' => $dto->getPhone(),
            'message' => $dto->getMessage(),
        ];
        try {
            $response = $this->post($url, $body);
        } catch (Exception) {
            return TestSendSmsResultDTO::serviceUnavailable();
        }
        return TestSendSmsResultDTO::fromArray($response);
    }

    public function getProviderSendPulseViberSenderNames(string $accountId): SendPulseViberSenderNamesList
    {
        $url = $this->generateProviderSendPulseViberSenderNamesUrl($accountId);
        $response = $this->get($url);
        if (!is_array($response)) {
            return SendPulseViberSenderNamesList::empty();
        }
        return SendPulseViberSenderNamesList::fromArray($response);
    }

    private function generateGetMessagesUrl(string $accountId): string
    {
        return sprintf(self::GET_MESSAGES_URL_TEMPLATE, $accountId);
    }

    private function generateGetSmsCountByPhones(string $accountId): string
    {
        return sprintf(self::GET_SMS_COUNT_BY_PHONE_URL_TEMPLATE, $accountId);
    }

    private function generateGetDeliveryCountsByReferenceUrl(string $accountId): string
    {
        return sprintf(self::GET_DELIVERY_COUNTS_BY_REFERENCE_URL_TEMPLATE, $accountId);
    }

    private function generateSendSmsUrl(string $accountId): string
    {
        return sprintf(self::SEND_SMS_URL_TEMPLATE, $accountId);
    }

    private function generateStoreAccountUrl(): string
    {
        return self::STORE_ACCOUNT_URL_TEMPLATE;
    }

    private function generateFindAccountUrl(string $accountId): string
    {
        return sprintf(self::FIND_ACCOUNT_URL_TEMPLATE, $accountId);
    }

    private function generateStoreAccountProviderUrl(StoreProviderDTO $dto): string
    {
        return sprintf(
            self::STORE_PROVIDER_SMS_URL_TEMPLATE,
            $dto->getAccountId(),
            $dto->getType(),
        );
    }

    private function generateProviderSendPulseViberSenderNamesUrl(string $accountId): string
    {
        return sprintf(
            self::GET_PROVIDER_SENDPULSE_VIBER_SENDER_NAMES_URL_TEMPLATE,
            $accountId,
        );
    }

    private function generateFindAccountProviderByType(string $accountId, string $providerType): string
    {
        return sprintf(self::FIND_ACCOUNT_PROVIDER_URL_TEMPLATE, $accountId, $providerType);
    }

    private function generateGetProviderBalanceUrl(string $accountId, string $providerType): string
    {
        return sprintf(self::GET_PROVIDER_BALANCE_URL_TEMPLATE, $accountId, $providerType);
    }

    private function generateTestSendSmsUrl(string $accountId, string $providerType): string
    {
        return sprintf(self::TEST_SEND_SMS_URL_TEMPLATE, $accountId, $providerType);
    }
}
