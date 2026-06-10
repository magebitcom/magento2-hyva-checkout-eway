<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Observer;

use Magebit\EwayPayment\Model\Payment\AdditionalInformation;
use Magebit\EwayPayment\Model\Ui\ConfigProvider;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;

class SetPendingPaymentOrderState implements ObserverInterface
{
    /**
     * After order placement, hold orders until eWAY confirms payment
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var Order|null $order */
        $order = $observer->getEvent()->getOrder();
        if ($order === null) {
            return;
        }

        /** @var Payment|null $payment */
        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== ConfigProvider::CODE) {
            return;
        }

        if (empty($payment->getAdditionalInformation(AdditionalInformation::TRANSACTION_ID))) {
            return;
        }

        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setStatus(Order::STATE_PENDING_PAYMENT);
    }
}
