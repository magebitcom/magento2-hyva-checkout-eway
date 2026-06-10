<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model;

use Eway\Rapid\Contract\Client as EwayClientContract;
use Magebit\EwayPayment\Api\ConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Config implements ConfigInterface
{
    private const int DEFAULT_CRON_LOOKBACK_HOURS = 24;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * Check if the payment method is active
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isActive(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ACTIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if sandbox mode is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSandboxMode(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SANDBOX_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get the API key (sandbox or production based on mode)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiKey(?int $storeId = null): string
    {
        $path = $this->isSandboxMode($storeId)
            ? self::XML_PATH_SANDBOX_API_KEY
            : self::XML_PATH_API_KEY;

        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return is_string($value) ? $this->encryptor->decrypt($value) : '';
    }

    /**
     * Get the API password (sandbox or production based on mode)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiPassword(?int $storeId = null): string
    {
        $path = $this->isSandboxMode($storeId)
            ? self::XML_PATH_SANDBOX_API_PASSWORD
            : self::XML_PATH_API_PASSWORD;

        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return is_string($value) ? $this->encryptor->decrypt($value) : '';
    }

    /**
     * Get the eWAY API endpoint mode string
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiEndpoint(?int $storeId = null): string
    {
        return $this->isSandboxMode($storeId)
            ? EwayClientContract::MODE_SANDBOX
            : EwayClientContract::MODE_PRODUCTION;
    }

    /**
     * Get the payment method title
     *
     * @param int|null $storeId
     * @return string
     */
    public function getTitle(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return is_string($value) && $value !== '' ? $value : 'Credit / Debit Card (eWAY)';
    }

    /**
     * Get the configured new order status
     *
     * @param int|null $storeId
     * @return string
     */
    public function getOrderStatus(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_ORDER_STATUS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return is_string($value) && $value !== '' ? $value : 'processing';
    }

    /**
     * Check if debug logging is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDebugLoggingEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_DEBUG_LOGGING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if the cron sync job is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isCronEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_CRON_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get the cron lookback period in hours
     *
     * @param int|null $storeId
     * @return int
     */
    public function getCronLookbackHours(?int $storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_CRON_LOOKBACK_HOURS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return is_numeric($value) && (int) $value > 0 ? (int) $value : self::DEFAULT_CRON_LOOKBACK_HOURS;
    }
}
