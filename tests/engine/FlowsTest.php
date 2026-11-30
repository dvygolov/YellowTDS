<?php

use PHPUnit\Framework\TestCase;

class FlowsTest extends TestCase
{
    private function folder(string $name, int $weight = 0, array $mvt = []): array
    {
        return [
            'name' => $name,
            'loadtype' => 'base',
            'weight' => $weight,
            'mvt' => $mvt + ['enabled' => false, 'tests' => []],
        ];
    }

    // ── FlowSettings::fromArray with paths ──

    public function testFlowSettingsFromArray(): void
    {
        $data = [
            'name' => 'Test Flow',
            'filters' => ['condition' => 'AND', 'rules' => []],
            'paths' => [
                ['name' => 'P1', 'weight' => 60, 'active' => true, 'steps' => [
                    ['action' => 'folder', 'name' => 'pre1', 'loadtype' => 'base'],
                    ['action' => 'folder', 'name' => 'land1', 'loadtype' => 'direct'],
                ]],
                ['name' => 'P2', 'weight' => 40, 'active' => false, 'steps' => [
                    ['action' => 'redirect', 'url' => 'https://a.com', 'type' => 301],
                ]],
            ]
        ];
        $flow = FlowSettings::fromArray($data);
        $this->assertEquals('Test Flow', $flow->name);
        $this->assertCount(2, $flow->paths);
        $this->assertCount(1, $flow->activePaths());
        $this->assertEquals('P1', $flow->activePaths()[0]->name);
        $this->assertEquals('folder', $flow->paths[0]->steps[0]->action);
        $this->assertEquals('pre1', $flow->paths[0]->steps[0]->label());
        $this->assertTrue($flow->paths[0]->steps[1]->isDirectLoad());
        $this->assertEquals(301, $flow->paths[1]->steps[0]->redirectType);
        $this->assertNull($flow->findPath('missing'));
        $this->assertNotNull($flow->findPath('P2'));
    }

    public function testFlowSettingsDefaultName(): void
    {
        $data = [
            'steps' => [
                ['action' => 'folder', 'folders' => [$this->folder('l')], 'redirect' => ['urls' => [], 'type' => 302]]
            ]
        ];
        $flow = FlowSettings::fromArray($data);
        $this->assertEquals('Flow', $flow->name);
        $this->assertEquals([], $flow->filters);
    }

    // ── JsBotDetection events ──

    public function testJsBotDetectionMergesLegacyAutomationEvents(): void
    {
        $settings = [
            'enabled' => true,
            'events' => ['audiocontext', 'webdriver', 'cdpleak', 'stealth', 'globals', 'mobileemulation', 'timezone'],
            'timeout' => 40,
            'timezone' => ['min' => -3, 'max' => 4],
        ];
        $jbd = JsBotDetection::fromArray($settings);

        $this->assertEquals(['audiocontext', 'automation', 'timezone'], $jbd->events);
        $this->assertEquals(['automation'], JsBotDetection::normalizeEvents(['automation', 'webdriver']));
        $this->assertEquals(['browserscreen'], JsBotDetection::normalizeEvents(['browserscreen']));
        $this->assertEquals([], JsBotDetection::normalizeEvents([]));
    }


    // ── StepSettings defaults ──

    public function testStepSettingsDefaults(): void
    {
        $data = ['action' => 'folder', 'folders' => [$this->folder('p1')]];
        $ss = StepSettings::fromArray($data);
        $this->assertEquals('folder', $ss->action);
        $this->assertEquals(['p1'], $ss->getItems());
        $this->assertEquals([0], $ss->getWeights());
        $this->assertFalse($ss->isRedirect());
        $this->assertTrue($ss->isFolder());
    }

    public function testStepSettingsRedirect(): void
    {
        $data = ['action' => 'redirect', 'folders' => [], 'redirect' => ['urls' => [['url' => 'https://a.com', 'label' => 'a.com', 'weight' => 100]], 'type' => 301]];
        $ss = StepSettings::fromArray($data);
        $this->assertTrue($ss->isRedirect());
        $this->assertEquals(301, $ss->redirectType);
        $this->assertEquals('https://a.com', $ss->getRedirectUrlByLabel('a.com'));
    }

    // ── Tds::pick_flow ──

