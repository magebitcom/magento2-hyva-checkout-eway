<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model\Service;

use Eway\Rapid;
use Eway\Rapid\Contract\Client as EwayClient;
use Eway\Rapid\Enum\ApiMethod;
use Eway\Rapid\Enum\ShippingMethod;
use Eway\Rapid\Enum\TransactionType;
use Eway\Rapid\Model\Customer;
use Eway\Rapid\Model\ShippingAddress;
use Eway\Rapid\Model\Payment as EwayPayment;
use Eway\Rapid\Model\Refund;
use Eway\Rapid\Model\RefundDetails;
use Eway\Rapid\Model\Response\CreateTransactionResponse;
use Eway\Rapid\Model\Response\QueryAccessCodeResponse;
use Eway\Rapid\Model\Response\RefundResponse;
use Eway\Rapid\Model\Transaction;
use Magebit\EwayPayment\Api\ConfigInterface;
use Magebit\EwayPayment\Api\EwayLoggerInterface;
use Magebit\EwayPayment\Model\Payment\AdditionalInformation;
use Magento\Directory\Model\RegionFactory;
use Magento\Directory\Model\ResourceModel\Region as RegionResource;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Eway\Rapid\Client as EwayRapidClient;

class EwayClientService
{
    /**
     * @param ConfigInterface $config
     * @param EwayLoggerInterface $logger
     * @param UrlInterface $urlBuilder
     * @param EncryptorInterface $encryptor
     * @param RegionFactory $regionFactory
     * @param RegionResource $regionResource
     */
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly EwayLoggerInterface $logger,
        private readonly UrlInterface $urlBuilder,
        private readonly EncryptorInterface $encryptor,
        private readonly RegionFactory $regionFactory,
        private readonly RegionResource $regionResource
    ) {
    }

    /**
     * Build eWAY Rapid client for store
     *
     * @param int $storeId
     * @return EwayClient
     * @throws LocalizedException
     */
    public function createGatewayClient(int $storeId): EwayClient
    {
        $apiKey = $this->config->getApiKey($storeId);
        $apiPassword = $this->config->getApiPassword($storeId);
        if ($apiKey === '' || $apiPassword === '') {
            throw new LocalizedException(__('eWAY API credentials are not configured for this store.'));
        }

        $client = Rapid::createClient(
            $apiKey,
            $apiPassword,
            $this->config->getApiEndpoint($storeId),
            null
        );
        $client->setVersion(47);

        return $client;
    }

    /**
     * Create Transparent Redirect transaction and return SDK response
     *
     * @param OrderInterface $order
     * @param string $redirectUrl
     * @return CreateTransactionResponse
     * @throws LocalizedException
     */
    public function createTransparentRedirectTransaction(
        OrderInterface $order,
        string $redirectUrl
    ): CreateTransactionResponse {
        $storeId = (int) $order->getStoreId();
        $client = $this->createGatewayClient($storeId);

        $billing = $order->getBillingAddress();
        if ($billing === null) {
            throw new LocalizedException(__('Order billing address is required for eWAY.'));
        }

        $transaction = new Transaction([
            'Customer' => $this->buildCustomer($order, $billing, (string) $order->getCustomerEmail()),
            'ShippingAddress' => $this->buildShippingAddress($order),
            'Payment' => $this->buildPayment($order),
            'RedirectUrl' => $redirectUrl,
            'CancelUrl' => $this->urlBuilder->getUrl(
                'ewaypayment/payment/cancel',
                ['_secure' => true, '_nosid' => true]
            ),
            'TransactionType' => TransactionType::PURCHASE,
            'Capture' => true,
        ]);

        $this->logger->info('eWAY creating Transparent Redirect transaction', [
            'increment_id' => $order->getIncrementId(),
        ]);

        /** @var CreateTransactionResponse $response */
        $response = $client->createTransaction(ApiMethod::TRANSPARENT_REDIRECT, $transaction);

        if (count($response->getErrors()) > 0) {
            $this->logger->warning('eWAY create transaction returned errors', [
                'errors' => $response->getErrors(),
                'increment_id' => $order->getIncrementId(),
            ]);
            throw new LocalizedException(
                __('Unable to start eWAY payment: %1', implode(', ', $response->getErrors()))
            );
        }

        if (empty($response->FormActionURL) || empty($response->AccessCode)) {
            throw new LocalizedException(__('eWAY did not return a payment URL. Please try again.'));
        }

        return $response;
    }

    /**
     * Query transaction status by Access Code (after RSP return)
     *
     * @param string $accessCode
     * @param int $storeId
     * @return QueryAccessCodeResponse
     * @throws LocalizedException
     */
    public function queryAccessCode(string $accessCode, int $storeId): QueryAccessCodeResponse
    {
        $client = $this->createGatewayClient($storeId);
        $this->logger->info('eWAY query AccessCode', ['access_code_prefix' => substr($accessCode, 0, 6)]);

        if (!$client instanceof EwayRapidClient) {
            throw new LocalizedException(__('Invalid eWAY client instance.'));
        }

        /** @var QueryAccessCodeResponse $response */
        $response = $client->queryAccessCode($accessCode);

        if (count($response->getErrors()) > 0) {
            $this->logger->warning('eWAY query AccessCode errors', ['errors' => $response->getErrors()]);
        }

        return $response;
    }

    /**
     * Process refund via Rapid API
     *
     * @param string $originalEwayTransactionId
     * @param int $amountCents
     * @param int $storeId
     * @return RefundResponse
     * @throws LocalizedException
     */
    public function refund(string $originalEwayTransactionId, int $amountCents, int $storeId): RefundResponse
    {
        $client = $this->createGatewayClient($storeId);

        $refund = new Refund();
        $details = new RefundDetails();
        $details->TransactionID = (int) $originalEwayTransactionId;
        $details->TotalAmount = $amountCents;
        $refund->Refund = $details;

        $this->logger->info('eWAY refund request', [
            'transaction_id' => $originalEwayTransactionId,
            'amount_cents' => $amountCents,
        ]);

        /** @var RefundResponse $response */
        $response = $client->refund($refund);

        return $response;
    }

    /**
     * Start payment flow: create TR transaction, save AccessCode, return form action URL
     *
     * @param OrderInterface $order
     * @return array{access_code: string, form_action_url: string}
     * @throws LocalizedException
     */
    public function beginTransparentRedirectForOrder(OrderInterface $order): array
    {
        /** @var Payment|null $payment */
        $payment = $order->getPayment();
        if ($payment === null) {
            throw new LocalizedException(__('Order has no payment.'));
        }

        $encryptedOrderId = rawurlencode($this->encryptor->encrypt((string) $order->getEntityId()));
        $redirectUrl = $this->urlBuilder->getUrl('ewaypayment/payment/response', [
            '_secure' => true,
            '_nosid' => true,
            'e' => $encryptedOrderId,
        ]);

        $response = $this->createTransparentRedirectTransaction($order, $redirectUrl);

        $accessCode = $response->AccessCode ?? '';
        $formActionUrl = $response->FormActionURL ?? '';

        $payment->setAdditionalInformation([
            AdditionalInformation::ACCESS_CODE => (string) $accessCode,
            AdditionalInformation::FORM_ACTION_URL => (string) $formActionUrl,
        ]);

        return [
            'access_code' => (string) $accessCode,
            'form_action_url' => (string) $formActionUrl,
        ];
    }

    /**
     * Build eWAY customer object from order billing address
     *
     * @param OrderInterface $order
     * @param OrderAddressInterface $billing
     * @param string $email
     * @return Customer
     */
    private function buildCustomer(OrderInterface $order, OrderAddressInterface $billing, string $email): Customer
    {
        [$street1, $street2] = $this->extractStreetLines($billing);

        return new Customer([
            'FirstName' => (string) $billing->getFirstname(),
            'LastName' => (string) $billing->getLastname(),
            'Email' => $email,
            'Phone' => (string) $billing->getTelephone(),
            'Street1' => $street1,
            'Street2' => $street2,
            'City' => (string) $billing->getCity(),
            'State' => $this->resolveEwayBillingStateForOrder($order),
            'PostalCode' => (string) $billing->getPostcode(),
            'Country' => $this->resolveEwayCountryCode($billing),
        ]);
    }

    /**
     * Build eWAY shipping address from order
     *
     * EWAY Responsive Shared Page uses ShippingAddress for delivery-derived fields on the hosted form.
     *
     * @param OrderInterface $order
     * @return ShippingAddress
     * @throws LocalizedException
     */
    private function buildShippingAddress(OrderInterface $order): ShippingAddress
    {
        /** @var Order $order */
        $shipping = $order->getShippingAddress();
        $source = $shipping ?? $order->getBillingAddress();
        if ($source === null) {
            throw new LocalizedException(__('Order address is required for eWAY.'));
        }

        [$street1, $street2] = $this->extractStreetLines($source);

        return new ShippingAddress([
            'FirstName' => (string) $source->getFirstname(),
            'LastName' => (string) $source->getLastname(),
            'Street1' => $street1,
            'Street2' => $street2,
            'City' => (string) $source->getCity(),
            'State' => $this->resolveEwayShippingStateForOrder($order),
            'PostalCode' => (string) $source->getPostcode(),
            'Country' => $this->resolveEwayCountryCode($source),
            'Phone' => (string) $source->getTelephone(),
            'Email' => (string) $order->getCustomerEmail(),
            'ShippingMethod' => ShippingMethod::UNKNOWN,
        ]);
    }

    /**
     * Extract first two street lines from address
     *
     * @param OrderAddressInterface $address
     * @return array{0: string, 1: string}
     */
    private function extractStreetLines(OrderAddressInterface $address): array
    {
        $streets = $address->getStreet() ?? [];
        $street1 = isset($streets[0]) ? trim((string) $streets[0]) : '';
        $street2 = isset($streets[1]) ? trim((string) $streets[1]) : '';
        if ($street2 === '' && count($streets) > 2) {
            $street2 = trim((string) ($streets[2] ?? ''));
        }
        if ($street1 === '') {
            $street1 = implode(', ', array_filter(array_map('trim', $streets)));
        }

        return [$street1, $street2];
    }

    /**
     * Resolve eWAY billing state code from order
     *
     * EWAY expects State as a province code (e.g. NSW, CA), not the full region name.
     *
     * @param OrderInterface $order
     * @return string
     * @link https://go.eway.io/s/article/eWAY-Rapid-API-Customer-Object
     */
    private function resolveEwayBillingStateForOrder(OrderInterface $order): string
    {
        $billing = $order->getBillingAddress();
        if ($billing === null) {
            return '';
        }

        $state = $this->resolveEwayStateCodeFromAddress($billing);
        if ($state !== '') {
            return $state;
        }

        /** @var Order $order */
        $shipping = $order->getShippingAddress();
        if ($shipping !== null) {
            return $this->resolveEwayStateCodeFromAddress($shipping);
        }

        return '';
    }

    /**
     * Resolve eWAY shipping state code from order
     *
     * Shipping state for Transaction.ShippingAddress (prefer order shipping, then billing).
     *
     * @param OrderInterface $order
     * @return string
     */
    private function resolveEwayShippingStateForOrder(OrderInterface $order): string
    {
        /** @var Order $order */
        $shipping = $order->getShippingAddress();
        if ($shipping !== null) {
            $state = $this->resolveEwayStateCodeFromAddress($shipping);
            if ($state !== '') {
                return $state;
            }
        }

        $billing = $order->getBillingAddress();

        return $billing !== null ? $this->resolveEwayStateCodeFromAddress($billing) : '';
    }

    /**
     * Resolve ISO region/province code for eWAY from a single address
     *
     * @param OrderAddressInterface $address
     * @return string
     */
    private function resolveEwayStateCodeFromAddress(OrderAddressInterface $address): string
    {
        $countryId = strtoupper(trim((string) $address->getCountryId()));

        $regionCode = $this->resolveRegionCodeFromDirectoryId((int) $address->getRegionId(), $countryId);
        if ($regionCode === '') {
            $regionCode = trim((string) $address->getRegionCode());
        }

        $regionLabel = trim((string) $address->getRegion());
        if ($regionCode === '' && $countryId !== '' && $regionLabel !== '') {
            $regionCode = $this->lookupDirectoryRegionCode($regionLabel, $countryId);
        }

        if ($regionCode === '') {
            $regionCode = $regionLabel;
        }

        return $this->stripIso3166CountryPrefix($regionCode, $countryId);
    }

    /**
     * Resolve region code from directory by region ID
     *
     * Region code from directory row when checkout persisted region_id (skip if load fails or country
     * mismatches).
     *
     * @param int $regionId
     * @param string $countryId
     * @return string
     */
    private function resolveRegionCodeFromDirectoryId(int $regionId, string $countryId): string
    {
        if ($regionId <= 0) {
            return '';
        }

        $region = $this->regionFactory->create();
        $this->regionResource->load($region, $regionId);
        if (!$region->getId()) {
            return '';
        }

        $rowCountry = strtoupper(trim((string) $region->getCountryId()));
        if ($rowCountry !== '' && $rowCountry !== $countryId) {
            return '';
        }

        return trim((string) $region->getCode());
    }

    /**
     * Lookup directory region code by region label and country
     *
     * Resolve directory region code from address region text: code column first, then
     * localized/default name.
     *
     * @param string $regionLabel
     * @param string $countryId
     * @return string
     */
    private function lookupDirectoryRegionCode(string $regionLabel, string $countryId): string
    {
        $region = $this->regionFactory->create();
        $this->regionResource->loadByCode($region, $regionLabel, $countryId);
        if (!$region->getId()) {
            $this->regionResource->loadByName($region, $regionLabel, $countryId);
        }

        return $region->getId() ? trim((string) $region->getCode()) : '';
    }

    /**
     * Resolve eWAY country code from address
     *
     * EWAY Customer.Country must be lowercase ISO 3166-1 alpha-2 (e.g. au).
     *
     * @param OrderAddressInterface $address
     * @return string
     */
    private function resolveEwayCountryCode(OrderAddressInterface $address): string
    {
        $country = strtolower(trim((string) $address->getCountryId()));

        return strlen($country) === 2 ? $country : '';
    }

    /**
     * Strip ISO 3166-2 country prefix from region code
     *
     * Magento/Dynamic import may store "AU-NSW"; eWAY samples use "NSW".
     *
     * @param string $regionCode
     * @param string $countryUpper
     * @return string
     */
    private function stripIso3166CountryPrefix(string $regionCode, string $countryUpper): string
    {
        $regionCode = trim($regionCode);
        if ($regionCode === '' || $countryUpper === '') {
            return $regionCode;
        }

        $prefix = $countryUpper . '-';
        if (str_starts_with(strtoupper($regionCode), $prefix)) {
            return substr($regionCode, strlen($prefix));
        }

        return $regionCode;
    }

    /**
     * Build eWAY payment object from order
     *
     * @param OrderInterface $order
     * @return EwayPayment
     */
    private function buildPayment(OrderInterface $order): EwayPayment
    {
        // eWAY Payment.CurrencyCode must be ISO 4217 alphabetic (e.g. AUD). Numeric codes cause V6018.
        $currency = strtoupper(trim((string) $order->getOrderCurrencyCode()));
        if ($currency === '' || strlen($currency) !== 3) {
            $currency = 'AUD';
        }

        return new EwayPayment([
            'TotalAmount' => $this->toEwayMinorUnits((float) $order->getGrandTotal(), $currency),
            'CurrencyCode' => $currency,
            'InvoiceNumber' => (string) $order->getIncrementId(),
            'InvoiceReference' => (string) $order->getIncrementId(),
            'InvoiceDescription' => (string) __('Order %1', $order->getIncrementId()),
        ]);
    }

    /**
     * Convert amount to eWAY minor units (backward compatible default AUD = cents)
     *
     * @param float $amount
     * @return int
     */
    public function toEwayCents(float $amount): int
    {
        return $this->toEwayMinorUnits($amount, 'AUD');
    }

    /**
     * Convert amount to eWAY minor units based on currency
     *
     * EWAY TotalAmount is in the smallest currency unit (cents for AUD/USD/EUR; whole units for JPY,
     * etc.)
     *
     * @param float $amount
     * @param string $currencyUpper
     * @return int
     */
    private function toEwayMinorUnits(float $amount, string $currencyUpper): int
    {
        if ($this->isZeroDecimalCurrency($currencyUpper)) {
            return (int) round($amount);
        }

        return (int) round($amount * 100);
    }

    /**
     * Check if currency has no subunit for typical e-commerce amounts
     *
     * @param string $currencyUpper
     * @return bool Whether the currency has no subunit for typical e-commerce amounts
     */
    private function isZeroDecimalCurrency(string $currencyUpper): bool
    {
        return in_array(
            $currencyUpper,
            [
                'BIF',
                'CLP',
                'DJF',
                'GNF',
                'JPY',
                'KMF',
                'KRW',
                'MGA',
                'PYG',
                'RWF',
                'UGX',
                'VND',
                'VUV',
                'XAF',
                'XOF',
                'XPF',
            ],
            true
        );
    }
}
