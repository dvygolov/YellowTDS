<?php
/**
 * Shared helpers for the global statistics page and its JSON data endpoint.
 */

/**
 * Saved views that can be rendered: a name, columns and at least one dimension.
 */
function statistics_views(array $gs): array
{
    $views = $gs['statistics']['views'] ?? [];
    return is_array($views) ? array_values(array_filter(
        $views,
        static fn($view): bool => is_array($view)
            && isset($view['id'], $view['name'], $view['columns'], $view['groupby'])
            && is_array($view['columns'])
            && $view['columns'] !== []
            && is_array($view['groupby'])
            && $view['groupby'] !== []
    )) : [];
}

/**
 * Returns the requested view, falling back to the first saved view.
 */
function resolve_statistics_view(array $views, ?int $viewId): ?array
{
    foreach ($views as $view) {
        if ((int)$view['id'] === $viewId) {
            return $view;
        }
    }
    return $views[0] ?? null;
}

/**
 * Builds the dataset of one saved view across all campaigns.
 */
function query_view_stats_dataset($db, array $view, array $timeRange, string $timezone): array
{
    return $db->get_statistics(
        $view['columns'],
        $view['groupby'],
        null,
        $timeRange[0],
        $timeRange[1],
        $timezone,
        isset($view['filters']) && is_array($view['filters']) ? $view['filters'] : [],
        isset($view['orderby']) && is_array($view['orderby']) ? $view['orderby'] : []
    );
}
