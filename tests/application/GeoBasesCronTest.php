<?php

use PHPUnit\Framework\TestCase;

final class GeoBasesCronTest extends TestCase
{
    private string $cron;
    private string $updater;

    protected function setUp(): void
    {
        $this->cron = (string) file_get_contents(__DIR__ . '/../../code/cron/refresh_geo_bases.php');
        $this->updater = (string) file_get_contents(__DIR__ . '/../../code/bases/update.php');
    }

    public function testCronScriptIsCliOnly(): void
    {
        $this->assertStringContainsString("if (PHP_SAPI !== 'cli')", $this->cron);
        $this->assertStringContainsString('http_response_code(404);', $this->cron);
    }

    public function testCronScriptSkipsDownloadWhenAutoUpdateIsOff(): void
    {
        $this->assertStringContainsString("\$cloSettings['geoBasesAutoUpdate']", $this->cron);
        $this->assertMatchesRegularExpression('/geoBasesAutoUpdate.*?exit\(0\);/s', $this->cron);
    }

    public function testWebUpdaterAndCronShareOneDownloadImplementation(): void
    {
        $shared = (string) file_get_contents(__DIR__ . '/../../code/bases/geobases.php');

        $this->assertStringContainsString('require_once __DIR__ . "/geobases.php";', $this->updater);
        $this->assertStringContainsString("require_once __DIR__ . '/../bases/geobases.php';", $this->cron);
        $this->assertStringContainsString('function download_geo_base', $shared);
        $this->assertStringNotContainsString('function download_geo_base', $this->updater);
        $this->assertStringNotContainsString('function download_geo_base', $this->cron);
    }
}