    private function makeFlow(string $name, array $filters): FlowSettings
    {
        return FlowSettings::fromArray([
            'name' => $name,
            'filters' => $filters,
            'steps' => [
                ['action' => 'folder', 'folders' => [$this->folder('l')], 'redirect' => ['urls' => [], 'type' => 302]]
            ]
        ]);
    }

    public function testPickFlowCatchAll(): void
    {
        $clkr = new FiltrationCore();
        $flow = $this->makeFlow('Catch-all', []);
        $result = Tds::pick_flow_index($clkr, [$flow]);
        $this->assertNotNull($result);
        $this->assertEquals(0, $result);
    }

    public function testPickFlowNoMatch(): void
    {
        $clkr = new FiltrationCore();
        $flow = $this->makeFlow('RU only', [
            'condition' => 'AND',
            'rules' => [['id' => 'country', 'field' => 'country', 'type' => 'string', 'input' => 'text', 'operator' => 'equal', 'value' => 'XX']]
        ]);
        $result = Tds::pick_flow_index($clkr, [$flow]);
        $this->assertNull($result);
    }

    public function testBotFilterMatchesServerSideDeviceDetectorResult(): void
    {
        $bot = new FiltrationCore([
            'tds_ua' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        ]);
        $human = new FiltrationCore([
            'tds_ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ]);
        $botRule = [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'bot',
                'field' => 'bot',
                'type' => 'string',
                'operator' => 'equal',
                'value' => 'yes',
            ]],
        ];

        $this->assertSame('yes', $bot->click_params['bot']);
        $this->assertSame('no', $human->click_params['bot']);
        $this->assertTrue($bot->click_matches_filters($botRule));
        $this->assertFalse($human->click_matches_filters($botRule));
    }

