<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/TestDb.php';

final class PathsMigrationTest extends TestCase
{
    private TestDb $db;
    private string $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/yellowtds_paths_migration_' . uniqid() . '.db';
        $this->db = new TestDb($this->dbPath);
        $this->db->initSchema();
        $GLOBALS['db'] = $this->db;
    }

    protected function tearDown(): void
    {
        $this->db->cleanup();
        unset($GLOBALS['db']);
    }

    private function migrate(): void
    {
        $method = new ReflectionMethod(Db::class, 'ensure_paths_migration');
        $method->setAccessible(true);
        $method->invoke($this->db);
    }

    private function legacySettings(array $flows): array
    {
        $settings = json_decode((string)file_get_contents(__DIR__ . '/../../code/db/default.json'), true);
        $settings['flows'] = $flows;
        return $settings;
    }

    private function folderStep(array $folders): array
    {
        return [
            'action' => 'folder',
            'folders' => $folders,
            'redirect' => ['urls' => [], 'type' => 302],
        ];
    }

    private function folder(string $name, int $weight): array
    {
        return [
            'name' => $name,
            'loadtype' => 'base',
            'weight' => $weight,
            'mvt' => ['enabled' => false, 'tests' => []],
        ];
    }

    public function testExpandsVariantsIntoPathsAndRewritesClicks(): void
    {
        $this->db->seedCampaign(1, 'Legacy', $this->legacySettings([
            [
                'name' => 'F1',
                'type' => 'offer',
                'filters' => [],
                'distribution' => 'weighted',
                'optimize_for' => 'Lead',
                'optimize_mode' => 'funnels',
                'steps' => [
                    $this->folderStep([$this->folder('pre1', 60), $this->folder('pre2', 40)]),
                    $this->folderStep([$this->folder('land1', 100)]),
                ],
            ],
        ]));
        $this->db->seedClicks([
            ['clickid' => 'c1', 'path' => ['pre1', 'land1'], 'flow' => 'F1'],
            ['clickid' => 'c2', 'path' => ['pre2', 'land1'], 'flow' => 'F1'],
            ['clickid' => 'c3', 'path' => ['gone', 'variant'], 'flow' => 'F1'],
        ]);

        $this->migrate();

        $settings = $this->db->get_campaign_settings(1);
        $flow = $settings['flows'][0];
        $this->assertArrayNotHasKey('steps', $flow);
        $this->assertArrayNotHasKey('optimize_mode', $flow);
        $this->assertCount(2, $flow['paths']);
        $this->assertSame('pre1 → land1', $flow['paths'][0]['name']);
        $this->assertSame('pre2 → land1', $flow['paths'][1]['name']);
        $this->assertSame(60, $flow['paths'][0]['weight']);
        $this->assertSame(40, $flow['paths'][1]['weight']);
        $this->assertSame('folder', $flow['paths'][0]['steps'][0]['action']);
        $this->assertSame('pre1', $flow['paths'][0]['steps'][0]['name']);

        $connection = new SQLite3($this->dbPath, SQLITE3_OPEN_READONLY);
        $paths = [];
        $result = $connection->query('SELECT clickid, path FROM clicks ORDER BY clickid');
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $paths[$row['clickid']] = $row['path'];
        }
        $connection->close();
        $this->assertSame('pre1 → land1', $paths['c1']);
        $this->assertSame('pre2 → land1', $paths['c2']);
        $this->assertSame('gone → variant', $paths['c3']);

        // Idempotent: second run changes nothing.
        $before = $this->db->get_campaign_settings(1);
        $this->migrate();
        $this->assertSame($before, $this->db->get_campaign_settings(1));
    }

    public function testMigrationCapsCombinationsAndKeepsHeaviest(): void
    {
        $step = $this->folderStep([
            $this->folder('a', 30),
            $this->folder('b', 30),
            $this->folder('c', 20),
            $this->folder('d', 10),
            $this->folder('e', 10),
        ]);
        $this->db->seedCampaign(1, 'Legacy', $this->legacySettings([
            [
                'name' => 'F1',
                'type' => 'offer',
                'filters' => [],
                'distribution' => 'weighted',
                'optimize_for' => 'Lead',
                'steps' => [$step, $step, $this->folderStep([
                    $this->folder('x', 50),
                    $this->folder('y', 30),
                    $this->folder('z', 20),
                ])],
            ],
        ]));

        $this->migrate();

        $settings = $this->db->get_campaign_settings(1);
        $paths = $settings['flows'][0]['paths'];
        $this->assertCount(Db::PATHS_MIGRATION_LIMIT, $paths);
        $this->assertSame('a → a → x', $paths[0]['name']);
        $weights = array_column($paths, 'weight');
        $this->assertSame(100, array_sum($weights));
    }

    public function testSafeFlowsKeepStepsAndLoseOptimizeMode(): void
    {
        $this->db->seedCampaign(1, 'Legacy', $this->legacySettings([
            [
                'name' => 'Safe',
                'type' => 'safe',
                'filters' => [],
                'distribution' => 'equal',
                'optimize_for' => 'Lead',
                'optimize_mode' => 'funnels',
                'steps' => [$this->folderStep([$this->folder('white', 0)])],
            ],
        ]));

        $this->migrate();

        $settings = $this->db->get_campaign_settings(1);
        $flow = $settings['flows'][0];
        $this->assertArrayNotHasKey('optimize_mode', $flow);
        $this->assertCount(1, $flow['steps']);
        $this->assertArrayNotHasKey('paths', $flow);
    }

    public function testZeroWeightVariantsAreDroppedWhenPositiveExist(): void
    {
        $this->db->seedCampaign(1, 'Legacy', $this->legacySettings([
            [
                'name' => 'F1',
                'type' => 'offer',
                'filters' => [],
                'distribution' => 'weighted',
                'optimize_for' => 'Lead',
                'steps' => [
                    $this->folderStep([$this->folder('on', 100), $this->folder('off', 0)]),
                ],
            ],
        ]));

        $this->migrate();

        $settings = $this->db->get_campaign_settings(1);
        $paths = $settings['flows'][0]['paths'];
        $this->assertCount(1, $paths);
        $this->assertSame('on', $paths[0]['name']);
    }
}
