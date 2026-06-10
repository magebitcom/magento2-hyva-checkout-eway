<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Gateway\Validator;

use Eway\Rapid\Model\Response\RefundResponse;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterface;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;

class ResponseValidator extends AbstractValidator
{
    /**
     * @param ResultInterfaceFactory $resultFactory
     */
    public function __construct(
        private readonly ResultInterfaceFactory $resultFactory
    ) {
        parent::__construct($this->resultFactory);
    }

    /**
     * Validate eWAY refund response
     *
     * @param array<mixed> $validationSubject
     * @return ResultInterface
     */
    public function validate(array $validationSubject): ResultInterface
    {
        $response = SubjectReader::readResponse($validationSubject);
        $object = $response['object'] ?? null;

        if (!$object instanceof RefundResponse) {
            return $this->createResult(false, [__('eWAY refund failed.')]);
        }

        /**
         * The TransactionStatus property is not defined in the RefundResponse class signature
         * but is set dynamically by the SDK. Docs are inconsistent about the type.
         * @var mixed $transactionStatus
         */
        $transactionStatus = $object->TransactionStatus ?? null;
        $valid = in_array($transactionStatus, [true, 'true', 1, '1'], true);

        $fails = [];
        if (!$valid) {
            $msg = trim((string) ($object->ResponseMessage ?? ''));

            $fails[] = $msg
                ? __('eWAY refund failed: %1', $msg)
                : __('eWAY refund failed.');
        }

        return $this->createResult($valid, $fails);
    }
}
