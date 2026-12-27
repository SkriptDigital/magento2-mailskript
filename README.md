# MailSkript for Magento 2 (SkriptDigital_MailSkript)

Magento 2 module for merchants who use the MailSkript e-mail platform. It adds ONE REST endpoint that lets MailSkript write a person's
opt-out (unsubscribe link, hard bounce, spam complaint) back into Magento's `newsletter_subscriber` table, so the store stops treating
the address as subscribed.

- Unsubscribe only. The module has no subscribe, confirm or re-subscribe path: consent is never granted from outside.
- Safe by default: the route works only for an activated integration that has the "Newsletter sync" right (the module creates one for you, inactive until you click Activate).
- Needs only Magento core modules (Newsletter, Customer, Store, Backend, Config, Integration, Webapi, MessageQueue, MysqlMq). Works on a plain Luma store and on headless stores.
- No database changes (no new tables or columns).

## Requirements

- Magento Open Source or Adobe Commerce **2.4.4 or newer 2.4.x**, PHP **8.1 or newer** (use the PHP version Adobe lists for your Magento release).
- Running message queue consumers (cron `consumers_runner`, on by default).

| Magento | Status |
|---|---|
| 2.4.7-p8 | installation, integration setup and two-way unsubscribe sync with MailSkript verified |
| 2.4.4 - 2.4.6, 2.4.8, 2.4.9 | designed to work, not tested yet |

Please report problems with other releases in the issue tracker.

## Install with Composer (recommended)

Connect to the server where Magento runs (SSH), go to the Magento root folder (the one with `bin/magento`) and run the commands as the
Magento file system owner:

    composer require skriptdigital/module-mailskript
    bin/magento module:enable SkriptDigital_MailSkript
    bin/magento setup:upgrade

