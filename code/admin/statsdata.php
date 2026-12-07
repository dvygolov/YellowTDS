<?php
/**
 * JSON dataset for one saved view of the global statistics page.
 * The page renders its table from this endpoint and reuses it for refreshes,
 * so the table can be reloaded without a page reload.
 */

require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../settings.php';
require_once __DIR__ . '/dates.php';
require_once __DIR__ . '/statshelpers.php';

global $db;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$gs = $db->get_common_settings();
$view = resolve_statistics_view(
    statistics_views($gs),
    isset($_GET['view']) ? (int)$_GET['view'] : null
);
if ($view === null) {
    echo json_encode(['data' => []]);
    exit;
}

$timeRange = Dates::get_time_range($gs['statistics']['timezone']);
echo json_encode([
    'data' => query_view_stats_dataset($db, $view, $timeRange, $gs['statistics']['timezone']),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
