<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Api;

/**
 * POST /V1/mailskript/newsletter/sync: MailSkript writes opt-outs (unsubscribe link, hard bounce, spam complaint) back into
 * newsletter_subscriber. Unsubscribe only, never a subscribe / confirm path. See the README.
 */
interface NewsletterSyncInterface
{
    /**
     * Unsubscribe the addresses of up to 20 consent events. One result per item, same order.
     *
     * @param \SkriptDigital\MailSkript\Api\Data\NewsletterSyncItemInterface[] $items
     * @return \SkriptDigital\MailSkript\Api\Data\NewsletterSyncResultInterface[]
     * @throws \Magento\Framework\Exception\NoSuchEntityException feature flag off (HTTP 404)
     * @throws \Magento\Framework\Webapi\Exception more than 20 items (HTTP 400)
     */
    public function sync(array $items);
}