In production mode, then build the code and static files (use your store's locales):

    bin/magento setup:di:compile
    bin/magento setup:static-content:deploy tr_TR en_US

Finally:

    bin/magento cache:flush

`setup:upgrade` registers the queue and creates the (inactive) integration. Continue with "Set up the integration" below.

The package is public on [Packagist](https://packagist.org/packages/skriptdigital/module-mailskript); no extra repository or access key is needed for it.
If you deploy from git, commit `composer.json` and `composer.lock` after `composer require`, then run `composer install` on the server.

**Update:** `composer update skriptdigital/module-mailskript`, then the same `bin/magento` commands from `setup:upgrade` on.

**Remove:** `bin/magento module:disable SkriptDigital_MailSkript`, then `composer remove skriptdigital/module-mailskript` and `bin/magento setup:upgrade`.

### Without Composer

Copy the repository content to `app/code/SkriptDigital/MailSkript` and run the same commands from `module:enable` on. To remove it, disable the module and delete the folder.
Do not keep a copy in `app/code` next to the Composer package: Magento stops with "module already registered".

## Set up the integration (admin, no permission selection)

The module creates the integration for you. After `setup:upgrade` (see Install with Composer):

1. System > Extensions > Integrations: the entry **SkriptDigital MailSkript** is listed (status Inactive). Click **Activate**, review the list of access rights, click **Allow**.
   Magento shows four values (Consumer Key, Consumer Secret, Access Token, Access Token Secret). Copy them.
2. Paste the four values into the MailSkript panel (your store's connection). Authentication is OAuth 1.0a (HMAC-SHA256) signed with those four values; the access
   token is NOT sent as a bearer token, so "Allow OAuth Access Tokens to be used as standalone Bearer tokens" (Stores > Configuration > Services > OAuth) can stay off.
3. Rate limit (not part of the module, set it before going live): limit the path `/rest/V1/mailskript/newsletter/sync` in your web server (for nginx
   about `limit_req` 2 r/s, burst 10; MailSkript sends one request per second) or in your CDN / WAF.
4. Make sure the queue consumer runs: `bin/magento queue:consumers:list` shows `skriptdigital_mailskript_unsubscribe_mail`. If your `app/etc/env.php`
   sets `cron_consumers_runner/consumers`, add it there. Manual run: `bin/magento queue:consumers:start skriptdigital_mailskript_unsubscribe_mail --max-messages=1`.

The integration is NOT activated automatically and is created with exactly these access rights (`etc/integration.xml`): Customers (`Magento_Customer::customer`,
read the customer list), Stores (`Magento_Backend::store`, read websites and store views) and this module's "Newsletter sync" (`SkriptDigital_MailSkript::newsletter_sync`).
It never gets `Magento_Customer::manage` (create / edit / delete customers) or any other write right except the unsubscribe write-back.

Switch: Stores > Configuration > Skript Digital > MailSkript > Newsletter sync > "Enable unsubscribe write-back (REST)", config path
`skriptdigital_mailskript/newsletter/sync_enabled`, default **Yes**. This is safe because nobody can call the route without an activated integration that has the
"Newsletter sync" right; set it to No to make the route answer 404 for everybody.

**Name collision.** The integration is called exactly `SkriptDigital MailSkript`. Magento refuses two integrations with the same name, so if you already created a manual
integration with exactly that name, `setup:upgrade` fails; rename or delete the manual one first. Integrations with other names (for example "MailSkript") do not collide
and keep working; they can stay next to it or be replaced after the new values are pasted into MailSkript. The config-based integration cannot be edited or deleted in the admin
(its name and rights come from the module); to change rights, edit `etc/integration.xml` and run `setup:upgrade`.

Rollback: set the switch to No, or deactivate / disable the module.

## The endpoint

`POST https://<your store>/rest/V1/mailskript/newsletter/sync`, `Content-Type: application/json`:

    {"items":[{"event_id":"2f1c0c8e-4b7a-4d55-9a0e-6f3c2d1b9a10","email":"ayse@example.com","website_id":1,
      "action":"unsubscribe","reason":"unsubscribe","occurred_at":"2026-12-27T09:14:03Z","channel":"email"}]}

0 to 20 items, exactly these 7 fields per item.

| field | rule |
|---|---|
| `event_id` | lower case UUID (the MailSkript event id) |
| `email` | at most 254 characters, trimmed and lower-cased by the server |
| `website_id` | an existing Magento website id; 0 or unknown = `invalid` |
| `action` | `unsubscribe` |
| `reason` | `unsubscribe`, `bounce` or `complaint` |
| `occurred_at` | ISO-8601 with offset or `Z`; not more than 5 minutes in the future |
| `channel` | `email` |

Answer 200, one entry per item in the same order, nothing else: `[{"event_id":"...","result":"applied"}]`. `{"items":[]}` answers `[]` and writes nothing (use it as a probe).

| result | meaning |
|---|---|
| `applied` | at least one subscriber row of that website was moved to Unsubscribed |
| `noop` | already unsubscribed, or no subscriber row in that website (merged on purpose, so the endpoint cannot be used to find out which addresses exist; the system log keeps the difference) |
| `conflict_newer` | a Subscribed / Not active / Unconfirmed row changed after `occurred_at` (the person subscribed again later): nothing was touched |
| `invalid` | the item failed validation (the log names the field, never the value) |

HTTP: 400 more than 20 items, malformed body or wrong types (Magento's own validation, also while the switch is off); 401 token invalid or missing
the resource; 404 switch off; 500 infrastructure failure in the middle of a batch (rows done before stay done; resend the whole batch, done items answer `noop`).

## What it does per item

1. Looks up the rows of that website: `(subscriber_email = :email OR customer_id = :customer) AND store_id IN (store views of the website)`, in ONE query.
   Rows without a store view and rows of other websites are never touched. Guests and registered customers are handled the same way.
2. No row, or only Unsubscribed rows: `noop`. Otherwise, if any Subscribed / Not active / Unconfirmed row has `change_status_at` strictly after
   `occurred_at` (UTC, no clock margin): `conflict_newer`.
3. Every Subscribed, Not active and Unconfirmed row is set to Unsubscribed and saved through the Magento model (`Model\Newsletter\UnsubscribeWriter`, one plain `save()`,
   no SQL, no outer transaction), so core and other modules' observers run as for an admin change. All of this runs under a lock per website and address (3 s wait; no lock = HTTP 500, the caller retries).
4. The store's own unsubscribe e-mail is QUEUED (never sent inside the request), at most one per item, only for a row of the requested address that was Subscribed and only for
   reason `unsubscribe` (not for `bounce` or `complaint`). The consumer re-reads the row and sends only if it is still Unsubscribed; mail errors are logged and ignored.
   Change the reason rule in `NewsletterSyncService::sendsStoreUnsubscribeMail()`.
5. One log line per item (event id, reason, occurred_at, website, subscriber ids, result). Never an e-mail address; exceptions are logged by class and code only.

## Extending: consent log or audit modules

Every row is written by `SkriptDigital\MailSkript\Model\Newsletter\UnsubscribeWriter::write($subscriber, $reason)`. A plugin on that method can wrap the save (for
example to set a "source" for a consent log). The class is public and not final on purpose. This module does not depend on any such module.

## Tests

Unit tests in `Test/Unit` (PHPUnit, no database): validator, stale guard, lookup query, service (status matrix, websites, locks, queue, privacy), queue consumer, etc/ wiring,
and a check that the module references no other vendor's module. Run with your usual `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/SkriptDigital/MailSkript/Test/Unit`.

Manual check on a test store (use a test address): probe `{"items":[]}` gives 200 `[]` (401 wrong token, 404 switch off); a Subscribed guest gives `applied` and shows Unsubscribed
in Marketing > Newsletter Subscribers; repeating gives `noop`; an unknown address gives `noop`; a bad field gives `invalid`; 21 items give 400; the same with a customer account.

## License

MIT, see [LICENSE](LICENSE).
