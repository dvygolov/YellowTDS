<?php

require_once __DIR__ . '/../campaign.php';
require_once __DIR__ . '/clmns.php';

/**
 * Builds the metric, dimension and status catalog for the global statistics page.
 * The catalog is a union of every campaign's event and conversion status settings.
 */
final class GlobalStatsCatalog
{
    public static function build(array $campaignRows): array
    {
        $eventColumns = [];
        $statuses = [];
        $seenStatuses = [];

        foreach ($campaignRows as $row) {
            $settings = is_array($row['settings'] ?? null) ? $row['settings'] : [];

            $events = EventSettings::fromArray($settings['events'] ?? []);
            foreach (AvailableColumns::get_event_columns($events) as $column) {
                $field = (string)($column['field'] ?? '');
                if ($field !== '' && !isset($eventColumns[$field])) {
                    $eventColumns[$field] = $column;
                }
            }

            $conversions = ConversionSettings::fromArray($settings['conversions'] ?? []);
            foreach ($conversions->statusNames() as $status) {
                $key = strtolower($status);
                if (isset($seenStatuses[$key])) {
                    continue;
                }
                $seenStatuses[$key] = true;
                $statuses[] = $status;
            }
        }

        return [
            'columns' => array_merge(AvailableColumns::$statsColumns, array_values($eventColumns)),
            'dimensions' => AvailableColumns::get_global_groupby_columns(),
            'statuses' => $statuses,
        ];
    }
}
