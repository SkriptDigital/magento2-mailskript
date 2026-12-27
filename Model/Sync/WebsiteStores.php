<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Sync;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Store view ids of a website (the admin store 0 is never among them). Own class because getStoreIds() is on
 * Magento\Store\Model\Website, not on WebsiteInterface.
 */
class WebsiteStores
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * @return int[]|null null = no such website
     */
    public function getStoreIds(int $websiteId): ?array
    {
        if ($websiteId <= 0) {
            return null;
        }
        try {
            $website = $this->storeManager->getWebsite($websiteId);
        } catch (NoSuchEntityException $e) {
            return null;
        }

        return array_values(array_filter(array_map('intval', (array) $website->getStoreIds()), static fn (int $id) => $id > 0));
    }
}