    public function testDeviceMobileAliasMatchesPhoneTypesOnly(): void
    {
        $rule = [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'device',
                'field' => 'device',
                'type' => 'string',
                'operator' => 'in',
                'value' => 'mobile',
            ]],
        ];

        foreach (['smartphone', 'feature phone', 'phablet'] as $device) {
            $core = new FiltrationCore();
            $core->click_params['device'] = $device;
            $this->assertTrue($core->click_matches_filters($rule), $device);
        }

        foreach (['tablet', 'desktop'] as $device) {
            $core = new FiltrationCore();
            $core->click_params['device'] = $device;
            $this->assertFalse($core->click_matches_filters($rule), $device);
        }
    }

    public function testDeviceMobileAliasWorksWithNotIn(): void
    {
        $rule = [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'device',
                'field' => 'device',
                'type' => 'string',
                'operator' => 'not_in',
                'value' => 'mobile',
            ]],
        ];

        $phone = new FiltrationCore();
        $phone->click_params['device'] = 'smartphone';
        $desktop = new FiltrationCore();
        $desktop->click_params['device'] = 'desktop';

        $this->assertFalse($phone->click_matches_filters($rule));
        $this->assertTrue($desktop->click_matches_filters($rule));
    }

    public function testDeviceOtherAliasMatchesRemainingDeviceTypesOnly(): void
    {
        $rule = [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'device',
                'field' => 'device',
                'type' => 'string',
                'operator' => 'in',
                'value' => 'other',
            ]],
        ];

        foreach ([
            'console',
            'tv',
            'car browser',
            'smart display',
            'camera',
            'portable media player',
            'smart speaker',
            'wearable',
            'peripheral',
        ] as $device) {
            $core = new FiltrationCore();
            $core->click_params['device'] = $device;
            $this->assertTrue($core->click_matches_filters($rule), $device);
        }

        foreach (['desktop', 'smartphone', 'feature phone', 'phablet', 'tablet'] as $device) {
            $core = new FiltrationCore();
            $core->click_params['device'] = $device;
            $this->assertFalse($core->click_matches_filters($rule), $device);
        }
    }

    public function testDeviceOtherAliasWorksWithNotIn(): void
    {
        $rule = [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'device',
                'field' => 'device',
                'type' => 'string',
                'operator' => 'not_in',
                'value' => 'other',
            ]],
        ];

        $tv = new FiltrationCore();
        $tv->click_params['device'] = 'tv';
        $tablet = new FiltrationCore();
        $tablet->click_params['device'] = 'tablet';

        $this->assertFalse($tv->click_matches_filters($rule));
        $this->assertTrue($tablet->click_matches_filters($rule));
    }

    public function testPickFlowFirstMatchWins(): void
    {
        $clkr = new FiltrationCore();
        $flow1 = $this->makeFlow('No rules', [
            'condition' => 'AND',
            'rules' => [['id' => 'country', 'field' => 'country', 'type' => 'string', 'input' => 'text', 'operator' => 'equal', 'value' => 'ZZ']]
        ]);
        $flow2 = $this->makeFlow('Catch-all', []);
        $result = Tds::pick_flow_index($clkr, [$flow1, $flow2]);
        $this->assertNotNull($result);
        $this->assertEquals(1, $result);
    }

    public function testFailedConversionCapContinuesToNextFlow(): void
    {
        $clkr = new FiltrationCore();
        $capped = $this->makeFlow('Capped', [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'conversion_cap_campaign',
                'field' => 'conversion_cap_campaign',
                'type' => 'string',
                'operator' => 'less',
                'value' => ['statuses' => ['Purchase'], 'limit' => 10],
            ]],
        ]);
        $fallback = $this->makeFlow('Fallback', []);

        $result = Tds::pick_flow_index(
            $clkr,
            [$capped, $fallback],
            static fn(string $kind): bool => $kind !== 'conversion_cap_campaign'
        );

        $this->assertSame(1, $result);
    }

    public function testPickFlowEmptyArray(): void
    {
        $clkr = new FiltrationCore();
        $result = Tds::pick_flow_index($clkr, []);
        $this->assertNull($result);
    }

    // ── JSON serialization round-trip ──

    public function testFlowSettingsJsonRoundTrip(): void
    {
        $data = [
            'name' => 'RT',
            'filters' => ['condition' => 'OR', 'rules' => []],
            'paths' => [
                ['name' => 'P1', 'weight' => 60, 'active' => true, 'steps' => [
                    ['action' => 'folder', 'name' => 'p1', 'loadtype' => 'base', 'mvt' => ['enabled' => false, 'tests' => []]],
                    ['action' => 'folder', 'name' => 'p2', 'loadtype' => 'direct'],
                ]],
                ['name' => 'P2', 'weight' => 40, 'active' => true, 'steps' => [
                    ['action' => 'redirect', 'url' => 'https://a.com', 'type' => 301],
                ]],
            ]
        ];
        $flow = FlowSettings::fromArray($data);
        $json = json_encode($flow);
        $decoded = json_decode($json, true);
        $flow2 = FlowSettings::fromArray($decoded);
        $this->assertEquals($flow->name, $flow2->name);
        $this->assertCount(2, $flow2->paths);
        $this->assertEquals($flow->paths[0]->weight, $flow2->paths[0]->weight);
        $this->assertEquals($flow->paths[1]->steps[0]->url, $flow2->paths[1]->steps[0]->url);
        $this->assertEquals($flow->paths[0]->steps[1]->loadType, $flow2->paths[0]->steps[1]->loadType);
    }

    // ── Weight normalization (campeditor.php function) ──

    public function testNormalizeWeightsToHundred(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $items1 = [['weight' => 50], ['weight' => 50]];
        $items2 = [['weight' => 30], ['weight' => 20], ['weight' => 50]];
        normalize_item_weights($items1);
        normalize_item_weights($items2);
        $this->assertEquals(100, array_sum(array_column($items1, 'weight')));
        $this->assertEquals(100, array_sum(array_column($items2, 'weight')));
    }

    public function testNormalizeWeightsRescale(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $items1 = [['weight' => 1], ['weight' => 1], ['weight' => 1]];
        $items2 = [['weight' => 10], ['weight' => 20]];
        normalize_item_weights($items1);
        normalize_item_weights($items2);
        $this->assertEqualsWithDelta(100, array_sum(array_column($items1, 'weight')), 0.1);
        $this->assertEquals(100, array_sum(array_column($items2, 'weight')));
    }

    public function testSettingsMergePreservesNewNestedObjects(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $incoming = [
            'condition' => 'AND',
            'rules' => [[
                'id' => 'conversion_cap_campaign',
                'value' => [
                    'statuses' => ['Purchase', 'Reg'],
                    'limit' => 100,
                ],
            ]],
            'valid' => true,
        ];

        $merged = mergeSettingsRecursive(null, $incoming);

        $this->assertSame('AND', $merged['condition']);
        $this->assertSame(['Purchase', 'Reg'], $merged['rules'][0]['value']['statuses']);
        $this->assertSame(100, $merged['rules'][0]['value']['limit']);
        $this->assertTrue($merged['valid']);
    }

    public function testMvtNormalizationPreservesAppendOnlyIdentity(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $current = [
            'enabled' => true,
            'tests' => [
                [
                    'active' => true,
                    'values' => [
                        ['active' => true, 'value' => 'A'],
                        ['active' => true, 'value' => 'B'],
                    ],
                ],
            ],
        ];
        $incoming = [
            'enabled' => true,
            'tests' => [
                [
                    'active' => true,
                    'values' => [
                        ['active' => true, 'value' => 'A'],
                        ['active' => false, 'value' => 'B'],
                        ['active' => true, 'value' => 'C'],
                    ],
                ],
                [
                    'active' => true,
                    'values' => [
                        ['active' => true, 'value' => 'D'],
                    ],
                ],
            ],
        ];

        $this->assertNull(normalize_mvt_input($incoming, $current, 'landing'));
        $this->assertFalse($incoming['tests'][0]['values'][1]['active']);
        $this->assertSame('C', $incoming['tests'][0]['values'][2]['value']);
        $this->assertCount(2, $incoming['tests']);
    }

    public function testMvtNormalizationRejectsEditingOrRemovingSavedValues(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $current = [
            'enabled' => true,
            'tests' => [[
                'active' => true,
                'values' => [
                    ['active' => true, 'value' => 'A'],
                    ['active' => true, 'value' => 'B'],
                ],
            ]],
        ];
        $edited = [
            'enabled' => true,
            'tests' => [[
                'active' => true,
                'values' => [
                    ['active' => true, 'value' => 'changed'],
                    ['active' => true, 'value' => 'B'],
                ],
            ]],
        ];
        $removed = [
            'enabled' => true,
            'tests' => [[
                'active' => true,
                'values' => [
                    ['active' => true, 'value' => 'A'],
                ],
            ]],
        ];

        $this->assertStringContainsString(
            'cannot be edited',
            (string)normalize_mvt_input($edited, $current, 'landing')
        );
        $this->assertStringContainsString(
            'cannot be removed',
            (string)normalize_mvt_input($removed, $current, 'landing')
        );
    }

    public function testFlowNormalizationRejectsDuplicatePathName(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $path = [
            'name' => 'P1',
            'weight' => 50,
            'active' => true,
            'steps' => [['action' => 'folder', 'name' => 'landing', 'loadtype' => 'base']],
        ];
        $input = [
            'flows' => [[
                'name' => 'Flow',
                'type' => 'offer',
                'paths' => [$path, $path],
            ]],
        ];

        $this->assertStringContainsString(
            'cannot be added twice',
            (string)normalize_flow_input($input, ['flows' => []])
        );
    }

    public function testFlowNormalizationRejectsNonLastTerminalStep(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $input = [
            'flows' => [[
                'name' => 'Flow',
                'type' => 'offer',
                'paths' => [[
                    'name' => 'P1',
                    'weight' => 100,
                    'active' => true,
                    'steps' => [
                        ['action' => 'redirect', 'url' => 'https://a.com', 'type' => 302],
                        ['action' => 'folder', 'name' => 'landing', 'loadtype' => 'base'],
                    ],
                ]],
            ]],
        ];

        $this->assertStringContainsString(
            'Only the last step',
            (string)normalize_flow_input($input, ['flows' => []])
        );
    }

    public function testFlowNormalizationAcceptsPathsAndNormalizesWeights(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $input = [
            'flows' => [[
                'name' => 'Flow',
                'type' => 'offer',
                'paths' => [
                    ['name' => 'P1', 'weight' => 30, 'active' => true, 'steps' => [
                        ['action' => 'folder', 'name' => 'pre', 'loadtype' => 'base'],
                        ['action' => 'folder', 'name' => 'land', 'loadtype' => 'direct'],
                    ]],
                    ['name' => 'P2', 'weight' => 10, 'active' => false, 'steps' => [
                        ['action' => 'redirect', 'url' => 'https://a.com', 'type' => 302],
                    ]],
                ],
            ]],
        ];

        $this->assertNull(normalize_flow_input($input, ['flows' => []]));
        $this->assertSame(75, $input['flows'][0]['paths'][0]['weight']);
        $this->assertSame(25, $input['flows'][0]['paths'][1]['weight']);
        $this->assertFalse($input['flows'][0]['paths'][1]['active']);
        $this->assertArrayNotHasKey('steps', $input['flows'][0]);
    }

    // ── FlowSettings Thompson defaults ──

    public function testFlowSettingsThompsonDefaults(): void
    {
        $data = [
            'paths' => [['name' => 'P1', 'weight' => 100, 'active' => true, 'steps' => [
                ['action' => 'folder', 'name' => 'l', 'loadtype' => 'base'],
            ]]]
        ];
        $flow = FlowSettings::fromArray($data);
        $this->assertEquals('equal', $flow->distribution);
        $this->assertEquals('Lead', $flow->optimize_for);
    }

    public function testFlowSettingsThompsonExplicit(): void
    {
        $data = [
            'paths' => [['name' => 'P1', 'weight' => 100, 'active' => true, 'steps' => [
                ['action' => 'folder', 'name' => 'l', 'loadtype' => 'base'],
            ]]],
            'distribution' => 'thompson',
            'optimize_for' => 'Purchase'
        ];
        $flow = FlowSettings::fromArray($data);
        $this->assertEquals('thompson', $flow->distribution);
        $this->assertEquals('Purchase', $flow->optimize_for);
    }

    public function testFlowNormalizationOptimizeForUsesStatusCatalog(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $current = ['conversions' => ['statuses' => [
            ['name' => 'Lead', 'aliases' => []],
            ['name' => 'Purchase', 'aliases' => []],
            ['name' => 'FTD', 'aliases' => []],
        ]]];
        $input = ['flows' => [[
            'name' => 'F',
            'type' => 'offer',
            'distribution' => 'thompson',
            'optimize_for' => 'FTD',
            'paths' => [[
                'name' => 'P', 'weight' => 100, 'active' => true,
                'steps' => [['action' => 'folder', 'name' => 'l', 'loadtype' => 'base']],
            ]],
        ]]];

        $this->assertNull(normalize_flow_input($input, $current));
        $input['flows'][0]['optimize_for'] = 'Unknown';
        $this->assertStringContainsString(
            'not in the conversion status catalog',
            (string)normalize_flow_input($input, $current)
        );
    }

    public function testFlowNormalizationRejectsHttpResponseOutsideTrafficBack(): void
    {
        require_once __DIR__ . '/../../code/admin/campeditor.php';

        $input = [
            'flows' => [[
                'name' => 'Flow',
                'type' => 'offer',
                'paths' => [[
                    'name' => 'P1',
                    'weight' => 100,
                    'active' => true,
                    'steps' => [['action' => 'error', 'errorcode' => 404]],
                ]],
            ]],
        ];

        $this->assertStringContainsString(
            'only in the Traffic Back',
            (string)normalize_flow_input($input, ['flows' => []])
        );
        $this->assertNull(normalize_flow_input($input, ['flows' => []], true));
    }

    public function testMvtUsesAppendOnlyArrayPositionsForIdsAndCodes(): void
    {
        $step = StepSettings::fromArray([
            'action' => 'folder',
            'folders' => [$this->folder('landing', 100, [
                'enabled' => true,
                'tests' => [[
                    'active' => true,
                    'values' => [
                        ['active' => true, 'value' => 'A HTML'],
                        ['active' => false, 'value' => 'B HTML'],
                        ['active' => true, 'value' => 'C HTML'],
                    ],
                ]],
            ])],
            'redirect' => ['urls' => [], 'type' => 302],
        ]);

        $this->assertTrue($step->getMvt('landing')->enabled);
        $this->assertSame('A', MvtSettings::valueCode(0));
        $this->assertSame('Z', MvtSettings::valueCode(25));
        $this->assertSame('AA', MvtSettings::valueCode(26));
        $this->assertSame(26, MvtSettings::valueIndex('AA'));
        $this->assertFalse($step->getMvt('landing')->tests[0]->values[1]->active);
        $this->assertArrayNotHasKey('weights', json_decode(json_encode($step), true));
        $this->assertArrayNotHasKey('folderloadtypes', json_decode(json_encode($step), true));
    }
}
