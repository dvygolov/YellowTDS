<?php
/**
 * JSON dataset for the campaign list table on the dashboard.
 * The dashboard itself renders the table from this endpoint and reuses it for refreshes,
 * so the table can be reloaded without a page reload.
 */

require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../settings.php';
require_once __DIR__ . '/dates.php';

global $db;

$gs = $db->get_common_settings();
$timeRange = Dates::get_time_range($gs['statistics']['timezone']);
$dataset = $db->get_campaigns(
    $timeRange[0],
    $timeRange[1],
    array_column($gs['statistics']['table'], 'field'),
    $gs['statistics']['campaignsFilters'] ?? []
);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['data' => $dataset], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
