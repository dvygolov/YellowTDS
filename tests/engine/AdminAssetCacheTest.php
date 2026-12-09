<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../code/paths.php';

/**
 * Admin scripts and stylesheets are replaced by install updates, so every
 * reference has to carry a cache buster. Otherwise a browser keeps running the
 * previous copy and new UI, such as newly offered filter fields, silently does
 * not appear until a hard reload.
 */
class AdminAssetCacheTest extends TestCase
{
    private const ADMIN_DIR = __DIR__ . '/../../code/admin';

    public function testAssetUrlCarriesModificationTime(): void
    {
        $url = get_admin_asset_url('js/sortable-common.js');

        $this->assertStringContainsString('/admin/js/sortable-common.js', $url);
        $this->assertStringEndsWith('?v=' . filemtime(self::ADMIN_DIR . '/js/sortable-common.js'), $url);
    }

    public function testAssetUrlWithoutFileStaysPlain(): void
    {
        $this->assertStringEndsWith('/admin/js/missing-asset.js', get_admin_asset_url('js/missing-asset.js'));
    }

    #[DataProvider('adminTemplates')]
    public function testTemplatesLoadProjectAssetsWithACacheBuster(string $template, array $assets): void
    {
        $content = (string)file_get_contents(self::ADMIN_DIR . '/' . $template);

        foreach ($assets as $asset) {
            $this->assertStringContainsString(
                "get_admin_asset_url('" . $asset . "')",
                $content,
                "$template must load $asset through get_admin_asset_url()"
            );
        }

        preg_match_all('~<(?:script|link)[^>]+(?:src|href)="([^"]*)"~i', $content, $matches);
        foreach ($matches[1] as $url) {
            $path = ltrim((string)preg_replace('~\?.*$~', '', $url), '/');
            $this->assertNotContains(
                $path,
                $assets,
                "$template loads $path from a bare path; every project asset needs get_admin_asset_url()"
            );
        }
    }

    /** Project-owned assets that change with the code; vendored libraries are out of scope. */
    public static function adminTemplates(): array
    {
        return [
            'columns modal' => [
                'clmnspopup.html',
                ['js/sortable-common.js', 'js/clmnspopup.js', 'css/sortable-common.css', 'css/modal-common.css'],
            ],
            'stats table editor' => [
                'statstableeditor.html',
                ['js/sortable-common.js', 'js/statstableeditor.js', 'css/sortable-common.css', 'css/modal-common.css'],
            ],
            'statistics page' => ['statistics.php', ['js/statsview.js']],
            'global statistics page' => ['stats.php', ['js/statsview.js']],
            'campaign settings page' => ['campsettings.php', ['js/cloneData.js']],
            'settings modal' => ['settingsmodal.php', ['css/modal-common.css']],
        ];
    }
}
