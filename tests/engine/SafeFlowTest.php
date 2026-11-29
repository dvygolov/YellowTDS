<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/TestDb.php';

final class SafeFlowTest extends TestCase
{
    private string $dbPath;
    private string $cacheRoot;
    private TestDb $db;

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $this->dbPath = sys_get_temp_dir() . '/ywb_safe_flow_' . $suffix . '.db';
        $this->cacheRoot = sys_get_temp_dir() . '/ywb_safe_flow_cache_' . $suffix;
        $GLOBALS['cloSettings']['cachingDir'] = $this->cacheRoot;
        $this->db = new TestDb($this->dbPath);
        $this->db->initSchema();
        $GLOBALS['db'] = $this->db;
        $ensure = new ReflectionMethod(Db::class, 'ensure_traffic_back_campaign');
        $ensure->setAccessible(true);
        $ensure->invoke($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->cleanup();
        $this->removeDirectory($this->cacheRoot);
    }

    public function testLegacyDomainOverridesMigrateBeforeGlobalSafeFlow(): void
    {
        $settings = $this->defaults();
        $settings['black']['flows'] = array_values(array_filter(
            $settings['flows'],
            static fn(array $flow): bool => $flow['type'] === 'offer'
        ));
        unset($settings['flows']);
        $settings['white'] = [
            'action' => 'error',
            'folders' => [],
            'redirect' => ['urls' => [], 'type' => 302],
            'curls' => [],
            'errorcodes' => [200, 404],
            'loadmode' => [],
            'domainfilter' => [
                'use' => true,
                'domains' => [[
                    'domain' => 'safe.example',
                    'action' => 'redirect',
                    'folders' => [],
                    'redirect' => ['urls' => ['https://safe.example/out'], 'type' => 307],
                    'curls' => [],
                    'errorcodes' => [],
                    'loadmode' => [],
                ]],
            ],
            'filters' => [
                'condition' => 'OR',
                'rules' => [[
                    'id' => 'country', 'field' => 'country', 'type' => 'string',
                    'input' => 'text', 'operator' => 'in', 'value' => 'RU,DE',
                ]],
            ],
        ];

        $normalized = Db::normalize_campaign_flow_settings($settings);

        $this->assertSame(['safe', 'safe', 'offer'], array_column($normalized['flows'], 'type'));
        $this->assertSame('Safe Page: safe.example', $normalized['flows'][0]['name']);
        $this->assertSame('Safe Page', $normalized['flows'][1]['name']);
        $this->assertSame('redirect', $normalized['flows'][0]['steps'][0]['action']);
        $this->assertSame(307, $normalized['flows'][0]['steps'][0]['redirect']['type']);
        $this->assertSame([200, 404], $normalized['flows'][1]['steps'][0]['errorcodes']);
        $this->assertSame('domain', $normalized['flows'][0]['filters']['rules'][0]['id']);
        $this->assertSame('OR', $normalized['flows'][0]['filters']['rules'][1]['condition']);
        $this->assertArrayNotHasKey('white', $normalized);
        $this->assertArrayNotHasKey('flows', $normalized['black']);
        $this->assertSame(
            ['flow', 'variant', 'reason'],
            array_slice(array_column($normalized['statistics']['blocked'], 'field'), -3)
        );
    }

    public function testLegacySettingsArePersistedOnceInUnifiedSchema(): void
    {
        $settings = $this->defaults();
        $settings['black']['flows'] = array_values(array_filter($settings['flows'], static fn(array $flow): bool => $flow['type'] === 'offer'));
        unset($settings['flows']);
        $settings['white'] = [
            'action' => 'error',
            'folders' => [],
            'redirect' => ['urls' => [], 'type' => 302],
            'curls' => [],
            'errorcodes' => [404],
            'loadmode' => [],
            'domainfilter' => ['use' => false, 'domains' => []],
            'filters' => [],
        ];
        $this->db->seedCampaign(5, 'Legacy', $settings);
        $migration = new ReflectionMethod(Db::class, 'ensure_campaign_flow_migrations');
        $migration->setAccessible(true);
        $migration->invoke($this->db);

        $migrated = $this->db->get_campaign_settings(5);
        $this->assertArrayHasKey('flows', $migrated);
        $this->assertArrayNotHasKey('white', $migrated);
        $this->assertArrayNotHasKey('flows', $migrated['black']);
        $this->assertSame('safe', $migrated['flows'][0]['type']);
        $this->assertSame([404], $migrated['flows'][0]['steps'][0]['errorcodes']);

        $migration->invoke($this->db);
        $this->assertSame($migrated, $this->db->get_campaign_settings(5));
    }

