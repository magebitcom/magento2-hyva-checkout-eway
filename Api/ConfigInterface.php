<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Api;

interface ConfigInterface
{
    public const string XML_PATH_ACTIVE = 'payment/magebit_eway/active';
    public const string XML_PATH_TITLE = 'payment/magebit_eway/title';
    public const string XML_PATH_API_KEY = 'payment/magebit_eway/api_key';
    public const string XML_PATH_API_PASSWORD = 'payment/magebit_eway/api_password';
    public const string XML_PATH_SANDBOX_MODE = 'payment/magebit_eway/sandbox_mode';
    public const string XML_PATH_SANDBOX_API_KEY = 'payment/magebit_eway/sandbox_api_key';
    public const string XML_PATH_SANDBOX_API_PASSWORD = 'payment/magebit_eway/sandbox_api_password';
    public const string XML_PATH_PAYMENT_ACTION = 'payment/magebit_eway/payment_action';
    public const string XML_PATH_ORDER_STATUS = 'payment/magebit_eway/order_status';
    public const string XML_PATH_ALLOWSPECIFIC = 'payment/magebit_eway/allowspecific';
    public const string XML_PATH_SPECIFICCOUNTRY = 'payment/magebit_eway/specificcountry';
    public const string XML_PATH_SORT_ORDER = 'payment/magebit_eway/sort_order';
    public const string XML_PATH_DEBUG_LOGGING = 'payment/magebit_eway/debug_logging';
    public const string XML_PATH_CRON_ENABLED = 'payment/magebit_eway/cron_enabled';
    public const string XML_PATH_CRON_LOOKBACK_HOURS = 'payment/magebit_eway/cron_lookback_hours';

    /**
     * Check if the payment method is active
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isActive(?int $storeId = null): bool;

    /**
     * Check if sandbox mode is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSandboxMode(?int $storeId = null): bool;

    /**
     * Get the API key (sandbox or production based on mode)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiKey(?int $storeId = null): string;

    /**
     * Get the API password (sandbox or production based on mode)
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiPassword(?int $storeId = null): string;

    /**
     * Get the eWAY API endpoint mode string
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiEndpoint(?int $storeId = null): string;

    /**
     * Get the payment method title
     *
     * @param int|null $storeId
     * @return string
     */
    public function getTitle(?int $storeId = null): string;

    /**
     * Get the configured new order status
     *
     * @param int|null $storeId
     * @return string
     */
    public function getOrderStatus(?int $storeId = null): string;

    /**
     * Check if debug logging is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDebugLoggingEnabled(?int $storeId = null): bool;

    /**
     * Check if the cron sync job is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isCronEnabled(?int $storeId = null): bool;

    /**
     * Get the cron lookback period in hours
     *
     * @param int|null $storeId
     * @return int
     */
    public function getCronLookbackHours(?int $storeId = null): int;
}
