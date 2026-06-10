<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Gateway\Response;

use Magento\Payment\Gateway\Response\HandlerInterface;

/**
 * Refund side-effects are handled by Magento core when the gateway command succeeds.
 */
class RefundHandler implements HandlerInterface
{
    /**
     * Handle refund response (no-op: Magento core handles side-effects)
     *
     * @param array<mixed> $handlingSubject
     * @param array<mixed> $response
     * @return void
     */
    public function handle(array $handlingSubject, array $response): void
    {
        unset($handlingSubject, $response);
    }
}