    public function testSafeFlowFirstMatchAttributionAndNoSafeCutthrough(): void
    {
        $settings = $this->defaults();
        $settings['domains'] = ['safe.example', 'offer.example'];
        $first = $this->domainFilter('safe.example');
        $settings['flows'][0]['filters'] = $first;
        $second = $settings['flows'][0];
        $second['name'] = 'Second Safe';
        $second['steps'][0]['errorcode'] = 404;
        $second['steps'][0]['errorcodes'] = [404];
        $settings['flows'] = [$settings['flows'][1], $settings['flows'][0], $second];
        $this->db->seedCampaign(1, 'Safe routing', Db::normalize_campaign_flow_settings($settings));
        $this->db->rebuild_runtime_cache();

        $_SERVER['HTTP_HOST'] = 'safe.example';
        $direct = Tds::getAction();
        $js = Tds::getJsAction([]);
        $php = Tds::getPhpAction('test', []);

        $this->assertSame('white', $direct->click_type);
        $this->assertSame('200', $direct->value);
        $this->assertSame('white', $js->click_type);
        $this->assertSame('white', $php->click_type);

        $connection = new SQLite3($this->dbPath);
        $this->assertSame(3, (int)$connection->querySingle(
            "SELECT COUNT(*) FROM blocked WHERE campaign_id = 1 AND flow = 'Safe Page' AND variant = '200'"
        ));
        $this->assertSame(0, (int)$connection->querySingle('SELECT COUNT(*) FROM clicks WHERE campaign_id = 1'));
        $connection->close();

        $settings['flows'] = array_values(array_filter(
            $settings['flows'],
            static fn(array $flow): bool => $flow['type'] !== 'safe'
        ));
        $this->assertTrue($this->db->save_campaign_settings(1, $settings));
        $_SERVER['HTTP_HOST'] = 'safe.example';
        $offer = Tds::getAction();
        $this->assertSame('black', $offer->click_type);
        $this->assertSame('redirect', $offer->action);
    }

    public function testSafeRedirectStoresSelectedVariant(): void
    {
        $settings = $this->defaults();
        $settings['domains'] = ['safe.example'];
        $settings['flows'][0]['filters'] = $this->domainFilter('safe.example');
        $settings['flows'][0]['steps'][0] = [
            'action' => 'redirect',
            'folders' => [],
            'redirect' => [
                'urls' => [['url' => 'https://safe.example/out', 'label' => 'safe.example', 'weight' => 100]],
                'type' => 307,
            ],
            'curls' => [],
            'errorcode' => 200,
            'errorcodes' => [],
        ];
        $this->db->seedCampaign(1, 'Safe redirect', $settings);
        $this->db->rebuild_runtime_cache();
        $_SERVER['HTTP_HOST'] = 'safe.example';

        $action = Tds::getAction();

        $this->assertSame('white', $action->click_type);
        $this->assertSame('redirect', $action->action);
        $this->assertSame('https://safe.example/out', $action->value);
        $this->assertSame(307, $action->redirect_type);
        $connection = new SQLite3($this->dbPath);
        $this->assertSame(
            'safe.example',
            $connection->querySingle("SELECT variant FROM blocked WHERE campaign_id = 1 AND flow = 'Safe Page'")
        );
        $connection->close();
    }

    public function testSafeDomainFilterIgnoresRequestPort(): void
    {
        $core = new FiltrationCore();
        $core->click_params['domain'] = 'safe.example:8080';

        $this->assertTrue($core->click_matches_filters($this->domainFilter('safe.example')));
    }

    public function testSafeClicksAggregateByCountryAndFlow(): void
    {
        $this->db->seedCampaign(1, 'Stats', $this->defaults());
        $this->db->seedClicks([[
            'campaign_id' => 1,
            'clickid' => 'offer-us',
            'userid' => 'offer-us',
            'country' => 'US',
            'flow' => 'Offer',
        ]]);
        $this->db->add_white_click($this->clickParams('RU'), 'domain', 1, 'Safe RU', 'white-a');
        $this->db->add_white_click($this->clickParams('DE'), 'webdriver', 1, 'JS Bot Detection');

        $byCountry = $this->db->get_statistics(
            ['clicks', 'safe_clicks'], ['country'], 1, '0', '9999999999', 'UTC'
        );
        $countryMetrics = [];
        foreach ($byCountry as $row) {
            $countryMetrics[$row['group']] = [$row['clicks'], $row['safe_clicks']];
        }
        $this->assertSame([1, 0], $countryMetrics['US']);
        $this->assertSame([0, 1], $countryMetrics['RU']);
        $this->assertSame([0, 1], $countryMetrics['DE']);

        $byFlow = $this->db->get_statistics(
            ['safe_clicks'], ['flow'], 1, '0', '9999999999', 'UTC'
        );
        $flowMetrics = [];
        foreach ($byFlow as $row) {
            $flowMetrics[$row['group']] = $row['safe_clicks'];
        }
        $this->assertSame(1, $flowMetrics['Safe RU']);
        $this->assertSame(1, $flowMetrics['JS Bot Detection']);
        $this->assertSame(0, $flowMetrics['Offer']);
    }

    private function defaults(): array
    {
        return json_decode(
            (string)file_get_contents(__DIR__ . '/../../code/db/default.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function domainFilter(string $domain): array
    {
        return [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'domain', 'field' => 'domain', 'type' => 'string', 'input' => 'text',
                'operator' => 'in', 'value' => $domain,
            ]],
        ];
    }

    private function clickParams(string $country): array
    {
        return [
            'ip' => '1.2.3.4',
            'country' => $country,
            'lang' => 'en',
            'os' => 'Windows',
            'osver' => '10',
            'device' => 'desktop',
            'brand' => '',
            'model' => '',
            'isp' => 'Example ISP',
            'client' => 'Chrome',
            'clientver' => '120',
            'ua' => 'Mozilla/5.0',
            'qs' => [],
        ];
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (new DirectoryIterator($path) as $item) {
            if ($item->isDot()) {
                continue;
            }
            $itemPath = $item->getPathname();
            if ($item->isDir()) {
                $this->removeDirectory($itemPath);
            } else {
                unlink($itemPath);
            }
        }
        rmdir($path);
    }
}
