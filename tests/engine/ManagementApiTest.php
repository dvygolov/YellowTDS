<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/TestDb.php';
require_once __DIR__ . '/../../code/managementapi.php';
require_once __DIR__ . '/../../code/api/updateparams.php';

final class ManagementApiTest extends TestCase
{
    private const KEY = '0123456789abcdef0123456789abcdef';

    private TestDb $db;
    private string $dbPath;
    private array $campaignSettings;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/yellowtds_manage_' . uniqid() . '.db';
        $this->db = new TestDb($this->dbPath);
        $this->db->initSchema();
        $this->campaignSettings = json_decode(
            (string)file_get_contents(__DIR__ . '/../../code/db/default.json'),
            true
        );
        $this->campaignSettings['statistics']['timezone'] = 'UTC';
        $this->campaignSettings['domains'] = ['alpha.example', 'www.alpha.example'];
        $this->db->seedCampaign(1, 'Alpha', $this->campaignSettings);
        $betaSettings = $this->campaignSettings;
        $betaSettings['domains'] = ['beta.example'];
        $this->db->seedCampaign(2, 'Beta', $betaSettings);
        $this->db->seedClicks([
            [
                'clickid' => 'clk-1',
                'userid' => 'u1',
                'campaign_id' => 1,
                'time' => 1700000000,
                'params' => '{"utm_campaign":"fb","source":"ads"}',
                'cost' => 0,
                'country' => 'US',
                'referer' => 'https://facebook.com/ads',
            ],
            [
                'clickid' => 'clk-2',
                'userid' => 'u2',
                'campaign_id' => 1,
                'time' => 1700003600,
                'params' => '{"utm_campaign":"fb"}',
                'cost' => 0,
                'country' => 'DE',
            ],
            [
                'clickid' => 'clk-3',
                'userid' => 'u3',
                'campaign_id' => 1,
                'time' => 1700007200,
                'params' => '{"utm_campaign":"tt"}',
                'cost' => 1.5,
                'country' => 'US',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->db->cleanup();
    }

    public function testMissingKeyIsHiddenOutsideDebug(): void
    {
        $result = ManagementApi::handleHttp('POST', [], '{"action":"campaigns.list"}', $this->apiSettings(false), $this->db);
        $this->assertSame(404, $result['status']);
        $this->assertSame('Not Found', $result['body']);
        $this->assertTrue($result['plain']);
    }

    public function testWrongKeyIsHiddenOutsideDebug(): void
    {
        $result = ManagementApi::handleHttp(
            'POST',
            ['X-Ytds-Key' => 'ffffffffffffffffffffffffffffffff'],
            '{"action":"campaigns.list"}',
            $this->apiSettings(false),
            $this->db
        );
        $this->assertSame(404, $result['status']);
        $this->assertSame('Not Found', $result['body']);
    }

    public function testDisabledApiIsHidden(): void
    {
        $settings = $this->apiSettings(false);
        $settings['apiKey'] = '';
        $result = ManagementApi::handleHttp(
            'POST',
            ['X-Ytds-Key' => self::KEY],
            '{"action":"campaigns.list"}',
            $settings,
            $this->db
        );
        $this->assertSame(404, $result['status']);
        $this->assertSame('Not Found', $result['body']);
    }

    public function testDebugShowsUnauthorizedJson(): void
    {
        $result = ManagementApi::handleHttp('POST', [], '{"action":"campaigns.list"}', $this->apiSettings(true), $this->db);
        $this->assertSame(401, $result['status']);
        $this->assertFalse($result['body']['ok']);
        $this->assertSame('unauthorized', $result['body']['code']);
    }

    public function testGetIsHiddenOutsideDebug(): void
    {
        $result = ManagementApi::handleHttp('GET', ['X-Ytds-Key' => self::KEY], '', $this->apiSettings(false), $this->db);
        $this->assertSame(404, $result['status']);
        $this->assertSame('Not Found', $result['body']);
    }

    public function testCampaignsList(): void
    {
        $result = $this->call(['action' => 'campaigns.list']);
        $this->assertSame(200, $result['status']);
        $this->assertTrue($result['body']['ok']);
        $names = array_column($result['body']['data']['campaigns'], 'name');
        $this->assertSame(['Alpha', 'Beta'], $names);
    }

    public function testClickGetAndUpdateBySubid(): void
    {
        $got = $this->call(['action' => 'click.get', 'subid' => 'clk-1']);
        $this->assertSame(200, $got['status']);
        $this->assertSame('clk-1', $got['body']['data']['clickid']);
        $this->assertSame('fb', $got['body']['data']['params']['utm_campaign']);
        $this->assertSame(0.0, $got['body']['data']['cost']);

        $updated = $this->call([
            'action' => 'click.update',
            'clickid' => 'clk-1',
            'params' => ['buyer' => 'john', 'utm_campaign' => 'fb2'],
            'cost' => 2.5,
        ]);
        $this->assertSame(200, $updated['status']);
        $this->assertSame('john', $updated['body']['data']['params']['buyer']);
        $this->assertSame('fb2', $updated['body']['data']['params']['utm_campaign']);
        $this->assertSame('ads', $updated['body']['data']['params']['source']);
        $this->assertEqualsWithDelta(2.5, $updated['body']['data']['cost'], 0.0001);

        $cleared = $this->call([
            'action' => 'click.update',
            'clickid' => 'clk-1',
            'params' => ['source' => null],
        ]);
        $this->assertArrayNotHasKey('source', $cleared['body']['data']['params']);
    }

    public function testClickNotFoundWithValidKey(): void
    {
        $result = $this->call(['action' => 'click.get', 'clickid' => 'missing']);
        $this->assertSame(404, $result['status']);
        $this->assertSame('click_not_found', $result['body']['code']);
        $this->assertFalse($result['body']['ok']);
    }

    public function testCostDistributeSplitsEvenly(): void
    {
        $result = $this->call([
            'action' => 'cost.distribute',
            'campaign_id' => 1,
            'from' => 1700000000,
            'to' => 1700007200,
            'amount' => 30,
            'filters' => ['params' => ['utm_campaign' => 'fb']],
        ]);
        $this->assertSame(200, $result['status']);
        $this->assertSame(2, $result['body']['data']['updated']);
        $this->assertEqualsWithDelta(15.0, $result['body']['data']['cost_per_click'], 0.0001);

        $first = $this->db->get_click_by_clickid('clk-1');
        $second = $this->db->get_click_by_clickid('clk-2');
        $third = $this->db->get_click_by_clickid('clk-3');
        $this->assertEqualsWithDelta(15.0, (float)$first['cost'], 0.0001);
        $this->assertEqualsWithDelta(15.0, (float)$second['cost'], 0.0001);
        $this->assertEqualsWithDelta(1.5, (float)$third['cost'], 0.0001);
    }

    public function testCostDistributeRejectsUnknownCampaign(): void
    {
        $result = $this->call([
            'action' => 'cost.distribute',
            'campaign_id' => 999,
            'from' => 1700000000,
            'to' => 1700007200,
            'amount' => 30,
        ]);
        $this->assertSame(404, $result['status']);
        $this->assertSame('campaign_not_found', $result['body']['code']);
    }

    public function testCostDistributeAcrossCampaignsWithoutCampaignId(): void
    {
        $this->db->seedClicks([
            [
                'clickid' => 'clk-4',
                'userid' => 'u4',
                'campaign_id' => 2,
                'time' => 1700003600,
                'params' => '{"utm_campaign":"fb"}',
                'cost' => 0,
                'country' => 'FR',
            ],
        ]);

        $result = $this->call([
            'action' => 'cost.distribute',
            'from' => 1700000000,
            'to' => 1700007200,
            'amount' => 30,
            'filters' => ['params' => ['utm_campaign' => 'fb']],
        ]);
        $this->assertSame(200, $result['status']);
        $this->assertNull($result['body']['data']['campaign_id']);
        $this->assertSame(3, $result['body']['data']['updated']);
        $this->assertEqualsWithDelta(10.0, $result['body']['data']['cost_per_click'], 0.0001);

        $first = $this->db->get_click_by_clickid('clk-1');
        $second = $this->db->get_click_by_clickid('clk-2');
        $fourth = $this->db->get_click_by_clickid('clk-4');
        $third = $this->db->get_click_by_clickid('clk-3');
        $this->assertEqualsWithDelta(10.0, (float)$first['cost'], 0.0001);
        $this->assertEqualsWithDelta(10.0, (float)$second['cost'], 0.0001);
        $this->assertEqualsWithDelta(10.0, (float)$fourth['cost'], 0.0001);
        $this->assertEqualsWithDelta(1.5, (float)$third['cost'], 0.0001);
    }

    public function testCostDistributeAcrossCampaignsWithoutMatches(): void
    {
        $result = $this->call([
            'action' => 'cost.distribute',
            'from' => 1700000000,
            'to' => 1700007200,
            'amount' => 30,
            'filters' => ['params' => ['utm_campaign' => 'nope']],
        ]);
        $this->assertSame(404, $result['status']);
        $this->assertSame('clicks_not_found', $result['body']['code']);
    }

    public function testStatsGetReturnsRows(): void
    {
        $result = $this->call([
            'action' => 'stats.get',
            'campaign_id' => 1,
            'from' => '2023-11-14',
            'to' => '2023-11-15',
            'columns' => ['clicks', 'costs'],
            'groupby' => ['country'],
        ]);
        $this->assertSame(200, $result['status']);
        $this->assertNotEmpty($result['body']['data']['rows']);
        $this->assertGreaterThanOrEqual(1, (int)$result['body']['data']['rows'][0]['clicks']);

        $contains = $this->call([
            'action' => 'stats.get',
            'campaign_id' => 1,
            'from' => '2023-11-14',
            'to' => '2023-11-15',
            'columns' => ['clicks'],
            'groupby' => ['country'],
            'filters' => ['rules' => [
                ['field' => 'referer', 'operator' => 'contains', 'value' => 'facebook'],
            ]],
        ]);
        $this->assertSame(200, $contains['status']);
        $this->assertSame(1, (int)$contains['body']['data']['rows'][0]['clicks']);

        $notContains = $this->call([
            'action' => 'stats.get',
            'campaign_id' => 1,
            'from' => '2023-11-14',
            'to' => '2023-11-15',
            'columns' => ['clicks'],
            'filters' => ['rules' => [
                ['field' => 'referer', 'operator' => 'not_contains', 'value' => 'facebook'],
            ]],
        ]);
        $this->assertSame(200, $notContains['status']);
        $this->assertSame(2, (int)$notContains['body']['data']['rows'][0]['clicks']);

        $invalidValue = $this->call([
            'action' => 'stats.get',
            'campaign_id' => 1,
            'from' => '2023-11-14',
            'to' => '2023-11-15',
            'filters' => ['rules' => [
                ['field' => 'referer', 'operator' => 'contains', 'value' => ['facebook']],
            ]],
        ]);
        $this->assertSame(422, $invalidValue['status']);
    }

    public function testBearerKeyAndJsonKeyAreAccepted(): void
    {
        $bearer = ManagementApi::handleHttp(
            'POST',
            ['Authorization' => 'Bearer ' . self::KEY],
            json_encode(['action' => 'campaigns.list']),
            $this->apiSettings(false),
            $this->db
        );
        $this->assertSame(200, $bearer['status']);

        $jsonKey = ManagementApi::handleHttp(
            'POST',
            [],
            json_encode(['action' => 'campaigns.list', 'key' => self::KEY]),
            $this->apiSettings(false),
            $this->db
        );
        $this->assertSame(200, $jsonKey['status']);
    }

    public function testCampaignGetReturnsDomains(): void
    {
        $result = $this->call(['action' => 'campaigns.get', 'campaign_id' => 1]);
        $this->assertSame(200, $result['status']);
        $this->assertSame('Alpha', $result['body']['data']['name']);
        $this->assertSame(['alpha.example', 'www.alpha.example'], $result['body']['data']['domains']);
        $this->assertSame('UTC', $result['body']['data']['timezone']);

        $missing = $this->call(['action' => 'campaigns.get', 'campaign_id' => 999]);
        $this->assertSame(404, $missing['status']);
        $this->assertSame('campaign_not_found', $missing['body']['code']);
    }

    public function testTokensListAndValues(): void
    {
        $list = $this->call([
            'action' => 'tokens.list',
            'campaign_id' => 1,
            'from' => 1700000000,
            'to' => 1700007200,
        ]);
        $this->assertSame(200, $list['status']);
        $this->assertSame(['source', 'utm_campaign'], $list['body']['data']['tokens']);

        $values = $this->call([
            'action' => 'tokens.values',
            'campaign_id' => 1,
            'field' => 'utm_campaign',
            'from' => 1700000000,
            'to' => 1700007200,
        ]);
        $this->assertSame(200, $values['status']);
        $this->assertSame(['fb', 'tt'], $values['body']['data']['values']);

        $sourceValues = $this->call([
            'action' => 'tokens.values',
            'campaign_id' => 1,
            'field' => 'param.source',
            'from' => 1700000000,
            'to' => 1700007200,
        ]);
        $this->assertSame(['ads'], $sourceValues['body']['data']['values']);
    }

    public function testLegacyUpdateparamsHidesErrorsOutsideDebug(): void
    {
        $hidden = updateparams_process([], $this->db, false);
        $this->assertSame(404, $hidden['status']);
        $this->assertSame('Not Found', $hidden['body']);

        $missing = updateparams_process(['clickid' => 'missing'], $this->db, false);
        $this->assertSame(404, $missing['status']);
        $this->assertSame('Not Found', $missing['body']);

        $updated = updateparams_process(['clickid' => 'clk-1', 'email' => 'a@b.c', 'cost' => '9'], $this->db, true);
        $this->assertSame(200, $updated['status']);
        $click = $this->db->get_click_by_clickid('clk-1');
        $this->assertSame('a@b.c', $click['params']['email']);
        $this->assertSame(0.0, (float)$click['cost']);
    }

    public function testCampaignGetReturnsStoredSettings(): void
    {
        $result = $this->call(['action' => 'campaigns.get', 'campaign_id' => 1]);
        $this->assertSame(200, $result['status']);
        $data = $result['body']['data'];
        $this->assertSame(1, $data['id']);
        $this->assertSame('Alpha', $data['name']);
        $this->assertSame(['alpha.example', 'www.alpha.example'], $data['domains']);
        $this->assertSame('UTC', $data['timezone']);
        $this->assertSame($this->campaignSettings, $data['settings']);
        $this->assertSame('test', $data['settings']['apikey']);
    }

    public function testCampaignCreateFromDefaultsAppliesSettingsPatch(): void
    {
        $result = $this->call([
            'action' => 'campaigns.create',
            'name' => '  Gamma ',
            'settings' => [
                'domains' => ['Gamma.example'],
                'black' => ['jsconnect' => 'iframe'],
            ],
        ]);
        $this->assertSame(200, $result['status']);
        $this->assertSame('created', $result['body']['code']);
        $data = $result['body']['data'];
        $this->assertSame(3, $data['id']);
        $this->assertSame('Gamma', $data['name']);
        $this->assertSame(['gamma.example'], $data['domains']);
        $this->assertSame('iframe', $data['settings']['black']['jsconnect']);
        $this->assertSame($data['settings']['statistics']['timezone'], $data['timezone']);
        $this->assertContains($data['timezone'], timezone_identifiers_list());
        $this->assertCount(2, $data['settings']['flows']);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/', $data['settings']['apikey']);
        $this->assertSame($data['settings'], $this->db->get_campaign_settings(3));

        $list = $this->call(['action' => 'campaigns.list']);
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_column($list['body']['data']['campaigns'], 'name'));
    }

    public function testCampaignCreateCloneGetsNewApiKeyAndNoDomains(): void
    {
        $result = $this->call([
            'action' => 'campaigns.create',
            'name' => 'Alpha Clone',
            'clone_from' => 1,
            'settings' => ['domains' => ['clone.example']],
        ]);
        $this->assertSame(200, $result['status']);
        $data = $result['body']['data'];
        $this->assertSame(3, $data['id']);
        $this->assertSame('Alpha Clone', $data['name']);
        $this->assertSame(['clone.example'], $data['domains']);
        $this->assertSame($this->campaignSettings['flows'], $data['settings']['flows']);
        $this->assertNotSame('test', $data['settings']['apikey']);
        $this->assertSame('test', $this->db->get_campaign_settings(1)['apikey']);
    }

    public function testCampaignCreateValidationFailureLeavesNoCampaign(): void
    {
        $result = $this->call([
            'action' => 'campaigns.create',
            'name' => 'Broken',
            'settings' => ['flows' => [['name' => 'Flow 1', 'type' => 'offer', 'paths' => []]]],
        ]);
        $this->assertSame(422, $result['status']);
        $this->assertSame('campaign_invalid', $result['body']['code']);
        $this->assertSame("Flow 'Flow 1' must contain at least one path.", $result['body']['message']);

        $conflict = $this->call([
            'action' => 'campaigns.create',
            'name' => 'Broken',
            'settings' => ['domains' => ['alpha.example']],
        ]);
        $this->assertSame(409, $conflict['status']);
        $this->assertSame('domain_conflict', $conflict['body']['code']);

        $list = $this->call(['action' => 'campaigns.list']);
        $this->assertSame(['Alpha', 'Beta'], array_column($list['body']['data']['campaigns'], 'name'));
    }

    public function testCampaignCreateRejectsReservedNameAndBadSource(): void
    {
        $this->assertSame(422, $this->call(['action' => 'campaigns.create', 'name' => 'traffic back'])['status']);
        $this->assertSame(422, $this->call(['action' => 'campaigns.create', 'name' => ''])['status']);
        $this->assertSame(422, $this->call(['action' => 'campaigns.create'])['status']);
        $this->assertSame(422, $this->call(['action' => 'campaigns.create', 'name' => 'X', 'clone_from' => 0])['status']);
        $this->assertSame(422, $this->call(['action' => 'campaigns.create', 'name' => 'X', 'clone_from' => 'abc'])['status']);
        $this->assertSame(422, $this->call(['action' => 'campaigns.create', 'name' => 'X', 'settings' => ['domains']])['status']);
        $missing = $this->call(['action' => 'campaigns.create', 'name' => 'X', 'clone_from' => 999]);
        $this->assertSame(404, $missing['status']);
        $this->assertSame('campaign_not_found', $missing['body']['code']);
    }

    public function testCampaignUpdateMergesObjectsAndReplacesLists(): void
    {
        $result = $this->call([
            'action' => 'campaigns.update',
            'campaign_id' => 1,
            'settings' => [
                'domains' => ['new.example'],
                'black' => ['jsconnect' => 'iframe'],
                'scripts' => ['backfix' => ['use' => true, 'urls' => ['https://back.example']]],
            ],
        ]);
        $this->assertSame(200, $result['status']);
        $this->assertSame('updated', $result['body']['code']);
        $settings = $result['body']['data']['settings'];
        $this->assertSame(['new.example'], $result['body']['data']['domains']);
        $this->assertSame('iframe', $settings['black']['jsconnect']);
        $this->assertSame(false, $settings['black']['jsbotdetection']['enabled']);
        $this->assertSame(['https://back.example'], $settings['scripts']['backfix']['urls']);
        $this->assertSame('UTC', $settings['statistics']['timezone']);
        $this->assertSame($this->campaignSettings['flows'], $settings['flows']);
        $this->assertSame($settings, $this->db->get_campaign_settings(1));

        $renamed = $this->call(['action' => 'campaigns.update', 'campaign_id' => 1, 'name' => 'Alpha 2']);
        $this->assertSame(200, $renamed['status']);
        $this->assertSame('Alpha 2', $renamed['body']['data']['name']);
        $this->assertSame('Alpha 2', $this->db->get_campaign_name(1));
        $this->assertSame($settings, $renamed['body']['data']['settings']);

        $this->assertSame(422, $this->call(['action' => 'campaigns.update', 'campaign_id' => 1, 'name' => 'traffic back'])['status']);
        $this->assertSame(400, $this->call(['action' => 'campaigns.update', 'campaign_id' => 1])['status']);
        $this->assertSame(404, $this->call(['action' => 'campaigns.update', 'campaign_id' => 999, 'name' => 'X'])['status']);
    }

    public function testCampaignUpdateRejectsInvalidFlowsWithoutSaving(): void
    {
        $before = $this->db->get_campaign_settings(1);
        $result = $this->call([
            'action' => 'campaigns.update',
            'campaign_id' => 1,
            'settings' => [
                'domains' => ['changed.example'],
                'flows' => [['name' => 'Flow 1', 'type' => 'offer', 'paths' => []]],
            ],
        ]);
        $this->assertSame(422, $result['status']);
        $this->assertSame('campaign_invalid', $result['body']['code']);
        $this->assertStringContainsString('must contain at least one path', $result['body']['message']);
        $this->assertSame($before, $this->db->get_campaign_settings(1));
    }

    public function testCampaignUpdateReportsDomainConflict(): void
    {
        $gamma = $this->campaignSettings;
        $gamma['domains'] = ['gamma.example'];
        $this->db->seedCampaign(3, 'Gamma', $gamma);

        $result = $this->call([
            'action' => 'campaigns.update',
            'campaign_id' => 1,
            'settings' => ['domains' => ['alpha.example', 'gamma.example']],
        ]);
        $this->assertSame(409, $result['status']);
        $this->assertSame('domain_conflict', $result['body']['code']);
        $this->assertSame(
            "Domain 'gamma.example' in campaign 'Gamma' conflicts with 'gamma.example' in campaign 'Alpha'.",
            $result['body']['message']
        );
        $this->assertSame(['alpha.example', 'www.alpha.example'], $this->db->get_campaign_settings(1)['domains']);
    }

    public function testTrafficBackCampaignIsReadableButProtected(): void
    {
        $ensure = new ReflectionMethod(Db::class, 'ensure_traffic_back_campaign');
        $ensure->invoke($this->db);

        $got = $this->call(['action' => 'campaigns.get', 'campaign_id' => 0]);
        $this->assertSame(200, $got['status']);
        $this->assertSame('Traffic Back', $got['body']['data']['name']);
        $this->assertSame([], $got['body']['data']['domains']);

        $updated = $this->call([
            'action' => 'campaigns.update',
            'campaign_id' => 0,
            'settings' => ['black' => ['jsconnect' => 'iframe', 'jsbotdetection' => ['enabled' => true]]],
        ]);
        $this->assertSame(200, $updated['status']);
        $this->assertSame('iframe', $updated['body']['data']['settings']['black']['jsconnect']);
        $this->assertSame(false, $updated['body']['data']['settings']['black']['jsbotdetection']['enabled']);

        $rename = $this->call(['action' => 'campaigns.update', 'campaign_id' => 0, 'name' => 'Nope']);
        $this->assertSame(422, $rename['status']);
        $this->assertSame('traffic_back_protected', $rename['body']['code']);
        $delete = $this->call(['action' => 'campaigns.delete', 'campaign_id' => 0]);
        $this->assertSame(422, $delete['status']);
        $this->assertSame('traffic_back_protected', $delete['body']['code']);

        $stats = $this->call([
            'action' => 'stats.get',
            'campaign_id' => 0,
            'from' => '2023-11-14',
            'to' => '2023-11-15',
        ]);
        $this->assertSame(200, $stats['status']);
        $this->assertIsArray($stats['body']['data']['rows']);

        $negative = $this->call(['action' => 'campaigns.get', 'campaign_id' => -1]);
        $this->assertSame(422, $negative['status']);
        $fractional = $this->call(['action' => 'campaigns.get', 'campaign_id' => 1.5]);
        $this->assertSame(422, $fractional['status']);
    }

    public function testCampaignDelete(): void
    {
        $this->db->seedClicks([['clickid' => 'clk-b', 'userid' => 'ub', 'campaign_id' => 2, 'time' => 1700000000]]);

        $missing = $this->call(['action' => 'campaigns.delete', 'campaign_id' => 999]);
        $this->assertSame(404, $missing['status']);
        $this->assertSame('campaign_not_found', $missing['body']['code']);

        $deleted = $this->call(['action' => 'campaigns.delete', 'campaign_id' => 2]);
        $this->assertSame(200, $deleted['status']);
        $this->assertSame(['id' => 2, 'deleted' => true], $deleted['body']['data']);
        $list = $this->call(['action' => 'campaigns.list']);
        $this->assertSame(['Alpha'], array_column($list['body']['data']['campaigns'], 'name'));
        $this->assertSame(404, $this->call(['action' => 'campaigns.get', 'campaign_id' => 2])['status']);
        $this->assertSame([], $this->db->get_click_by_clickid('clk-b'));
        $this->assertNotSame([], $this->db->get_click_by_clickid('clk-1'));
    }

    public function testFoldersList(): void
    {
        $landings = $this->call(['action' => 'folders.list']);
        $this->assertSame(200, $landings['status']);
        $this->assertSame('landing', $landings['body']['data']['type']);
        $this->assertIsArray($landings['body']['data']['folders']);

        $whites = $this->call(['action' => 'folders.list', 'type' => 'white']);
        $this->assertSame(200, $whites['status']);
        $this->assertSame('white', $whites['body']['data']['type']);

        $invalid = $this->call(['action' => 'folders.list', 'type' => 'banner']);
        $this->assertSame(422, $invalid['status']);
    }

    public function testClicksListPaginatesFiltersAndSorts(): void
    {
        $all = $this->call(['action' => 'clicks.list', 'campaign_id' => 1, 'from' => 1700000000, 'to' => 1700007200]);
        $this->assertSame(200, $all['status']);
        $data = $all['body']['data'];
        $this->assertSame(1, $data['last_page']);
        $this->assertSame(100, $data['size']);
        $this->assertSame(['clk-3', 'clk-2', 'clk-1'], array_column($data['clicks'], 'clickid'));
        $first = $data['clicks'][0];
        $this->assertSame(1.5, $first['cost']);
        $this->assertSame('', $first['path']);
        $this->assertSame(['utm_campaign' => 'tt'], $first['params']);
        $this->assertArrayNotHasKey('unique_hash', $first);

        $paged = $this->call(['action' => 'clicks.list', 'campaign_id' => 1, 'from' => 1700000000, 'to' => 1700007200, 'size' => 2, 'page' => 2]);
        $this->assertSame(2, $paged['body']['data']['last_page']);
        $this->assertSame(['clk-1'], array_column($paged['body']['data']['clicks'], 'clickid'));

        $filtered = $this->call([
            'action' => 'clicks.list',
            'campaign_id' => 1,
            'from' => 1700000000,
            'to' => 1700007200,
            'filters' => ['rules' => [
                ['field' => 'country', 'operator' => '=', 'value' => 'US'],
                ['field' => 'param.utm_campaign', 'operator' => '=', 'value' => 'fb'],
            ]],
        ]);
        $this->assertSame(['clk-1'], array_column($filtered['body']['data']['clicks'], 'clickid'));
        $this->assertSame('fb', $filtered['body']['data']['clicks'][0]['param.utm_campaign']);

        $byReferer = $this->call(['action' => 'clicks.list', 'campaign_id' => 1, 'from' => 1700000000, 'to' => 1700007200, 'filters' => ['rules' => [
            ['field' => 'referer', 'operator' => '=', 'value' => 'https://facebook.com/ads'],
        ]]]);
        $this->assertSame(['clk-1'], array_column($byReferer['body']['data']['clicks'], 'clickid'));

        $refererContains = $this->call(['action' => 'clicks.list', 'campaign_id' => 1, 'from' => 1700000000, 'to' => 1700007200, 'filters' => ['rules' => [
            ['field' => 'referer', 'operator' => 'contains', 'value' => 'FACEBOOK'],
        ]]]);
        $this->assertSame(['clk-1'], array_column($refererContains['body']['data']['clicks'], 'clickid'));

        $refererNotContains = $this->call(['action' => 'clicks.list', 'campaign_id' => 1, 'from' => 1700000000, 'to' => 1700007200, 'filters' => ['rules' => [
            ['field' => 'referer', 'operator' => 'not_contains', 'value' => 'facebook'],
        ]]]);
        $this->assertSame(['clk-3', 'clk-2'], array_column($refererNotContains['body']['data']['clicks'], 'clickid'));

        $sorted = $this->call([
            'action' => 'clicks.list',
            'campaign_id' => 1,
            'from' => 1700000000,
            'to' => 1700007200,
            'sort' => 'param.source',
            'dir' => 'asc',
        ]);
        $this->assertSame('clk-1', $sorted['body']['data']['clicks'][2]['clickid']);
        $this->assertSame('ads', $sorted['body']['data']['clicks'][2]['param.source']);

        $blocked = $this->call([
            'action' => 'clicks.list',
            'campaign_id' => 1,
            'view' => 'blocked',
            'from' => 1700000000,
            'to' => 1700007200,
            'filters' => ['rules' => [['field' => 'reason', 'operator' => 'is_not_null']]],
        ]);
        $this->assertSame(200, $blocked['status']);
        $this->assertSame([], $blocked['body']['data']['clicks']);

        $leads = $this->call(['action' => 'clicks.list', 'campaign_id' => 1, 'view' => 'leads', 'from' => 1700000000, 'to' => 1700007200]);
        $this->assertSame([], $leads['body']['data']['clicks']);

        $range = ['campaign_id' => 1, 'from' => 1700000000, 'to' => 1700007200];
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + ['view' => 'all'])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + ['sort' => '1;DROP'])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + ['dir' => 'up'])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + ['size' => 1001])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + ['size' => 0])['status']);
        // referer is not stored for Safe clicks
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + [
            'view' => 'blocked', 'filters' => ['rules' => [['field' => 'referer', 'operator' => 'is_not_null']]],
        ])['status']);
        $this->assertSame(200, $this->call(['action' => 'clicks.list'] + $range + [
            'view' => 'blocked', 'filters' => ['rules' => [['field' => 'ip', 'operator' => '=', 'value' => '1.2.3.4']]],
        ])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + [
            'filters' => ['rules' => [['field' => 'landing', 'operator' => '=', 'value' => 'x']]],
        ])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + [
            'filters' => ['rules' => [['field' => 'country', 'operator' => 'like', 'value' => 'U%']]],
        ])['status']);
        $this->assertSame(422, $this->call(['action' => 'clicks.list'] + $range + [
            'filters' => ['rules' => [['field' => 'referer', 'operator' => 'contains', 'value' => ['facebook']]]],
        ])['status']);
        $this->assertSame(404, $this->call(['action' => 'clicks.list', 'campaign_id' => 999] + $range)['status']);
    }

    public function testSystemInfo(): void
    {
        $result = $this->call(['action' => 'system.info']);
        $this->assertSame(200, $result['status']);
        $data = $result['body']['data'];
        $this->assertNotSame('', (string)$data['version']);
        $this->assertSame(PHP_VERSION, $data['php_version']);
        $this->assertSame('UTC', $data['timezone']);
        $this->assertFalse($data['debug']);
        $this->assertArrayHasKey('freeBytes', $data['status']['disk']);
        $this->assertArrayHasKey('bytes', $data['status']['database']);
        $this->assertSame(trim((string)file_get_contents(__DIR__ . '/../../code/admin/version.txt')), $data['version']);
    }

    public function testSystemInfoReadsVersionFromRenamedAdminDirectory(): void
    {
        $adminPath = 'tmp-admin-' . bin2hex(random_bytes(4));
        $directory = __DIR__ . '/../../code/' . $adminPath;
        mkdir($directory);
        file_put_contents($directory . '/version.txt', '99.99.99');
        try {
            $settings = $this->apiSettings(false) + ['adminPath' => $adminPath];
            $result = ManagementApi::handleHttp('POST', ['X-Ytds-Key' => self::KEY], '{"action":"system.info"}', $settings, $this->db);
            $this->assertSame('99.99.99', $result['body']['data']['version']);
        } finally {
            unlink($directory . '/version.txt');
            rmdir($directory);
        }
    }

    public function testBodyUpToOneMegabyteIsParsed(): void
    {
        $long = $this->call(['action' => 'click.get', 'clickid' => str_repeat('a', 70000)]);
        $this->assertSame(422, $long['status']);
        $this->assertSame('clickid is too long.', $long['body']['message']);

        $oversized = $this->call(['action' => 'click.get', 'clickid' => str_repeat('a', 1100000)]);
        $this->assertSame(400, $oversized['status']);
        $this->assertSame('Request body is too large.', $oversized['body']['message']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, body: array<string, mixed>|string, plain?: bool}
     */
    private function call(array $payload): array
    {
        return ManagementApi::handleHttp(
            'POST',
            ['X-Ytds-Key' => self::KEY],
            json_encode($payload),
            $this->apiSettings(false),
            $this->db
        );
    }

    /** @return array<string, mixed> */
    private function apiSettings(bool $debug): array
    {
        return [
            'apiKey' => self::KEY,
            'debug' => $debug,
            'timezone' => 'UTC',
        ];
    }
}
