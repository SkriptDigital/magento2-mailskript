<?php
declare(strict_types=1);

namespace SkriptDigital\MailSkript\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * etc/ wiring of POST /V1/mailskript/newsletter/sync: route, ACL leaf, preferences, flag, sources, webapi docblock rules.
 */
class EtcTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function aclTree(): array
    {
        $xml = simplexml_load_file($this->root() . '/etc/acl.xml');
        $nodes = [];
        $walk = function (\SimpleXMLElement $node, ?string $parent) use (&$walk, &$nodes): void {
            foreach ($node->resource as $child) {
                $id = (string) $child['id'];
                $nodes[$id] = ['parent' => $parent, 'children' => count($child->resource)];
                $walk($child, $id);
            }
        };
        $walk($xml->acl->resources, null);

        return $nodes;
    }

    public function testRouteIsOnePostWithOnlyTheNewLeafResource(): void
    {
        $xml = simplexml_load_file($this->root() . '/etc/webapi.xml');
        self::assertCount(1, $xml->route);
        $route = $xml->route[0];
        self::assertSame('/V1/mailskript/newsletter/sync', (string) $route['url']);
        self::assertSame('POST', (string) $route['method']);
        self::assertSame(\SkriptDigital\MailSkript\Api\NewsletterSyncInterface::class, (string) $route->service['class']);
        self::assertSame('sync', (string) $route->service['method']);
        self::assertTrue(method_exists(\SkriptDigital\MailSkript\Api\NewsletterSyncInterface::class, 'sync'));
        self::assertCount(1, $route->resources->resource);
        self::assertSame('SkriptDigital_MailSkript::newsletter_sync', (string) $route->resources->resource[0]['ref']);
    }

    public function testEveryWebapiResourceExistsInAclAndIsALeaf(): void
    {
        $tree = $this->aclTree();
        $xml = simplexml_load_file($this->root() . '/etc/webapi.xml');
        foreach ($xml->route as $route) {
            foreach ($route->resources->resource as $res) {
                $ref = (string) $res['ref'];
                self::assertArrayHasKey($ref, $tree);
                self::assertSame(0, $tree[$ref]['children'], $ref . ' must be a leaf: a parent node would grant its children too');
            }
        }
        self::assertSame('SkriptDigital_MailSkript::mailskript', $tree['SkriptDigital_MailSkript::newsletter_sync']['parent']);
    }

    public function testSyncLeafIsNotUnderAnyNodeAnotherRouteOrConfigUses(): void
    {
        // no other webapi route may use a parent of the leaf (that would also grant the sync)
        $tree = $this->aclTree();
        $ancestors = [];
        for ($p = $tree['SkriptDigital_MailSkript::newsletter_sync']['parent']; $p !== null; $p = $tree[$p]['parent'] ?? null) {
            $ancestors[] = $p;
        }
        $xml = simplexml_load_file($this->root() . '/etc/webapi.xml');
        foreach ($xml->route as $route) {
            foreach ($route->resources->resource as $res) {
                self::assertFalse(in_array((string) $res['ref'], $ancestors, true), (string) $res['ref']);
            }
        }
    }

    public function testPreferencesExistAndImplementTheirInterfaces(): void
    {
        $di = simplexml_load_file($this->root() . '/etc/di.xml');
        $found = [];
        foreach ($di->preference as $pref) {
            $for = (string) $pref['for'];
            if (str_contains($for, 'NewsletterSync')) {
                $found[$for] = (string) $pref['type'];
            }
        }
        self::assertSame([
            'SkriptDigital\MailSkript\Api\NewsletterSyncInterface' => 'SkriptDigital\MailSkript\Model\Sync\NewsletterSyncService',
            'SkriptDigital\MailSkript\Api\Data\NewsletterSyncItemInterface' => 'SkriptDigital\MailSkript\Model\Sync\SyncItem',
            'SkriptDigital\MailSkript\Api\Data\NewsletterSyncResultInterface' => 'SkriptDigital\MailSkript\Model\Sync\SyncResult',
        ], $found);
        foreach ($found as $interface => $class) {
            self::assertTrue(interface_exists($interface), $interface);
            self::assertTrue(class_exists($class), $class);
            self::assertTrue(is_subclass_of($class, $interface), $class);
        }
    }

    public function testFlagDefaultsToOnIsInTheAdminFormAtDefaultScopeOnly(): void
    {
        $config = simplexml_load_file($this->root() . '/etc/config.xml');
        self::assertSame('1', (string) $config->default->skriptdigital_mailskript->newsletter->sync_enabled); // safe: needs an activated integration with the resource
        self::assertSame('skriptdigital_mailskript/newsletter/sync_enabled', \SkriptDigital\MailSkript\Model\Config::SYNC_ENABLED);
        $system = simplexml_load_file($this->root() . '/etc/adminhtml/system.xml');
        $fields = $system->xpath('//section[@id="skriptdigital_mailskript"]/group[@id="newsletter"]/field[@id="sync_enabled"]');
        self::assertCount(1, $fields);
        self::assertSame('1', (string) $fields[0]['showInDefault']);
        self::assertSame('0', (string) $fields[0]['showInWebsite']);
        self::assertSame('0', (string) $fields[0]['showInStore']);
        // the admin section is guarded by the module's own config resource, which exists in the ACL
        self::assertTrue(isset($this->aclTree()[(string) $system->system->section->resource]));
    }

    public function testConfigBasedIntegrationHasTheNarrowestResourcesAndNoManage(): void
    {
        // Magento 2.4 reads config-based integrations from etc/integration.xml only
        $file = $this->root() . '/etc/integration.xml';
        $raw = (string) file_get_contents($file);
        $xml = simplexml_load_file($file);
        self::assertStringContainsString('Magento_Integration:etc/integration/integration_file.xsd', $raw);
        self::assertSame('config', $xml->getName());
        self::assertCount(1, $xml->integration);
        self::assertSame('SkriptDigital MailSkript', (string) $xml->integration['name']);
        self::assertSame('hello@mailskript.com', (string) $xml->integration->email);
        $resources = [];
        foreach ($xml->integration->resources->resource as $r) {
            $resources[] = (string) $r['name'];
        }
        self::assertSame(['Magento_Customer::customer', 'Magento_Backend::store', 'SkriptDigital_MailSkript::newsletter_sync'], $resources);
        foreach (['<endpoint_url', '<identity_link_url'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, preg_replace('/<!--.*?-->/s', '', $raw), $forbidden);
        }
        self::assertTrue(isset($this->aclTree()['SkriptDigital_MailSkript::newsletter_sync']));
    }

    public function testNoMailConfigAndNoSecondFlag(): void
    {
        $config = (string) file_get_contents($this->root() . '/etc/config.xml');
        self::assertSame(1, substr_count($config, '<sync_enabled>'));
        self::assertSame(1, substr_count($config, '<newsletter>'));
        self::assertStringNotContainsString('mail', str_replace('mailskript', '', $config));
    }

    public function testModuleDependsOnlyOnCoreAndNeverNamesAnotherVendorsModule(): void
    {
        $xml = simplexml_load_file($this->root() . '/etc/module.xml');
        self::assertSame('SkriptDigital_MailSkript', (string) $xml->module['name']);
        $names = [];
        foreach ($xml->module->sequence->module as $m) {
            $names[] = (string) $m['name'];
            self::assertStringStartsWith('Magento_', (string) $m['name']);
        }
        foreach (['Magento_Integration', 'Magento_Newsletter', 'Magento_Customer', 'Magento_Store', 'Magento_Backend', 'Magento_Config', 'Magento_Webapi', 'Magento_MessageQueue', 'Magento_MysqlMq'] as $required) {
            self::assertTrue(in_array($required, $names, true), $required);
        }
        $composer = json_decode((string) file_get_contents($this->root() . '/composer.json'), true);
        self::assertSame('skriptdigital/module-mailskript', $composer['name']);
        self::assertSame('magento2-module', $composer['type']);
        foreach (array_keys($composer['require']) as $dep) {
            self::assertTrue($dep === 'php' || str_starts_with($dep, 'magento/'), $dep);
        }
    }

    public function testNoReferenceToTheOtherVendorsModulesAnywhereInTheModule(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root(), \FilesystemIterator::SKIP_DOTS));
        $count = 0;
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $count++;
            self::assertSame(0, preg_match('/magento' . 'teknik/i', (string) file_get_contents($file->getPathname())), $file->getPathname());
        }
        self::assertTrue($count > 20);
    }

    public function testQueueNamesAreOwnedByThisModule(): void
    {
        foreach (['queue_consumer', 'queue_publisher', 'queue_topology', 'communication'] as $f) {
            $x = (string) file_get_contents($this->root() . '/etc/' . $f . '.xml');
            self::assertStringContainsString('skriptdigital', $x, $f);
        }
    }

    public function testWebapiDocblocksUseFullyQualifiedNames(): void
    {
        $api = (string) file_get_contents($this->root() . '/Api/NewsletterSyncInterface.php');
        self::assertStringContainsString('@param \SkriptDigital\MailSkript\Api\Data\NewsletterSyncItemInterface[] $items', $api);
        self::assertStringContainsString('@return \SkriptDigital\MailSkript\Api\Data\NewsletterSyncResultInterface[]', $api);
        foreach (['NewsletterSyncItemInterface', 'NewsletterSyncResultInterface'] as $name) {
            $code = (string) file_get_contents($this->root() . '/Api/Data/' . $name . '.php');
            preg_match_all('/@(?:param|return)\s+(\S+)/', $code, $m);
            foreach ($m[1] as $type) {
                self::assertTrue(in_array($type, ['string', 'int', '$this'], true), $name . ' ' . $type);
            }
        }
        $item = new \ReflectionClass(\SkriptDigital\MailSkript\Api\Data\NewsletterSyncItemInterface::class);
        $names = array_map(static fn (\ReflectionMethod $m) => $m->getName(), $item->getMethods());
        foreach (['EventId', 'Email', 'WebsiteId', 'Action', 'Reason', 'OccurredAt', 'Channel'] as $field) {
            self::assertTrue(in_array('get' . $field, $names, true) && in_array('set' . $field, $names, true), $field);
        }
        self::assertSame(14, count($names)); // exactly the 7 fields
        foreach ((new \ReflectionClass(\SkriptDigital\MailSkript\Model\Sync\SyncItem::class))->getMethods() as $method) {
            self::assertFalse((string) $method->getReturnType() !== '' && $method->class === \SkriptDigital\MailSkript\Model\Sync\SyncItem::class, 'no PHP return types on webapi DTOs');
        }
    }

    public function testUnsubscribeMailQueueWiring(): void
    {
        $topic = \SkriptDigital\MailSkript\Model\Queue\UnsubscribeMailPublisher::TOPIC;
        self::assertSame('skriptdigital.mailskript.unsubscribe.mail', $topic);
        $request = null;
        foreach (simplexml_load_file($this->root() . '/etc/communication.xml')->topic as $t) {
            if ((string) $t['name'] === $topic) {
                $request = (string) $t['request'];
            }
        }
        self::assertSame(\SkriptDigital\MailSkript\Api\Data\UnsubscribeMailMessageInterface::class, $request);

        $consumer = null;
        foreach (simplexml_load_file($this->root() . '/etc/queue_consumer.xml')->consumer as $c) {
            if ((string) $c['name'] === 'skriptdigital_mailskript_unsubscribe_mail') {
                $consumer = $c;
            }
        }
        self::assertTrue($consumer !== null);
        self::assertSame('db', (string) $consumer['connection']);
        [$class, $method] = explode('::', (string) $consumer['handler']);
        self::assertTrue(method_exists($class, $method));
        $queue = (string) $consumer['queue'];
        self::assertTrue(strlen($queue) <= 64);

        $exchange = simplexml_load_file($this->root() . '/etc/queue_topology.xml')->exchange;
        $bound = false;
        foreach ($exchange->binding as $b) {
            if ((string) $b['topic'] === $topic) {
                self::assertSame($queue, (string) $b['destination']);
                $bound = true;
            }
        }
        self::assertTrue($bound);
        $published = false;
        foreach (simplexml_load_file($this->root() . '/etc/queue_publisher.xml')->publisher as $p) {
            if ((string) $p['topic'] === $topic) {
                self::assertSame('db', (string) $p->connection['name']);
                self::assertSame((string) $exchange['name'], (string) $p->connection['exchange']);
                $published = true;
            }
        }
        self::assertTrue($published);
        self::assertSame(1, count(simplexml_load_file($this->root() . '/etc/queue_consumer.xml')->consumer));
    }

    public function testNoExceptionMessageIsLoggedByTheSyncCode(): void
    {
        foreach (array_merge(
            glob($this->root() . '/Model/Sync/*.php'),
            [$this->root() . '/Model/Queue/UnsubscribeMailConsumer.php', $this->root() . '/Model/Queue/UnsubscribeMailPublisher.php']
        ) as $file) {
            self::assertStringNotContainsString('getMessage()', (string) file_get_contents($file), basename($file));
        }
    }

    public function testNoSchemaChange(): void
    {
        self::assertStringNotContainsString('mailskript', (string) file_get_contents($this->root() . '/etc/db_schema.xml'));
        self::assertStringNotContainsString('mailskript', (string) file_get_contents($this->root() . '/etc/db_schema_whitelist.json'));
    }
}
