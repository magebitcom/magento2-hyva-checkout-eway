<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Controller\Payment;

use Magebit\EwayPayment\Api\EwayLoggerInterface;
use Magebit\EwayPayment\Model\Payment\AdditionalInformation;
use Magebit\EwayPayment\Model\Payment\TransparentRedirectField;
use Magebit\EwayPayment\Model\Service\EwayClientService;
use Magebit\EwayPayment\Model\Ui\ConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json as ResultJson;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Symfony\Component\HttpFoundation\Response as HttpStatus;
use Throwable;

/**
 * AJAX endpoint that creates an eWAY Transparent Redirect AccessCode for the current order
 *
 * Returns JSON with the FormActionURL + AccessCode the Alpine card form needs to build the
 * hidden HTML form that posts the card data straight to eWAY.
 */
class AccessCode implements HttpPostActionInterface
{
    /**
     * @param ResultFactory $resultFactory
     * @param RequestInterface $request
     * @param CheckoutSession $checkoutSession
     * @param OrderRepositoryInterface $orderRepository
     * @param EwayClientService $ewayClientService
     * @param EwayLoggerInterface $logger
     * @param FormKeyValidator $formKeyValidator
     */
    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly RequestInterface $request,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EwayClientService $ewayClientService,
        private readonly EwayLoggerInterface $logger,
        private readonly FormKeyValidator $formKeyValidator
    ) {
    }

    /**
     * Create an AccessCode and return JSON for the Alpine card form to build a hidden post
     *
     * @return ResultJson
     */
    public function execute(): ResultJson
    {
        /** @var ResultJson $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $order = null;

        try {
            if (!$this->formKeyValidator->validate($this->request)) {
                throw new LocalizedException(__('Invalid form key. Please refresh and try again.'));
            }

            $order = $this->checkoutSession->getLastRealOrder();
            if (!$order->getId()) {
                throw new NoSuchEntityException(__('No order found. Please try again.'));
            }
            /** @var Payment|null $payment */
            $payment = $order->getPayment();
            if ($payment === null || $payment->getMethod() !== ConfigProvider::CODE) {
                throw new LocalizedException(__('This payment method is not valid for your order.'));
            }
            if (!empty($payment->getAdditionalInformation(AdditionalInformation::TRANSACTION_ID))) {
                throw new LocalizedException(__('This order has already been paid.'));
            }
            if ($order->getState() === Order::STATE_CANCELED) {
                throw new LocalizedException(__('This order has been cancelled.'));
            }

            $data = $this->ewayClientService->beginTransparentRedirectForOrder($order);
            $this->orderRepository->save($order);

            return $result->setData([
                'formActionUrl' => $data['form_action_url'],
                'accessCode' => $data['access_code'],
                'fieldNames' => [
                    'accessCode' => TransparentRedirectField::ACCESS_CODE,
                    'name' => TransparentRedirectField::CARD_NAME,
                    'number' => TransparentRedirectField::CARD_NUMBER,
                    'expiryMonth' => TransparentRedirectField::CARD_EXPIRY_MONTH,
                    'expiryYear' => TransparentRedirectField::CARD_EXPIRY_YEAR,
                    'cvn' => TransparentRedirectField::CARD_CVN,
                ],
            ]);
        } catch (NoSuchEntityException | LocalizedException $e) {
            $result->setHttpResponseCode(HttpStatus::HTTP_BAD_REQUEST);
            return $result->setData(['error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $this->logger->error('eWAY access code request failed', [
                'increment_id' => $order !== null ? (string) $order->getIncrementId() : '',
                'error' => $e->getMessage(),
            ]);
            $result->setHttpResponseCode(HttpStatus::HTTP_INTERNAL_SERVER_ERROR);
            return $result->setData([
                'error' => (string) __('Could not start payment. Please try again.'),
            ]);
        }
    }
}
