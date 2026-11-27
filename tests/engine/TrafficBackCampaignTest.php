<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/TestDb.php';

final class TrafficBackCampaignTest extends TestCase
{
    private string $dbPath;
    private string $cacheRoot;
    private TestDb $db;

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $this->dbPath = sys_get_temp_dir() . '/ywb_traffic_back_' . $suffix . '.db';
        $this->cacheRoot = sys_get_temp_dir() . '/ywb_traffic_back_cache_' . $suffix;
        $GLOBALS['cloSettings']['cachingDir'] = $this->cacheRoot;
        $this->db = new TestDb($this->dbPath);
        $this->db->initSchema();
        $GLOBALS['db'] = $this->db;
    }

    protected function tearDown(): void
    {
        $this->db->cleanup();
        $this->removeDirectory($this->cacheRoot);
    }

    public function testFreshCampaignHasLockedHttp200DefaultFlow(): void
    {
        $this->ensureTrafficBack();

        $settings = $this->db->get_campaign_settings(Db::TRAFFIC_BACK_CAMPAIGN_ID);
        $this->assertSame('Traffic Back', $this->db->get_campaign_name(Db::TRAFFIC_BACK_CAMPAIGN_ID));
        $this->assertSame([], $settings['domains']);
        $this->assertCount(1, $settings['black']['flows']);
        $default = $settings['black']['flows'][0];
        $this->assertSame(Db::TRAFFIC_BACK_DEFAULT_FLOW, $default['system']);
        $this->assertSame([], $default['filters']);
        $this->assertSame('error', $default['steps'][0]['action']);
        $this->assertSame(200, $default['steps'][0]['errorcode']);

        $settings['domains'] = ['must-not-route.example'];
        $settings['white']['action'] = 'redirect';
        $settings['black']['flows'] = [];
        $this->assertTrue($this->db->save_campaign_settings(Db::TRAFFIC_BACK_CAMPAIGN_ID, $settings, false));
        $saved = $this->db->get_campaign_settings(Db::TRAFFIC_BACK_CAMPAIGN_ID);
        $this->assertSame([], $saved['domains']);
        $this->assertSame('error', $saved['white']['action']);
        $this->assertSame(Db::TRAFFIC_BACK_DEFAULT_FLOW, $saved['black']['flows'][0]['system']);
        $this->assertSame(200, $saved['black']['flows'][0]['steps'][0]['errorcode']);

        $this->assertFalse($this->db->delete_campaign(Db::TRAFFIC_BACK_CAMPAIGN_ID));
        $this->assertFalse($this->db->rename_campaign(Db::TRAFFIC_BACK_CAMPAIGN_ID, 'Renamed'));
        $this->assertFalse($this->db->add_campaign('traffic back'));
    }

    public function testLegacySettingsAndClicksMigrateOnce(): void
    {
        $defaults = $this->defaultCampaignSettings();
        $this->db->seedCampaign(1, 'Traffic Back', $defaults);
        $legacyUrl = 'https://example.com/fallback?click={clickid}';
        $columns = [['field' => 'time', 'width' => -1], ['field' => 'country', 'width' => 80]];
        $filters = ['condition' => 'AND', 'rules' => [['field' => 'country', 'operator' => '=', 'value' => 'US']]];
        $this->setCommonSettings([
            'trafficBackUrl' => $legacyUrl,
            'statistics' => [
                'timezone' => 'UTC',
                'trafficBack' => $columns,
                'trafficBackFilters' => $filters,
            ],
        ]);
        $this->createLegacyTable();
        $this->seedLegacyClick(7, 1700000000, 'US');

        $this->ensureTrafficBack();
        $this->ensureTrafficBack();

        $this->assertSame('Traffic Back (campaign 1)', $this->db->get_campaign_name(1));
        $settings = $this->db->get_campaign_settings(Db::TRAFFIC_BACK_CAMPAIGN_ID);
        $flow = $settings['black']['flows'][0];
        $this->assertSame($legacyUrl, $flow['steps'][0]['redirect']['urls'][0]['url']);
        $this->assertSame($columns, $settings['statistics']['allowed']);
        $this->assertSame($filters, $settings['statistics']['allowedFilters']);
        $this->assertSame('UTC', $settings['statistics']['timezone']);

        $connection = new SQLite3($this->dbPath);
        $this->assertSame(0, (int)$connection->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'trafficback'"));
        $this->assertSame(1, (int)$connection->querySingle("SELECT COUNT(*) FROM clicks WHERE campaign_id = 0 AND clickid = 'legacy-trafficback-7' AND flow = 'Legacy' AND unique_flags IS NULL"));
        $this->assertSame(1, (int)$connection->querySingle("SELECT COUNT(*) FROM click_steps WHERE clickid = 'legacy-trafficback-7' AND variant = 'Legacy' AND time = 1700000000"));
        $common = json_decode((string)$connection->querySingle('SELECT settings FROM common'), true);
        $connection->close();
        $this->assertArrayNotHasKey('trafficBackUrl', $common);
        $this->assertArrayNotHasKey('trafficBack', $common['statistics']);
        $this->assertArrayNotHasKey('trafficBackFilters', $common['statistics']);

        $action = Tds::getAction();
        $this->assertSame('black', $action->click_type);
        $this->assertSame('redirect', $action->action);
        parse_str((string)parse_url($action->value, PHP_URL_QUERY), $query);
        $this->assertSame($this->latestClickId(), $query['click'] ?? null);
        $this->assertStringNotContainsString('{clickid}', $action->value);
    }

    public function testMigrationCollisionRollsBackWholeCutover(): void
    {
        $this->db->seedCampaign(1, 'Existing', $this->defaultCampaignSettings());
        $this->db->seedClicks([[
            'campaign_id' => 1,
            'clickid' => 'legacy-trafficback-7',
            'userid' => 'existing',
            'time' => 1699999999,
        ]]);
        $this->createLegacyTable();
        $this->seedLegacyClick(7, 1700000000, 'US');

        try {
            $this->ensureTrafficBack();
            $this->fail('Expected deterministic clickid collision.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('clickid collision', $e->getMessage());
        }

        $connection = new SQLite3($this->dbPath);
        $this->assertSame(0, (int)$connection->querySingle('SELECT COUNT(*) FROM campaigns WHERE id = 0'));
        $this->assertSame(1, (int)$connection->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'trafficback'"));
        $this->assertSame(1, (int)$connection->querySingle('SELECT COUNT(*) FROM trafficback'));
        $connection->close();
    }

    public function testDirectJsAndPhpFallbacksUseOrdinaryClickPipeline(): void
    {
        $this->ensureTrafficBack();

        $direct = Tds::getAction();
        $this->assertSame('black', $direct->click_type);
        $this->assertSame('error', $direct->action);
        $this->assertSame('200', $direct->value);

        $js = Tds::getJsAction([]);
        $this->assertSame('black', $js->click_type);
        $this->assertSame('error', $js->action);
        $this->assertSame('200', $js->value);

        $php = Tds::getPhpAction('invalid', []);
        $this->assertSame('black', $php->click_type);
        $this->assertSame('error', $php->action);
        $this->assertSame('200', $php->value);

        $connection = new SQLite3($this->dbPath);
        $this->assertSame(3, (int)$connection->querySingle('SELECT COUNT(*) FROM clicks WHERE campaign_id = 0'));
        $this->assertSame(3, (int)$connection->querySingle(
            'SELECT COUNT(*) FROM click_steps cs INNER JOIN clicks c ON c.clickid = cs.clickid '
            . "WHERE c.campaign_id = 0 AND cs.step = 0 AND cs.variant = '200'"
        ));
        $connection->close();
    }

    private function ensureTrafficBack(): void
    {
        $method = new ReflectionMethod(Db::class, 'ensure_traffic_back_campaign');
        $method->setAccessible(true);
        $method->invoke($this->db);
    }

    private function defaultCampaignSettings(): array
    {
        return json_decode((string)file_get_contents(__DIR__ . '/../../code/db/default.json'), true);
    }

    private function setCommonSettings(array $settings): void
    {
        $connection = new SQLite3($this->dbPath);
        $statement = $connection->prepare('UPDATE common SET settings = :settings');
        $statement->bindValue(':settings', json_encode($settings), SQLITE3_TEXT);
        $statement->execute();
        $connection->close();
    }

    private function createLegacyTable(): void
    {
        $connection = new SQLite3($this->dbPath);
        $connection->exec(
            'CREATE TABLE trafficback (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                time INTEGER NOT NULL,
                ip TEXT NOT NULL,
                country TEXT,
                lang TEXT,
                os TEXT,
                osver REAL,
                device TEXT,
                brand TEXT,
                model TEXT,
                isp TEXT,
                client TEXT,
                clientver REAL,
                ua TEXT,
                params TEXT
            )'
        );
        $connection->close();
    }

    private function seedLegacyClick(int $id, int $time, string $country): void
    {
        $connection = new SQLite3($this->dbPath);
        $statement = $connection->prepare(
            "INSERT INTO trafficback (id, time, ip, country, params) VALUES (:id, :time, '1.2.3.4', :country, '{\"source\":\"legacy\"}')"
        );
        $statement->bindValue(':id', $id, SQLITE3_INTEGER);
        $statement->bindValue(':time', $time, SQLITE3_INTEGER);
        $statement->bindValue(':country', $country, SQLITE3_TEXT);
        $statement->execute();
        $connection->close();
    }

    private function latestClickId(): string
    {
        $connection = new SQLite3($this->dbPath);
        $clickid = (string)$connection->querySingle('SELECT clickid FROM clicks ORDER BY id DESC LIMIT 1');
        $connection->close();
        return $clickid;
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
