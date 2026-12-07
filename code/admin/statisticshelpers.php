<?php
/**
 * Shared helpers for the per-campaign statistics page and its JSON data endpoint.
 */

require_once __DIR__ . '/../campaign.php';

/**
 * MVT placements available for the campaign, in the shape the statistics editor expects.
 */
function statistics_mvt_placements(Campaign $campaign): array
{
    $placements = [];
    foreach ($campaign->offerFlows() as $flow) {
        foreach ($flow->paths as $path) {
            foreach ($path->steps as $stepIndex => $step) {
                if (!$step->isFolder() || $step->mvt->tests === []) {
                    continue;
                }
                $placements[] = [
                    'flow' => $flow->name,
                    'path' => $path->name,
                    'step' => $stepIndex,
                    'landing' => $step->folderName,
                    'tests' => $step->mvt->tests,
                ];
            }
        }
    }
    return $placements;
}

function normalize_stats_mvt_grouping(array $requested, array $placements): array
{
    $requestedTests = is_array($requested['tests'] ?? null)
        ? $requested['tests']
        : ((int)($requested['test'] ?? 0) > 0 ? [$requested['test']] : []);
    $requested = [
        'flow' => (string)($requested['flow'] ?? ''),
        'path' => (string)($requested['path'] ?? ''),
        'step' => isset($requested['step']) ? (int)$requested['step'] : -1,
        'landing' => (string)($requested['landing'] ?? ''),
        'tests' => array_values(array_unique(array_filter(array_map(
            static fn($test): int => (int)$test,
            $requestedTests
        ), static fn(int $test): bool => $test > 0))),
    ];
    $matches = [];
    foreach ($placements as $placement) {
        if (
            $placement['flow'] === $requested['flow']
            && $placement['step'] === $requested['step']
            && $placement['landing'] === $requested['landing']
            && ($requested['path'] === '' || $placement['path'] === $requested['path'])
            && array_reduce(
                $requested['tests'],
                static fn(bool $valid, int $test): bool => $valid && isset($placement['tests'][$test - 1]),
                true
            )
        ) {
            $matches[] = $placement;
        }
    }
    if ($matches === []) {
        return [];
    }
    // Legacy tables saved before paths: adopt the path when unambiguous.
    if ($requested['path'] === '') {
        if (count($matches) !== 1) {
            return [];
        }
        $requested['path'] = (string)$matches[0]['path'];
    }
    return $requested;
}

/**
 * Builds the dataset for one saved statistics table of a campaign.
 */
function query_campaign_stats_dataset(
    $db,
    $tableSettings,
    ?int $campId,
    array $timeRange,
    string $timezone,
    array $mvtPlacements
): array {
    return $db->get_statistics(
        $tableSettings->columns,
        $tableSettings->groupby,
        $campId,
        $timeRange[0],
        $timeRange[1],
        $timezone,
        isset($tableSettings->filters) ? (array)$tableSettings->filters : [],
        isset($tableSettings->orderby) ? $tableSettings->orderby : [],
        normalize_stats_mvt_grouping(isset($tableSettings->mvt) ? (array)$tableSettings->mvt : [], $mvtPlacements)
    );
}
