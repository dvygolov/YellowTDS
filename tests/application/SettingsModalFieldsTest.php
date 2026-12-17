<?php

use PHPUnit\Framework\TestCase;

final class SettingsModalFieldsTest extends TestCase
{
    public function testEveryTextFieldHandledBySettingsJsExistsInTheModal(): void
    {
        $js = file_get_contents(__DIR__ . '/../../code/admin/js/settings.js');
        $modal = file_get_contents(__DIR__ . '/../../code/admin/settingsmodal.php');

        // fillFields() and collectSettings() share one list of text fields.
        preg_match_all("/\\['adminPassword'[^\\]]*\\]/", $js, $lists);
        $this->assertCount(2, $lists[0]);
        $names = [];
        foreach ($lists[0] as $list) {
            preg_match_all("/'([A-Za-z]+)'/", $list, $matches);
            $names = array_merge($names, $matches[1]);
        }
        $this->assertContains('apiKey', $names);
        foreach (array_unique($names) as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $modal, "Settings modal has no {$name} field");
        }
    }

    public function testControlsBoundBySettingsJsExistInTheModal(): void
    {
        $modal = file_get_contents(__DIR__ . '/../../code/admin/settingsmodal.php');
        $controls = [
            'id="managementApiKey"',
            'id="generateApiKey"',
            'id="copyApiKey"',
            'id="saveSettings"',
            'id="closeSettings"',
            'id="cancelSettings"',
            'id="randomizeStorage"',
            'id="addCurrentAdminDomain"',
            'id="addCurrentAdminIp"',
            'id="vpnMode"',
            'id="settingsForm"',
            'id="settingsLoading"',
            'id="pluginErrors"',
            'name="useUTP"',
            'name="debug"',
            'name="geoBasesAutoUpdate"',
            'name="timezone"',
            'name="conversionAttribution"',
            'name="logRetentionDays"',
        ];
        foreach ($controls as $marker) {
            $this->assertStringContainsString($marker, $modal, "Settings modal has no {$marker}");
        }
    }
}
