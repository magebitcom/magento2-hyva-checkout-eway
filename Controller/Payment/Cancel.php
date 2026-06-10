<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Controller\Payment;

use Magebit\EwayPayment\Model\Payment\AdditionalInformation;
use Magebit\EwayPayment\Model\Ui\ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect as ResultRedirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Throwable;
use Magento\Framework\Phrase;
use Magento\Sales\Model\Order\Payment;

/**
 * Customer cancelled payment on eWAY Responsive Shared Page — cancel pending order and reactivate quote.
 */
class Cancel implements HttpGetActionInterface
{
    /**
     * @param ResultFactory $resultFactory
     * @param CheckoutSession $checkoutSession
     * @param OrderRepositoryInterface $orderRepository
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param OrderManagementInterface $orderManagement
     * @param MessageManagerInterface $messageManager
     */
    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        private readonly OrderManagementInterface $orderManagement,
        private readonly MessageManagerInterface $messageManager
    ) {
    }

    /**
     * Handle customer cancellation of eWAY payment
     *
     * @return ResultRedirect
     */
    public function execute(): ResultRedirect
    {
        /** @var ResultRedirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('hyva_checkout/index/index');

        try {
            $incrementId = $this->checkoutSession->getLastRealOrderId();
            if (!$incrementId) {
                return $this->handleCancelReturn($redirect);
            }

            $criteria = $this->searchCriteriaBuilderFactory->create()
                ->addFilter('increment_id', $incrementId, 'eq')
                ->setPageSize(1)
                ->create();
            $items = $this->orderRepository->getList($criteria)->getItems();
            /** @var Order|null $order */
            $order = array_shift($items);
            if ($order === null) {
                return $this->handleCancelReturn($redirect);
            }

            /** @var Payment|null $payment */
            $payment = $order->getPayment();
            if ($payment === null || $payment->getMethod() !== ConfigProvider::CODE) {
                return $this->handleCancelReturn($redirect);
            }

            if (empty($payment->getAdditionalInformation(AdditionalInformation::TRANSACTION_ID))) {
                return $this->handleCancelReturn(
                    $redirect,
                    __('This order was already paid. If you need help, please contact us.')
                );
            }

            if (!$this->isOrderCancellable($order)) {
                return $this->handleCancelReturn($redirect);
            }

            $order->addCommentToStatusHistory((string) __('Customer cancelled payment on eWAY.'));
            $this->orderRepository->save($order);
            $entityId = $order->getEntityId();
            $this->orderManagement->cancel(is_numeric($entityId) ? (int) $entityId : 0);

            $this->checkoutSession->restoreQuote();
            $this->messageManager->addSuccessMessage(
                (string) __(
                    'Payment was cancelled. Your cart has been restored — you can try again when ready.'
                )
            );
        } catch (NoSuchEntityException | LocalizedException) {
            $this->messageManager->addErrorMessage(
                (string) __('Something went wrong. Please return to checkout and try again.')
            );
            $this->checkoutSession->restoreQuote();
        } catch (Throwable) {
            $this->messageManager->addErrorMessage(
                (string) __('Something went wrong. Please return to checkout and try again.')
            );
            $this->checkoutSession->restoreQuote();
        }

        return $redirect;
    }

    /**
     * Handle the common cancel return path: restore quote, add message, and return redirect
     *
     * @param ResultRedirect $redirect
     * @param Phrase|null $message
     * @return ResultRedirect
     */
    private function handleCancelReturn(ResultRedirect $redirect, ?Phrase $message = null): ResultRedirect
    {
        $this->checkoutSession->restoreQuote();
        $this->messageManager->addNoticeMessage((string) ($message ?? __('Payment was cancelled.')));

        return $redirect;
    }

    /**
     * Check if order can be cancelled
     *
     * Only cancel eWAY attempts that have not been paid or finalized.
     *
     * @param Order $order
     * @return bool
     */
    private function isOrderCancellable(Order $order): bool
    {
        $state = (string) $order->getState();

        return !in_array(
            $state,
            [
                Order::STATE_PROCESSING,
                Order::STATE_COMPLETE,
                Order::STATE_CLOSED,
                Order::STATE_CANCELED,
            ],
            true
        );
    }
}
