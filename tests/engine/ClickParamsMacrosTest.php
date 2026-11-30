<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/TestDb.php';

/**
 * Visitor query params must be stored from click_params['qs'] (correct for
 * direct, JS Connect and PHP Connect), and {c.*} macros must resolve from qs.
 */
final class ClickParamsMacrosTest extends TestCase
{
    private string $dbPath;
    private TestDb $db;
    private string $savedQueryString;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/ywb_click_params_' . bin2hex(random_bytes(6)) . '.db';
        $this->db = new TestDb($this->dbPath);
        $this->db->initSchema();
        $sqlite = new SQLite3($this->dbPath);
        $sqlite->exec("INSERT INTO campaigns (id, name, settings) VALUES (1, 'Test', '{}')");
        $sqlite->close();
        $GLOBALS['db'] = $this->db;
        $this->savedQueryString = $_SERVER['QUERY_STRING'] ?? '';
    }

    protected function tearDown(): void
    {
        $_SERVER['QUERY_STRING'] = $this->savedQueryString;
        $this->db->cleanup();
    }

    private function clickParams(array $qs): array
    {
        return [
            'ip' => '1.2.3.4',
            'country' => 'DE',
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
            'qs' => $qs,
        ];
    }

    // ── Storing visitor params ──

    public function testPrefillModeStoresVisitorParamsNotEndpointQuery(): void
    {
        // JS/PHP Connect: the TDS endpoint receives tds_* params, the visitor
        // query arrives via prefill and is already parsed into qs.
        $_SERVER['QUERY_STRING'] = 'tds_qs=dXRtX3NvdXJjZT1mYg%3D%3D&tds_ref=';
        $prepared = $this->db->prepare_black_click_for_transaction(
            $this->clickParams(['utm_source' => 'fb', 'sub1' => 'hello']),
            1
        );

        $this->assertSame(
            ['utm_source' => 'fb', 'sub1' => 'hello'],
            json_decode($prepared['params'], true)
        );
    }

    public function testDirectModeStoresVisitorParams(): void
    {
        $_SERVER['QUERY_STRING'] = 'utm_source=fb&sub1=hello';
        $prepared = $this->db->prepare_black_click_for_transaction(
            $this->clickParams(['utm_source' => 'fb', 'sub1' => 'hello']),
            1
        );

        $this->assertSame(
            ['utm_source' => 'fb', 'sub1' => 'hello'],
            json_decode($prepared['params'], true)
        );
    }

    public function testCpcExtractedFromVisitorParamsInPrefillMode(): void
    {
        $_SERVER['QUERY_STRING'] = 'tds_qs=Y3BjPTAuNQ%3D%3D';
        $prepared = $this->db->prepare_black_click_for_transaction(
            $this->clickParams(['cpc' => '0.5', 'utm_source' => 'fb']),
            1
        );

        $this->assertSame('0.5', $prepared['cpc']);
        $this->assertSame(['utm_source' => 'fb'], json_decode($prepared['params'], true));
    }

    public function testEmptyQsStoresEmptyParams(): void
    {
        $_SERVER['QUERY_STRING'] = 'tds_qs=&tds_ref=';
        $prepared = $this->db->prepare_black_click_for_transaction($this->clickParams([]), 1);

        $this->assertSame([], json_decode($prepared['params'], true));
    }

    public function testWhiteClickStoresVisitorParams(): void
    {
        $_SERVER['QUERY_STRING'] = 'tds_qs=dXRtX3NvdXJjZT1mYg%3D%3D';
        $this->assertTrue($this->db->add_white_click(
            $this->clickParams(['utm_source' => 'fb']),
            'country',
            1,
            'Safe Flow',
            'white-a'
        ));

        $sqlite = new SQLite3($this->dbPath);
        $row = $sqlite->querySingle('SELECT params FROM blocked', true);
        $sqlite->close();
        $this->assertSame(['utm_source' => 'fb'], json_decode($row['params'], true));
    }

    // ── {c.*} macro resolution ──

    public function testCustomMacroResolvesFromQsWithoutDbRecord(): void
    {
        $mp = new MacrosProcessor(null, $this->clickParams(['utm_source' => 'fb']), 'MISSING_CLICK', '');
        $this->assertSame(
            'https://offer.tld/?src=fb&cid=MISSING_CLICK',
            $mp->replace_url_macros('https://offer.tld/?src={c.utm_source}&cid={clickid}')
        );
    }

    public function testCustomMacroStillFallsBackToDbParams(): void
    {
        $this->db->seedClicks([[
            'clickid' => 'CLICK_DB',
            'params' => json_encode(['sub2' => 'from-db']),
        ]]);
        $mp = new MacrosProcessor(null, null, 'CLICK_DB', '');
        $this->assertSame(
            'https://offer.tld/?s=from-db',
            $mp->replace_url_macros('https://offer.tld/?s={c.sub2}')
        );
    }

    public function testUnknownMacroStaysLiteral(): void
    {
        $this->db->seedClicks([['clickid' => 'CLICK_X', 'params' => '{}']]);
        $mp = new MacrosProcessor(null, $this->clickParams([]), 'CLICK_X', '');
        $this->assertSame(
            'https://offer.tld/?src=%7Bc.missing%7D',
            $mp->replace_url_macros('https://offer.tld/?src={c.missing}')
        );
    }

    public function testEmbeddedMacroIsNotReplaced(): void
    {
        $mp = new MacrosProcessor(null, $this->clickParams(['utm_source' => 'fb']), 'CLICK_Y', '');
        $this->assertSame(
            'https://offer.tld/?sub=fb_%7Bc.utm_source%7D',
            $mp->replace_url_macros('https://offer.tld/?sub=fb_{c.utm_source}')
        );
    }
}