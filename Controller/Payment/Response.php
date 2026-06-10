<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Controller\Payment;

use Magebit\EwayPayment\Model\Service\EwayClientService;
use Magebit\EwayPayment\Model\Service\PaymentCompletionService;
use Magebit\EwayPayment\Model\Ui\ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect as ResultRedirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Throwable;
use Magento\Sales\Model\Order;

class Response implements HttpGetActionInterface
{
    /**
     * @param ResultFactory $resultFactory
     * @param RequestInterface $request
     * @param CheckoutSession $checkoutSession
     * @param OrderRepositoryInterface $orderRepository
     * @param EncryptorInterface $encryptor
     * @param EwayClientService $ewayClientService
     * @param PaymentCompletionService $paymentCompletionService
     * @param MessageManagerInterface $messageManager
     */
    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly RequestInterface $request,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EncryptorInterface $encryptor,
        private readonly EwayClientService $ewayClientService,
        private readonly PaymentCompletionService $paymentCompletionService,
        private readonly MessageManagerInterface $messageManager
    ) {
    }

    /**
     * Customer return URL after eWAY Transparent Redirect
     *
     * @return ResultRedirect
     */
    public function execute(): ResultRedirect
    {
        /** @var ResultRedirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('hyva_checkout/index/index');

        $accessCode = $this->request->getParam('AccessCode');
        $accessCode = is_string($accessCode) ? $accessCode : '';
        $encryptedOrderId = $this->request->getParam('e');
        $encryptedOrderId = is_string($encryptedOrderId) ? $encryptedOrderId : '';

        if ($accessCode === '' || $encryptedOrderId === '') {
            $this->messageManager->addErrorMessage((string) __('Payment was not completed.'));

            return $redirect;
        }

        try {
            $decrypted = $this->encryptor->decrypt(urldecode($encryptedOrderId));
            if (!is_numeric($decrypted)) {
                throw new LocalizedException(__('Invalid payment return payload.'));
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect;
        } catch (Throwable $e) {
            $this->messageManager->addErrorMessage((string) __('Payment return could not be verified.'));
            return $redirect;
        }
        try {

            /** @var Order $order */
            $order = $this->orderRepository->get((int) $decrypted);
            $payment = $order->getPayment();
            if ($payment === null || $payment->getMethod() !== ConfigProvider::CODE) {
                throw new LocalizedException(__('This order cannot be completed with eWAY.'));
            }

            $storeId = (int) $order->getStoreId();
            $queryResponse = $this->ewayClientService->queryAccessCode($accessCode, $storeId);

            $success = $this->paymentCompletionService->processAccessCodeForOrder(
                $order,
                $queryResponse,
                $accessCode
            );

            if ($success) {
                $this->checkoutSession->setLastRealOrderId($order->getIncrementId());
                $this->checkoutSession->setLastOrderId($order->getEntityId());
                if ($order->getQuoteId()) {
                    $this->checkoutSession->setLastSuccessQuoteId((int) $order->getQuoteId());
                }

                $redirect->setPath('checkout/onepage/success');

                return $redirect;
            }

            $this->checkoutSession->restoreQuote();
            $this->messageManager->addErrorMessage(
                (string) __('Your payment could not be completed. You can try again.')
            );
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage((string) __('We could not find your order. Please contact us.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect;
    }
}
