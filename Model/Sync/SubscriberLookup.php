<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

use Magento\Newsletter\Model\ResourceModel\Subscriber\CollectionFactory;

/**
 * ONE query: (subscriber_email = :email OR customer_id = :cid) AND store_id IN (:store ids of the website).
 * Rows with store_id NULL / 0 can never match the IN list, so they stay untouched. Returns ids only: the service loads a
 * fresh model per id (TransitionRecorder::remember() reads getOrigData, which only a load fills).
 */
class SubscriberLookup
{
    public function __construct(private readonly CollectionFactory $collectionFactory)
    {
    }

    /**
     * @param int[] $storeIds
     * @return int[]
     */
    public function findIds(string $email, ?int $customerId, array $storeIds): array
    {
        $storeIds = array_values(array_unique(array_filter(array_map('intval', $storeIds), static fn (int $id) => $id > 0)));
        if ($storeIds === []) {
            return [];
        }
        $collection = $this->collectionFactory->create();
        if ($customerId !== null && $customerId > 0) {
            $collection->addFieldToFilter(
                ['subscriber_email', 'customer_id'],
                [['eq' => $email], ['eq' => $customerId]]
            );
        } else {
            $collection->addFieldToFilter('subscriber_email', ['eq' => $email]);
        }
        $collection->addFieldToFilter('store_id', ['in' => $storeIds]);

        return array_values(array_unique(array_map('intval', $collection->getAllIds())));
    }
}
