<?php
/**
 * @author Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */

declare(strict_types=1);

namespace Magebit\EwayPayment\Cron;

use Magebit\EwayPayment\Api\ConfigInterface;
use Magebit\EwayPayment\Api\EwayLoggerInterface;
use Magebit\EwayPayment\Model\Service\PaymentCompletionService;
use Magebit\EwayPayment\Model\Ui\ConfigProvider;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Throwable;
use DateTimeImmutable;

class SyncTransactions
{
    /**
     * @param CollectionFactory $orderCollectionFactory
     * @param ConfigInterface $config
     * @param PaymentCompletionService $paymentCompletionService
     * @param EwayLoggerInterface $logger
     */
    public function __construct(
        private readonly CollectionFactory $orderCollectionFactory,
        private readonly ConfigInterface $config,
        private readonly PaymentCompletionService $paymentCompletionService,
        private readonly EwayLoggerInterface $logger
    ) {
    }

    /**
     * Re-query eWAY for pending orders (missed return URL, abandoned RSP, etc.)
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->isCronEnabled()) {
            return;
        }

        $hours = $this->config->getCronLookbackHours();
        $from = (new DateTimeImmutable())->modify(sprintf('-%d hours', $hours))->format('Y-m-d H:i:s');

        $collection = $this->orderCollectionFactory->create();
        $collection->addFieldToFilter('state', Order::STATE_PENDING_PAYMENT);
        $collection->addFieldToFilter('status', Order::STATE_PENDING_PAYMENT);
        $collection->addFieldToFilter('created_at', ['gteq' => $from]);
        $collection->getSelect()->join(
            ['sop' => $collection->getTable('sales_order_payment')],
            'main_table.entity_id = sop.parent_id',
            []
        );
        $collection->addFieldToFilter('sop.method', ConfigProvider::CODE);
        $collection->getSelect()->group('main_table.entity_id');

        $synced = 0;
        /** @var Order $order */
        foreach ($collection as $order) {
            if (!$this->config->isCronEnabled((int) $order->getStoreId())) {
                continue;
            }
            try {
                $this->paymentCompletionService->syncOrderIfPending($order);
                ++$synced;
            } catch (Throwable $e) {
                $this->logger->error('eWAY cron: error processing order', [
                    'increment_id' => $order->getIncrementId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($synced > 0) {
            $this->logger->info('eWAY cron sync batch finished', ['orders_checked' => $synced]);
        }
    }
}
