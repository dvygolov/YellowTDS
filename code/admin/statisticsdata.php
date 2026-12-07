<?php
/**
 * JSON dataset for one saved statistics table of a campaign.
 * The statistics page renders its table from this endpoint and reuses it for refreshes,
 * so the table can be reloaded without a page reload.
 */

require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../settings.php';
require_once __DIR__ . '/dates.php';
require_once __DIR__ . '/statisticshelpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$fail = static function (string $message, int $status): void {
    http_response_code($status);
    echo json_encode(['error' => $message]);
    exit;
};

if (!isset($_GET['campId'])) {
    $fail('Campaign Id not found in URL!', 400);
}
require_once __DIR__ . '/campinit.php';
global $db, $c, $campId;

$tableIndex = (int)($_GET['table'] ?? 0);
$tables = $c->statistics->tables;
if (!isset($tables[$tableIndex])) {
    $fail('Statistics table not found', 404);
}

$timeRange = Dates::get_time_range($c->statistics->timezone);
echo json_encode([
    'data' => query_campaign_stats_dataset(
        $db,
        $tables[$tableIndex],
        (int)$campId,
        $timeRange,
        $c->statistics->timezone,
        statistics_mvt_placements($c)
    ),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
