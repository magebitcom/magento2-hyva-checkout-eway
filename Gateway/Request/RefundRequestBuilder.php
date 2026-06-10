<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Gateway\Request;

use Magebit\EwayPayment\Model\Payment\AdditionalInformation;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use InvalidArgumentException;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\Order;

class RefundRequestBuilder implements BuilderInterface
{
    /**
     * Build refund request data
     *
     * @param array<mixed> $buildSubject
     * @return array{transaction_id: string, amount_cents: int, store_id: int}
     */
    public function build(array $buildSubject): array
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $payment = $paymentDO->getPayment();

        /** @var Payment $payment */
        $order = $payment->getOrder();
        if (!$order instanceof Order) {
            throw new InvalidArgumentException('Order not found for eWAY refund.');
        }

        $amount = SubjectReader::readAmount($buildSubject);
        $transactionId = $payment->getAdditionalInformation(AdditionalInformation::TRANSACTION_ID);
        $transactionId = is_string($transactionId) ? $transactionId : '';
        if ($transactionId === '') {
            throw new InvalidArgumentException('eWAY transaction ID missing; cannot refund online.');
        }

        $amountFloat = is_numeric($amount) ? (float) $amount : 0.0;

        return [
            'transaction_id' => $transactionId,
            'amount_cents' => (int) round($amountFloat * 100),
            'store_id' => (int) $order->getStoreId(),
        ];
    }
}
