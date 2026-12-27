<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Model\Newsletter;

use Magento\Newsletter\Model\Subscriber;

/**
 * The ONE place where the sync endpoint writes a subscriber row: a plain save of the model (so every core observer and
 * every other module's observer sees the change, never SQL). Own class, public and not final, so that another module can
 * add behaviour around the save with a plugin (e.g. a consent log that wants to know why the row changed) without this
 * module knowing it. Plain `save()`, no transaction: observers on save_commit_after must run inside this call.
 *
 * $reason is one of Model\Reason::ALL. The status has already been set to UNSUBSCRIBED by the caller.
 */
class UnsubscribeWriter
{
    /**
     * @param Subscriber $subscriber loaded model with subscriber_status already set to 3
     * @param string $reason unsubscribe | bounce | complaint
     */
    public function write(Subscriber $subscriber, string $reason): void
    {
        $subscriber->save();
    }
}
