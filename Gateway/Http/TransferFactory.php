<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Gateway\Http;

use Magento\Payment\Gateway\Http\TransferBuilder;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;
use Magento\Payment\Gateway\Http\TransferInterface;

/**
 * Builds the gateway transfer for the refund command.
 *
 * Refunds are executed by {@see \Magebit\EwayPayment\Gateway\Http\Client\RefundClient} via the eWAY Rapid
 * PHP SDK; Magento still requires a {@see TransferInterface}, so this factory only supplies the request
 * body (transaction id, amount, store). URI and HTTP method are not used for the outbound call.
 */
class TransferFactory implements TransferFactoryInterface
{
    /**
     * @param TransferBuilder $transferBuilder
     */
    public function __construct(
        private readonly TransferBuilder $transferBuilder
    ) {
    }

    /**
     * Create transfer object for gateway request
     *
     * @param array<mixed> $request
     * @return TransferInterface
     */
    public function create(array $request): TransferInterface
    {
        return $this->transferBuilder->setBody($request)->build();
    }
}
