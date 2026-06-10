<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Model\Service;

use Eway\Rapid;
use Eway\Rapid\Model\Response\QueryAccessCodeResponse;
use Magebit\EwayPayment\Api\ConfigInterface;
use Magebit\EwayPayment\Api\EwayLoggerInterface;
use Magebit\EwayPayment\Model\Payment\AdditionalInformation;
use Magebit\EwayPayment\Model\Ui\ConfigProvider;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Throwable;

class PaymentCompletionService
{
    /**
     * @param ConfigInterface $config
     * @param EwayLoggerInterface $logger
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderManagementInterface $orderManagement
     * @param EwayClientService $ewayClientService
     */
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly EwayLoggerInterface $logger,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderManagementInterface $orderManagement,
        private readonly EwayClientService $ewayClientService
    ) {
    }

    /**
     * Apply eWAY AccessCode query result to the order (success or definitive failure)
     *
     * @param Order $order
     * @param QueryAccessCodeResponse $response
     * @param string $accessCode
     * @param bool $cancelOrderOnFailure When false (e.g. cron), only complete successful payments
     * @return bool True if payment was completed successfully
     * @throws LocalizedException
     */
    public function processAccessCodeForOrder(
        Order $order,
        QueryAccessCodeResponse $response,
        string $accessCode,
        bool $cancelOrderOnFailure = true
    ): bool {
        /** @var Payment|null $payment */
        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== ConfigProvider::CODE) {
            throw new LocalizedException(__('Invalid order for eWAY payment.'));
        }

        $storedCode = $payment->getAdditionalInformation(AdditionalInformation::ACCESS_CODE);
        $storedCode = is_string($storedCode) ? $storedCode : '';
        if (!empty($storedCode) && !hash_equals($storedCode, $accessCode)) {
            $this->logger->warning('eWAY AccessCode mismatch for order', [
                'increment_id' => $order->getIncrementId(),
            ]);
            throw new LocalizedException(__('Payment session is not valid for this order.'));
        }

        $incrementFromResponse = (string) ($response->InvoiceReference ?? $response->InvoiceNumber ?? '');
        if (!empty($incrementFromResponse) && $incrementFromResponse !== $order->getIncrementId()) {
            $this->logger->warning('eWAY invoice reference mismatch', [
                'order' => $order->getIncrementId(),
                'response' => $incrementFromResponse,
            ]);
            throw new LocalizedException(__('Payment confirmation does not match this order.'));
        }

        $existingTxn = $payment->getAdditionalInformation(AdditionalInformation::TRANSACTION_ID);
        $existingTxn = is_string($existingTxn) ? $existingTxn : '';
        if (!empty($existingTxn)) {
            return true;
        }

        if ($this->isTruthy($response->TransactionStatus)) {
            $this->markPaymentSuccess($order, $response);
            return true;
        }

        if ($cancelOrderOnFailure) {
            $this->markPaymentFailed($order, $response);
        }

        return false;
    }

    /**
     * Reconcile pending eWAY orders via AccessCode query (cron)
     *
     * @param Order $order
     * @return void
     */
    public function syncOrderIfPending(Order $order): void
    {
        /** @var Payment|null $payment */
        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== ConfigProvider::CODE) {
            return;
        }

        if (empty($payment->getAdditionalInformation(AdditionalInformation::TRANSACTION_ID))) {
            return;
        }

        $accessCode = $payment->getAdditionalInformation(AdditionalInformation::ACCESS_CODE);
        $accessCode = is_string($accessCode) ? $accessCode : '';
        if (empty($accessCode)) {
            return;
        }

        $storeId = (int) $order->getStoreId();

        try {
            $response = $this->ewayClientService->queryAccessCode($accessCode, $storeId);
            $this->processAccessCodeForOrder($order, $response, $accessCode, false);
        } catch (Throwable $e) {
            $this->logger->error('eWAY cron sync failed for order', [
                'increment_id' => $order->getIncrementId(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Mark payment as successful and update order state
     *
     * @param Order $order
     * @param QueryAccessCodeResponse $response
     * @return void
     */
    private function markPaymentSuccess(Order $order, QueryAccessCodeResponse $response): void
    {
        /** @var Payment|null $payment */
        $payment = $order->getPayment();
        if ($payment === null) {
            return;
        }

        $txnId = (string) $response->TransactionID;
        $payment->setAdditionalInformation(AdditionalInformation::TRANSACTION_ID, $txnId);
        $payment->setTransactionId($txnId);
        $payment->setLastTransId($txnId);
        $payment->setIsTransactionClosed(true);

        $amount = (float) $order->getBaseGrandTotal();
        try {
            $payment->registerCaptureNotification($amount, true);
        } catch (Throwable $e) {
            $this->logger->error('eWAY registerCaptureNotification failed; order marked paid with transaction id', [
                'increment_id' => $order->getIncrementId(),
                'error' => $e->getMessage(),
            ]);
        }

        $this->ensurePaidInvoicesHaveTransactionId($order, $txnId);

        $status = $this->config->getOrderStatus((int) $order->getStoreId());
        if ($order->getState() !== Order::STATE_PROCESSING) {
            $order->setState(Order::STATE_PROCESSING);
        }
        $order->setStatus($status);

        $message = __('eWAY payment successful. Transaction ID: %1', $txnId);
        $order->addCommentToStatusHistory((string) $message);

        $this->orderRepository->save($order);

        $this->logger->info('eWAY payment completed', [
            'increment_id' => $order->getIncrementId(),
            'transaction_id' => $txnId,
        ]);
    }

    /**
     * Ensure paid invoices have transaction ID for online refund button
     *
     * Magento hides the online refund button unless the invoice linked to the credit memo
     * has a transaction ID.
     *
     * @param Order $order
     * @param string $ewayTransactionId
     * @return void
     */
    private function ensurePaidInvoicesHaveTransactionId(Order $order, string $ewayTransactionId): void
    {
        /** @var Payment|null $payment */
        $payment = $order->getPayment();
        if ($payment === null) {
            return;
        }

        $txnId = (string) $payment->getLastTransId();
        if (empty($txnId)) {
            $txnId = $ewayTransactionId;
        }

        /** @var Invoice $invoice */
        foreach ($order->getInvoiceCollection() as $invoice) {
            if (!empty((string) $invoice->getTransactionId())) {
                continue;
            }
            if ((int) $invoice->getState() !== Invoice::STATE_PAID) {
                continue;
            }
            $invoice->setTransactionId($txnId);
            $order->addRelatedObject($invoice);
        }
    }

    /**
     * Mark payment as failed and cancel order
     *
     * @param Order $order
     * @param QueryAccessCodeResponse $response
     * @return void
     */
    private function markPaymentFailed(Order $order, QueryAccessCodeResponse $response): void
    {
        $codes = array_filter(array_map('trim', explode(',', (string) $response->ResponseMessage)));
        $messages = array_map(static fn (string $c): string => Rapid::getMessage($c), $codes);
        $detail = $messages !== [] ? implode(' ', $messages) : __('The payment was declined or cancelled.');

        $order->addCommentToStatusHistory((string) __('eWAY payment failed: %1', $detail));
        try {
            $this->orderRepository->save($order);
        } catch (Throwable $e) {
            $this->logger->warning('eWAY failed payment: could not save comment before cancel', [
                'increment_id' => $order->getIncrementId(),
            ]);
        }

        try {
            $entityId = $order->getEntityId();
            $this->orderManagement->cancel(is_numeric($entityId) ? (int) $entityId : 0);
        } catch (Throwable $e) {
            $this->logger->error('Could not cancel order after eWAY failure', [
                'increment_id' => $order->getIncrementId(),
                'error' => $e->getMessage(),
            ]);
        }

        $this->logger->warning('eWAY payment not successful', [
            'increment_id' => $order->getIncrementId(),
            'response' => (string) $response->ResponseMessage,
        ]);
    }

    /**
     * Check if value is truthy (true, 'true', 1, '1')
     *
     * @param mixed $value
     * @return bool
     */
    public function isTruthy(mixed $value): bool
    {
        return in_array($value, [true, 'true', 1, '1'], true);
    }
}
