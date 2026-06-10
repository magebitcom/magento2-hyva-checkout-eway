<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Gateway\Http\Client;

use Eway\Rapid\Model\Response\RefundResponse;
use Magebit\EwayPayment\Model\Service\EwayClientService;
use Magento\Payment\Gateway\Http\ClientInterface;
use Magento\Payment\Gateway\Http\TransferInterface;
use InvalidArgumentException;

class RefundClient implements ClientInterface
{
    /**
     * @param EwayClientService $ewayClientService
     */
    public function __construct(
        private readonly EwayClientService $ewayClientService
    ) {
    }

    /**
     * Execute refund request via eWAY
     *
     * @param TransferInterface $transferObject
     * @return array{object: RefundResponse}
     */
    public function placeRequest(TransferInterface $transferObject): array
    {
        $body = $transferObject->getBody();
        if (!is_array($body)) {
            throw new InvalidArgumentException('eWAY refund: invalid transfer body.');
        }

        /** @var RefundResponse $response */
        $response = $this->ewayClientService->refund(
            (string) $body['transaction_id'],
            (int) $body['amount_cents'],
            (int) $body['store_id']
        );

        return ['object' => $response];
    }
}
