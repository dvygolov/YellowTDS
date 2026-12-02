<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/TestDb.php';
require_once __DIR__ . '/../../code/abtest.php';

class ThompsonTest extends TestCase
{
    private TestDb $db;
    private string $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/yellowtds_thompson_' . uniqid() . '.db';
        $this->db = new TestDb($this->dbPath);
        $this->db->initSchema();
        $this->db->seedCampaign(1, 'Test Campaign');

        // Make $db global so AbTest methods can access it
        $GLOBALS['db'] = $this->db;
    }

    protected function tearDown(): void
    {
        $this->db->cleanup();
        unset($GLOBALS['db']);
    }

    private function makeCampaign(): Campaign
    {
        $settings = json_decode(file_get_contents(__DIR__ . '/../../code/db/default.json'), true);
        return new Campaign(1, $settings);
    }

    public function testEqualSelectionPreservesStickyAndItemIndexes(): void
    {
        $campaign = $this->makeCampaign();
        $campaign->saveUserFlow = true;
        $abtest = new AbTest($campaign);
        $cookies = $_COOKIE;
        try {
            $_COOKIE['white'] = 'saved';
            self::assertSame(['saved', 1], $abtest->select_item(['other', 'saved'], 'white', false));
            self::assertSame(['only', 0], $abtest->select_item(['only'], 'white', false));

            $_COOKIE['white'] = 'db';
            self::assertSame(['db', 1], $abtest->select_item(['admin', 'db'], 'white', true));

            $campaign->saveUserFlow = false;
            mt_srand(17);
            $expected = $abtest->select_distributed(['admin', 'db'], 'white', true, 'equal', []);
            mt_srand(17);
            self::assertSame($expected, $abtest->select_item(['admin', 'db'], 'white', true));
        } finally {
            $_COOKIE = $cookies;
            mt_srand();
        }
    }

    // ── random_beta returns values in [0,1] ──

    public function testRandomBetaRange(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $val = AbTest::random_beta(1.0, 1.0);
            $this->assertGreaterThanOrEqual(0.0, $val);
            $this->assertLessThanOrEqual(1.0, $val);
        }
    }

    // ── Cold start = uniform random (Beta(1,1)) ──

    public function testColdStartIsRandom(): void
    {
        $c = $this->makeCampaign();
        $abtest = new AbTest($c);

        $counts = ['landA' => 0, 'landB' => 0];
        for ($i = 0; $i < 200; $i++) {
            $result = $abtest->select_thompson_path(['landA', 'landB'], 'Flow 1', 'Lead');
            $counts[$result]++;
        }

        // With no data, both should get picked (not all one)
        $this->assertGreaterThan(10, $counts['landA'], 'landA should be picked sometimes');
        $this->assertGreaterThan(10, $counts['landB'], 'landB should be picked sometimes');
    }

    // ── Thompson picks higher-CR variant more often ──

    public function testThompsonPrefersHigherCR(): void
    {
        // landA: 100 impressions, 50 conversions (50% CR)
        // landB: 100 impressions, 5 conversions (5% CR)
        $clicks = [];
        for ($i = 0; $i < 100; $i++) {
            $clicks[] = ['subid' => 'a' . $i, 'path' => 'landA', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 50 ? 'Lead' : null];
        }
        for ($i = 0; $i < 100; $i++) {
            $clicks[] = ['subid' => 'b' . $i, 'path' => 'landB', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 5 ? 'Lead' : null];
        }
        $this->db->seedClicks($clicks);

        $c = $this->makeCampaign();
        $abtest = new AbTest($c);

        $counts = ['landA' => 0, 'landB' => 0];
        for ($i = 0; $i < 200; $i++) {
            $result = $abtest->select_thompson_path(['landA', 'landB'], 'Flow 1', 'Lead');
            $counts[$result]++;
        }

        // landA (50% CR) should be picked much more often than landB (5% CR)
        $this->assertGreaterThan($counts['landB'], $counts['landA'], 'Higher CR variant should be preferred');
        $this->assertGreaterThan(150, $counts['landA'], 'landA should dominate with 50% vs 5% CR');
    }

    // ── optimize_for=Lead only counts Lead, not Purchase ──

    public function testOptimizeForLeadIgnoresPurchase(): void
    {
        // landA: 50 impressions, 0 Leads, 25 Purchases
        // landB: 50 impressions, 25 Leads, 0 Purchases
        $clicks = [];
        for ($i = 0; $i < 50; $i++) {
            $clicks[] = ['subid' => 'a' . $i, 'path' => 'landA', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 25 ? 'Purchase' : null];
        }
        for ($i = 0; $i < 50; $i++) {
            $clicks[] = ['subid' => 'b' . $i, 'path' => 'landB', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 25 ? 'Lead' : null];
        }
        $this->db->seedClicks($clicks);

        $c = $this->makeCampaign();
        $abtest = new AbTest($c);

        $counts = ['landA' => 0, 'landB' => 0];
        for ($i = 0; $i < 200; $i++) {
            $result = $abtest->select_thompson_path(['landA', 'landB'], 'Flow 1', 'Lead');
            $counts[$result]++;
        }

        // When optimizing for Lead, landB (50% Lead CR) should beat landA (0% Lead CR)
        $this->assertGreaterThan($counts['landA'], $counts['landB'], 'Lead-optimized should prefer landB');
    }

    // ── Thompson picks best whole funnel (multi-step path) ──

    public function testThompsonPicksBestPath(): void
    {
        // ["pre1","landA"]: 100 imp, 40 conv (40% CR) — best combo
        // ["pre1","landB"]: 100 imp, 5 conv (5% CR)
        // ["pre2","landA"]: 100 imp, 5 conv (5% CR)
        // ["pre2","landB"]: 100 imp, 5 conv (5% CR)
        $clicks = [];
        for ($i = 0; $i < 100; $i++) {
            $clicks[] = ['subid' => 'p1a' . $i, 'path' => 'pre1 + landA', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 40 ? 'Lead' : null];
        }
        for ($i = 0; $i < 100; $i++) {
            $clicks[] = ['subid' => 'p1b' . $i, 'path' => 'pre1 + landB', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 5 ? 'Lead' : null];
        }
        for ($i = 0; $i < 100; $i++) {
            $clicks[] = ['subid' => 'p2a' . $i, 'path' => 'pre2 + landA', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 5 ? 'Lead' : null];
        }
        for ($i = 0; $i < 100; $i++) {
            $clicks[] = ['subid' => 'p2b' . $i, 'path' => 'pre2 + landB', 'step' => 0, 'flow' => 'Flow 1', 'status' => $i < 5 ? 'Lead' : null];
        }
        $this->db->seedClicks($clicks);

        $c = $this->makeCampaign();
        $abtest = new AbTest($c);

        $names = ['pre1 + landA', 'pre1 + landB', 'pre2 + landA', 'pre2 + landB'];
        $pathCounts = [];
        for ($i = 0; $i < 200; $i++) {
            $result = $abtest->select_thompson_path($names, 'Flow 1', 'Lead');
            $pathCounts[$result] = ($pathCounts[$result] ?? 0) + 1;
        }

        // pre1+landA (40% CR) should dominate
        $bestPath = $pathCounts['pre1 + landA'] ?? 0;
        $this->assertGreaterThan(100, $bestPath, 'Best funnel path should be picked most often');
    }

    // ── get_path_stats returns correct aggregates ──

    public function testGetPathStats(): void
    {
        $this->db->seedClicks([
            ['subid' => 'a1', 'path' => 'pre1 + land1', 'step' => 0, 'flow' => 'F1', 'status' => 'Lead'],
            ['subid' => 'a2', 'path' => 'pre1 + land1', 'step' => 0, 'flow' => 'F1', 'status' => null],
            ['subid' => 'a3', 'path' => 'pre1 + land2', 'step' => 0, 'flow' => 'F1', 'status' => 'Lead'],
            ['subid' => 'a4', 'path' => 'pre2 + land1', 'step' => 0, 'flow' => 'F1', 'status' => null],
        ]);

        $stats = $this->db->get_path_stats(1, 'F1', 'Lead');
        $map = [];
        foreach ($stats as $row) {
            $map[$row['path']] = $row;
        }

        $this->assertEquals(2, $map['pre1 + land1']['impressions']);
        $this->assertEquals(1, $map['pre1 + land1']['conversions']);
        $this->assertEquals(1, $map['pre1 + land2']['impressions']);
        $this->assertEquals(1, $map['pre1 + land2']['conversions']);
        $this->assertEquals(1, $map['pre2 + land1']['impressions']);
        $this->assertEquals(0, $map['pre2 + land1']['conversions']);
    }

    // ── FlowSettings new fields default correctly ──

    public function testFlowSettingsThompsonDefaults(): void
    {
        $data = [
            'name' => 'Test',
            'filters' => [],
            'paths' => [['name' => 'P1', 'weight' => 100, 'active' => true, 'steps' => [
                ['action' => 'folder', 'name' => 'l', 'loadtype' => 'base'],
            ]]]
        ];
        $flow = FlowSettings::fromArray($data);
        $this->assertEquals('equal', $flow->distribution);
        $this->assertEquals('Lead', $flow->optimize_for);
        $this->assertCount(1, $flow->paths);
        $this->assertTrue($flow->paths[0]->isExecutable());
    }

    public function testFlowSettingsThompsonExplicit(): void
    {
        $data = [
            'name' => 'Test',
            'filters' => [],
            'distribution' => 'thompson',
            'optimize_for' => 'Purchase',
            'paths' => [
                ['name' => 'P1', 'weight' => 50, 'active' => true, 'steps' => [
                    ['action' => 'folder', 'name' => 'p1', 'loadtype' => 'base'],
                    ['action' => 'folder', 'name' => 'l1', 'loadtype' => 'base'],
                ]],
                ['name' => 'P2', 'weight' => 50, 'active' => true, 'steps' => [
                    ['action' => 'folder', 'name' => 'p2', 'loadtype' => 'base'],
                    ['action' => 'redirect', 'url' => 'https://example.com', 'type' => 302],
                ]],
            ]
        ];
        $flow = FlowSettings::fromArray($data);
        $this->assertEquals('thompson', $flow->distribution);
        $this->assertEquals('Purchase', $flow->optimize_for);
        $this->assertCount(2, $flow->activePaths());
        $this->assertEquals(2, $flow->maxPathLength());
    }

    // ── compute_win_probabilities tests ──

    public function testWinProbHigherCRGetsHigherProbability(): void
    {
        $statsMap = [
            'landA' => ['imp' => 200, 'conv' => 100], // 50% CR
            'landB' => ['imp' => 200, 'conv' => 10],  // 5% CR
        ];
        $result = AbTest::compute_win_probabilities($statsMap, 5000);

        $this->assertArrayHasKey('landA', $result);
        $this->assertArrayHasKey('landB', $result);
        $this->assertGreaterThan($result['landB'], $result['landA'], 'Higher CR should have higher win probability');
        $this->assertGreaterThan(90, $result['landA'], 'landA should dominate with 50% vs 5% CR');
    }

    public function testWinProbEqualCRGivesRoughly5050(): void
    {
        $statsMap = [
            'landA' => ['imp' => 100, 'conv' => 50],
            'landB' => ['imp' => 100, 'conv' => 50],
        ];
        $result = AbTest::compute_win_probabilities($statsMap, 10000);

        $this->assertArrayHasKey('landA', $result);
        $this->assertArrayHasKey('landB', $result);
        // Each should be roughly 50%, allow ±15% margin
        $this->assertGreaterThan(35, $result['landA']);
        $this->assertLessThan(65, $result['landA']);
    }

    public function testWinProbSingleVariantReturnsEmpty(): void
    {
        $statsMap = [
            'landA' => ['imp' => 100, 'conv' => 50],
        ];
        $result = AbTest::compute_win_probabilities($statsMap);
        $this->assertEmpty($result, 'Single variant should return empty (need at least 2)');
    }

    public function testWinProbEmptyStatsReturnsEmpty(): void
    {
        $result = AbTest::compute_win_probabilities([]);
        $this->assertEmpty($result);
    }

    public function testWinProbFunnelCombos(): void
    {
        $statsMap = [
            'pre1 + land1' => ['imp' => 200, 'conv' => 80],  // 40% CR — best
            'pre1 + land2' => ['imp' => 200, 'conv' => 10],   // 5% CR
            'pre2 + land1' => ['imp' => 200, 'conv' => 10],   // 5% CR
        ];
        $result = AbTest::compute_win_probabilities($statsMap, 5000);

        $this->assertArrayHasKey('pre1 + land1', $result);
        $keys = array_keys($result);
        $this->assertEquals('pre1 + land1', $keys[0], 'Best funnel combo should be first (sorted desc)');
        $this->assertGreaterThan(80, $result['pre1 + land1']);
    }

    public function testWinProbIncludesZeroStatPathAndSumsTo100(): void
    {
        $statsMap = [
            'Path 1' => ['imp' => 100, 'conv' => 20],
            'Path 2' => ['imp' => 0, 'conv' => 0],
            'Path 3' => ['imp' => 50, 'conv' => 1],
        ];
        $result = AbTest::compute_win_probabilities($statsMap, 5000);

        $this->assertArrayHasKey('Path 2', $result, 'Zero-stat path must be present');
        $this->assertCount(3, $result);
        $this->assertEquals(100, array_sum($result), 'Probabilities must sum to 100');
    }

    public function testBuildPathStatsMapIncludesZeroStatPathsAndIgnoresStaleRows(): void
    {
        $paths = [
            PathSettings::fromArray(['name' => 'Path 1', 'active' => true, 'steps' => [['action' => 'folder', 'name' => 'l', 'loadtype' => 'base']]]),
            PathSettings::fromArray(['name' => 'Path 2', 'active' => true, 'steps' => [['action' => 'folder', 'name' => 'l', 'loadtype' => 'base']]]),
        ];
        $rows = [
            ['path' => 'Path 1', 'impressions' => 10, 'conversions' => 2],
            ['path' => 'Old Path', 'impressions' => 99, 'conversions' => 9],
        ];
        $map = AbTest::build_path_stats_map($paths, $rows);

        $this->assertSame(['imp' => 10, 'conv' => 2], $map['Path 1']);
        $this->assertSame(['imp' => 0, 'conv' => 0], $map['Path 2'], 'Zero-stat path must be seeded');
        $this->assertArrayNotHasKey('Old Path', $map, 'Stale rows must be ignored');
    }
}
