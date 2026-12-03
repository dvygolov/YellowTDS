<?php

/**
 * Shared campaign editor: input normalization and the single save path used by
 * the admin form (admin/campeditor.php) and the management API (managementapi.php).
 *
 * Objects in the incoming payload are merged recursively into the stored settings;
 * lists (flows, paths, steps, URLs, ...) replace the stored lists wholesale.
 */

require_once __DIR__ . '/campaign.php';

function normalize_uniqueness_input(array &$input): ?string
{
    if (!isset($input['uniqueness']) || !is_array($input['uniqueness'])) {
        return null;
    }

    $settings = &$input['uniqueness'];
    $settings['enabled'] = filter_var($settings['enabled'] ?? false, FILTER_VALIDATE_BOOL);

    $method = $settings['method'] ?? '';
    if (!is_string($method) || !in_array($method, UniquenessSettings::METHODS, true)) {
        return 'Invalid uniqueness method.';
    }

    $ttlRaw = $settings['ttl_hours'] ?? null;
    if (is_int($ttlRaw)) {
        $ttl = $ttlRaw;
    } elseif (is_string($ttlRaw) && preg_match('/^\d+$/', $ttlRaw) === 1) {
        $ttl = (int)$ttlRaw;
    } else {
        return 'Uniqueness TTL must be a whole number from 1 to 720 hours.';
    }
    if ($ttl < 1 || $ttl > 720) {
        return 'Uniqueness TTL must be a whole number from 1 to 720 hours.';
    }
    $settings['ttl_hours'] = $ttl;

    if (!is_string($settings['get_parameter'] ?? '')) {
        return 'GET parameter name must be a string.';
    }
    $settings['get_parameter'] = (string)($settings['get_parameter'] ?? '');
    return null;
}

function normalize_event_input(array &$input): ?string
{
    if (!array_key_exists('events', $input)) {
        return null;
    }
    if (!is_array($input['events'])) {
        return 'Invalid Events settings.';
    }
    if (!class_exists(EventSettings::class, false)) {
        require_once __DIR__ . '/../campaign.php';
    }

    $normalized = [];
    foreach ([
        'scroll' => ['maximum' => 100, 'label' => 'Scroll'],
        'time' => ['maximum' => 86400, 'label' => 'Visible-time'],
    ] as $key => $definition) {
        $section = $input['events'][$key] ?? [];
        if (!is_array($section)) {
            return $definition['label'] . ' event settings must be an object.';
        }
        $enabled = normalize_event_boolean($section['use'] ?? false);
        if ($enabled === null) {
            return $definition['label'] . ' event switch is invalid.';
        }
        $thresholds = $section['thresholds'] ?? [];
        if (is_string($thresholds)) {
            $thresholds = explode(',', $thresholds);
        }
        if (!is_array($thresholds)) {
            if ($enabled) {
                return $definition['label'] . ' thresholds must be a comma-separated list.';
            }
            $thresholds = [];
        }

        $values = [];
        foreach ($thresholds as $threshold) {
            if (is_string($threshold) && trim($threshold) === '') {
                continue;
            }
            if (
                (!is_int($threshold) && !is_string($threshold))
                || preg_match('/^\d+$/', trim((string)$threshold)) !== 1
            ) {
                if ($enabled) {
                    return $definition['label'] . ' thresholds must be whole numbers.';
                }
                continue;
            }
            $value = (int)$threshold;
            if ($value < 1 || $value > $definition['maximum']) {
                if ($enabled) {
                    return $definition['label'] . ' threshold is outside the allowed range.';
                }
                continue;
            }
            $values[$value] = $value;
            if ($enabled && count($values) > EventSettings::MAX_THRESHOLDS) {
                return $definition['label'] . ' supports at most '
                    . EventSettings::MAX_THRESHOLDS . ' thresholds.';
            }
        }
        ksort($values);
        $values = array_slice(array_values($values), 0, EventSettings::MAX_THRESHOLDS);
        if ($enabled && $values === []) {
            return 'Add at least one ' . strtolower($definition['label']) . ' threshold before enabling it.';
        }
        $normalized[$key] = ['use' => $enabled, 'thresholds' => $values];
    }

    $performance = $input['events']['performance'] ?? [];
    if (!is_array($performance)) {
        return 'Performance event settings must be an object.';
    }
    $performanceEnabled = normalize_event_boolean($performance['use'] ?? false);
    if ($performanceEnabled === null) {
        return 'Performance event switch is invalid.';
    }
    $normalized['performance'] = ['use' => $performanceEnabled];

    $custom = $input['events']['custom'] ?? [];
    if (!is_array($custom)) {
        return 'Custom events must be a list.';
    }
    if (count($custom) > EventSettings::MAX_CUSTOM_EVENTS) {
        return 'A campaign supports at most ' . EventSettings::MAX_CUSTOM_EVENTS . ' custom events.';
    }
    $customNames = [];
    foreach ($custom as $name) {
        if (!is_string($name)) {
            return 'Custom event names must be strings.';
        }
        $name = trim($name);
        if (preg_match(EventSettings::EVENT_NAME_PATTERN, $name) !== 1) {
            return 'Custom event names must start with a lowercase letter and use only lowercase letters, numbers, and underscores.';
        }
        if (EventSettings::isReservedEventName($name)) {
            return "Custom event name '{$name}' is reserved.";
        }
        if (isset($customNames[$name])) {
            return "Duplicate custom event name: {$name}.";
        }
        $customNames[$name] = $name;
    }
    $normalized['custom'] = array_values($customNames);
    $input['events'] = $normalized;
    return null;
}

function normalize_event_boolean(mixed $value): ?bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) && ($value === 0 || $value === 1)) {
        return (bool)$value;
    }
    if (is_string($value) && in_array(strtolower(trim($value)), ['true', 'false', '1', '0'], true)) {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
    return null;
}

function normalize_conversion_input(array &$input): ?string
{
    if (!isset($input['conversions'])) {
        return null;
    }
    if (!is_array($input['conversions']) || !is_array($input['conversions']['statuses'] ?? null)) {
        return 'Invalid conversion status catalog.';
    }
    if (!class_exists(ConversionSettings::class, false)) {
        require_once __DIR__ . '/../campaign.php';
    }

    try {
        $catalog = ConversionSettings::normalizeStatusCatalog($input['conversions']['statuses']);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
    $input['conversions']['statuses'] = $catalog['statuses'];
    $owners = $catalog['owners'];

    $dedup = &$input['conversions']['deduplication'];
    if (!is_array($dedup ?? null)) {
        $dedup = [];
    }
    $dedup['enabled'] = filter_var($dedup['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    try {
        $dedup['transaction_id_parameters'] = ConversionSettings::normalizeTransactionIdParameters(
            array_key_exists('transaction_id_parameters', $dedup)
                ? $dedup['transaction_id_parameters']
                : ['tid']
        );
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
    $repeatMode = strtolower(trim((string)($dedup['paid_repeat_without_tid'] ?? 'reject')));
    $dedup['paid_repeat_without_tid'] = in_array($repeatMode, ['reject', 'upsell'], true) ? $repeatMode : 'reject';

    $form = &$input['conversions']['form'];
    if (!is_array($form ?? null)) {
        $form = [];
    }
    $form['enabled'] = filter_var($form['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $form['status'] = trim((string)($form['status'] ?? 'Lead')) ?: 'Lead';
    if (!isset($owners[strtolower($form['status'])])) {
        return 'Form conversion status must exist in the campaign catalog.';
    }
    $form['status'] = $owners[strtolower($form['status'])];

    $site = &$input['conversions']['site'];
    if (!is_array($site ?? null)) {
        $site = [];
    }
    $site['enabled'] = filter_var($site['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);

    return null;
}

function normalize_postback_input(array &$input): ?string
{
    if (!array_key_exists('postback', $input)) {
        return null;
    }
    if (!is_array($input['postback'])) {
        return 'Invalid Postbacks settings.';
    }
    if (
        !class_exists(PostbackSettings::class, false)
        || !class_exists(ConversionSettings::class, false)
        || !class_exists(EventSettings::class, false)
    ) {
        require_once __DIR__ . '/../campaign.php';
    }

    $postback = &$input['postback'];
    $pbkey = $postback['pbkey'] ?? [];
    if (!is_array($pbkey)) {
        return 'Invalid key protection settings.';
    }
    $pbkeyEnabled = normalize_event_boolean($pbkey['enabled'] ?? false);
    if ($pbkeyEnabled === null) {
        return 'Key protection switch is invalid.';
    }
    $rawKeys = $pbkey['keys'] ?? [];
    if (is_string($rawKeys)) {
        $rawKeys = explode(',', $rawKeys);
    }
    if (!is_array($rawKeys)) {
        return 'Allowed key values must be a comma-separated list.';
    }
    $keys = [];
    foreach ($rawKeys as $rawKey) {
        if (!is_string($rawKey)) {
            return 'Allowed key values must be strings.';
        }
        $key = trim($rawKey);
        if ($key === '') {
            continue;
        }
        if (strlen($key) > 255 || preg_match('/[\x00-\x1F\x7F]/', $key) === 1) {
            return 'Allowed key values must contain at most 255 characters without control characters.';
        }
        $keys[$key] = $key;
    }
    $keys = array_values($keys);
    if ($pbkeyEnabled && $keys === []) {
        return 'Add at least one allowed key value before enabling Key protection.';
    }
    $postback['pbkey'] = ['enabled' => $pbkeyEnabled, 'keys' => $keys];

    $rawRules = $postback['s2s'] ?? [];
    if (!is_array($rawRules) || !array_is_list($rawRules)) {
        return 'S2S postbacks must be a list.';
    }
    if (count($rawRules) > PostbackSettings::MAX_S2S_POSTBACKS) {
        return 'A campaign supports at most ' . PostbackSettings::MAX_S2S_POSTBACKS . ' S2S postbacks.';
    }

    $conversionSettings = ConversionSettings::fromArray(
        is_array($input['conversions'] ?? null) ? $input['conversions'] : []
    );
    $statusCatalog = [];
    foreach ($conversionSettings->statusNames() as $statusName) {
        $statusCatalog[strtolower($statusName)] = $statusName;
    }
    $eventSettings = EventSettings::fromArray($input['events'] ?? []);
    $eventCatalog = array_fill_keys($eventSettings->getConfiguredEventNames(), true);

    $normalizedRules = [];
    foreach ($rawRules as $index => $rawRule) {
        $label = 'S2S postback #' . ($index + 1);
        if (!is_array($rawRule)) {
            return $label . ' must be an object.';
        }

        $url = $rawRule['url'] ?? null;
        if (!is_string($url)) {
            return $label . ' URL must be a string.';
        }
        $url = trim($url);
        $urlParts = strlen($url) <= PostbackSettings::MAX_S2S_URL_LENGTH
            ? parse_url($url)
            : false;
        $scheme = is_array($urlParts) ? strtolower((string)($urlParts['scheme'] ?? '')) : '';
        if (
            $url === ''
            || preg_match('/[\x00-\x1F\x7F]/', $url) === 1
            || str_contains($url, '\\')
            || preg_match('/%(?![0-9A-Fa-f]{2})/', $url) === 1
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array($scheme, ['http', 'https'], true)
            || trim((string)($urlParts['host'] ?? '')) === ''
            || isset($urlParts['user'])
            || isset($urlParts['pass'])
        ) {
            return $label . ' URL must be a valid http:// or https:// address.';
        }

        $method = $rawRule['method'] ?? null;
        if (!is_string($method)) {
            return $label . ' method must be GET or POST.';
        }
        $method = strtoupper(trim($method));
        if (!in_array($method, ['GET', 'POST'], true)) {
            return $label . ' method must be GET or POST.';
        }

        $statuses = normalize_postback_trigger_list(
            $rawRule['statuses'] ?? null,
            $statusCatalog,
            $label . ' conversion statuses',
            true
        );
        if (is_string($statuses)) {
            return $statuses;
        }
        $events = normalize_postback_trigger_list(
            $rawRule['events'] ?? null,
            $eventCatalog,
            $label . ' events',
            false
        );
        if (is_string($events)) {
            return $events;
        }
        if ($statuses === [] && $events === []) {
            return $label . ' must select at least one conversion status or event.';
        }

        $normalizedRules[] = [
            'url' => $url,
            'method' => $method,
            'statuses' => $statuses,
            'events' => $events,
        ];
    }
    $postback['s2s'] = $normalizedRules;

    return null;
}

/**
 * @param array<string, string|bool> $catalog
 * @return list<string>|string
 */
function normalize_postback_trigger_list(
    mixed $rawValues,
    array $catalog,
    string $label,
    bool $caseInsensitive
): array|string {
    if (!is_array($rawValues) || !array_is_list($rawValues)) {
        return ucfirst($label) . ' must be a list.';
    }

    $normalized = [];
    foreach ($rawValues as $rawValue) {
        if (!is_string($rawValue)) {
            return ucfirst($label) . ' must contain strings.';
        }
        $value = trim($rawValue);
        if ($value === '') {
            continue;
        }
        $lookup = $caseInsensitive ? strtolower($value) : $value;
        if (!array_key_exists($lookup, $catalog)) {
            return ucfirst($label) . " contains an unavailable value: {$value}.";
        }
        $canonical = $caseInsensitive ? (string)$catalog[$lookup] : $value;
        $dedupeKey = $caseInsensitive ? strtolower($canonical) : $canonical;
        if (!isset($normalized[$dedupeKey])) {
            $normalized[$dedupeKey] = $canonical;
        }
    }
    return array_values($normalized);
}

function find_uniqueness_rule_flows(array $flows): array
{
    $affected = [];
    foreach ($flows as $index => $flow) {
        if (!is_array($flow) || !rules_contain_uniqueness($flow['filters'] ?? [])) {
            continue;
        }
        $name = trim((string)($flow['name'] ?? ''));
        $affected[] = $name !== '' ? $name : 'Flow ' . ($index + 1);
    }
    return array_values(array_unique($affected));
}

function rules_contain_uniqueness(mixed $node): bool
{
    if (!is_array($node)) {
        return false;
    }
    if (($node['id'] ?? null) === 'uniqueness' || ($node['field'] ?? null) === 'uniqueness') {
        return true;
    }
    foreach ($node as $value) {
        if (is_array($value) && rules_contain_uniqueness($value)) {
            return true;
        }
    }
    return false;
}

function normalize_flow_input(array &$input, array $current, bool $isTrafficBack = false): ?string
{
    if (!array_key_exists('flows', $input)) {
        return null;
    }
    $flows = &$input['flows'];
    if (!is_array($flows) || !array_is_list($flows)) {
        return 'Flows must be a list.';
    }
    $currentFlows = is_array($current['flows'] ?? null) ? $current['flows'] : [];

    foreach ($flows as $flowIndex => &$flow) {
        if (!is_array($flow)) {
            return 'Flow #' . ($flowIndex + 1) . ' must be an object.';
        }
        $type = (string)($flow['type'] ?? 'offer');
        if (!in_array($type, ['safe', 'offer'], true)) {
            return 'Invalid type in Flow #' . ($flowIndex + 1) . '.';
        }
        $flow['type'] = $type;
        if ($type === 'safe' && safe_flow_runtime_filter_error($flow['filters'] ?? []) !== null) {
            return safe_flow_runtime_filter_error($flow['filters'] ?? []);
        }
        $catalog = $input['conversions']['statuses'] ?? $current['conversions']['statuses'] ?? [];
        $statusNames = array_map(
            static fn($status): string => (string)($status['name'] ?? ''),
            is_array($catalog) ? $catalog : []
        );
        if ($statusNames === []) {
            $statusNames = ConversionStatus::BUILT_INS;
        }
        $optimizeFor = (string)($flow['optimize_for'] ?? 'Lead');
        if (!in_array($optimizeFor, $statusNames, true)) {
            return "Flow '{$flow['name']}': optimize_for '{$optimizeFor}' is not in the conversion status catalog.";
        }
        $flow['optimize_for'] = $optimizeFor;
        if ($type === 'offer') {
            $pathsError = normalize_offer_paths($flow, $flowIndex, $currentFlows, $isTrafficBack);
            if ($pathsError !== null) {
                return $pathsError;
            }
            continue;
        }
        $steps = &$flow['steps'];
        if (!is_array($steps) || !array_is_list($steps)) {
            return 'Flow #' . ($flowIndex + 1) . ' steps must be a list.';
        }
        if ($type === 'safe' && count($steps) !== 1) {
            return "Safe Flow '{$flow['name']}' must contain exactly one terminal action.";
        }
        foreach ($steps as $stepIndex => &$step) {
            if (!is_array($step)) {
                return 'Step #' . ($stepIndex + 1) . ' must be an object.';
            }
            $action = (string)($step['action'] ?? 'folder');
            $allowedActions = $type === 'safe'
                ? ['folder', 'curl', 'redirect', 'error']
                : ['folder', 'redirect', 'error'];
            if (!in_array($action, $allowedActions, true)) {
                return 'Invalid action in Step #' . ($stepIndex + 1) . '.';
            }
            $step['action'] = $action;

            if ($action === 'folder') {
                $folders = &$step['folders'];
                if (!is_array($folders) || !array_is_list($folders)) {
                    return 'Folders in Step #' . ($stepIndex + 1) . ' must be a list.';
                }
                $seenNames = [];
                foreach ($folders as &$folder) {
                    if (!is_array($folder)) {
                        return 'Folder must be an object.';
                    }
                    $name = trim((string)($folder['name'] ?? ''));
                    if ($name === '') {
                        return 'Folder name cannot be empty.';
                    }
                    if (isset($seenNames[$name])) {
                        return "Folder '{$name}' cannot be added twice to the same Step.";
                    }
                    $seenNames[$name] = true;
                    $folder['name'] = $name;
                    $allowedModes = $type === 'safe' ? ['base', 'rewrite', 'direct'] : ['base', 'direct'];
                    $folder['loadtype'] = in_array(
                        (string)($folder['loadtype'] ?? 'base'),
                        $allowedModes,
                        true
                    ) ? (string)$folder['loadtype'] : 'base';
                    $folder['weight'] = max(0, (int)($folder['weight'] ?? 0));
                    if ($type === 'safe') {
                        $folder['mvt'] = ['enabled' => false, 'tests' => []];
                        continue;
                    }

                    $currentFolder = null;
                    foreach (($currentFlows[$flowIndex]['steps'][$stepIndex]['folders'] ?? []) as $candidate) {
                        if (is_array($candidate) && ($candidate['name'] ?? '') === $name) {
                            $currentFolder = $candidate;
                            break;
                        }
                    }
                    $mvtError = normalize_mvt_input(
                        $folder['mvt'],
                        is_array($currentFolder['mvt'] ?? null) ? $currentFolder['mvt'] : [],
                        $name
                    );
                    if ($mvtError !== null) {
                        return $mvtError;
                    }
                }
                unset($folder);
                normalize_item_weights($folders);
                $step['redirect'] = ['urls' => [], 'type' => (int)($step['redirect']['type'] ?? 302)];
                $step['curls'] = [];
                $step['errorcode'] = 200;
                $step['errorcodes'] = [];
            } elseif ($action === 'redirect' || $action === 'curl') {
                $isCurl = $action === 'curl';
                if ($isCurl) {
                    $urls = &$step['curls'];
                } else {
                    $urls = &$step['redirect']['urls'];
                }
                if (!is_array($urls) || !array_is_list($urls)) {
                    return ($isCurl ? 'CURL URLs' : 'Redirect URLs') . ' must be a list.';
                }
                foreach ($urls as &$url) {
                    if (!is_array($url)) {
                        return 'URL entry must be an object.';
                    }
                    $rawUrl = trim((string)($url['url'] ?? ''));
                    if (filter_var($rawUrl, FILTER_VALIDATE_URL) === false) {
                        return 'Every redirect/CURL entry must be a valid URL.';
                    }
                    $host = (string)(parse_url($rawUrl, PHP_URL_HOST) ?: 'redirect');
                    $loadType = (string)($url['loadtype'] ?? 'rewrite');
                    $url = [
                        'url' => $rawUrl,
                        'label' => $isCurl ? $rawUrl : preg_replace('/^www\./', '', $host),
                        'weight' => max(0, (int)($url['weight'] ?? 0)),
                    ];
                    if ($isCurl) {
                        $url['loadtype'] = $loadType === 'direct' ? 'direct' : 'rewrite';
                    }
                }
                unset($url);
                normalize_item_weights($urls);
                if ($isCurl) {
                    $step['redirect'] = ['urls' => [], 'type' => 302];
                } else {
                    $step['redirect']['type'] = in_array(
                        (int)($step['redirect']['type'] ?? 302),
                        [301, 302, 303, 307],
                        true
                    ) ? (int)$step['redirect']['type'] : 302;
                    $step['curls'] = [];
                }
                $step['folders'] = [];
                $step['errorcode'] = 200;
                $step['errorcodes'] = [];
            } else {
                if ($type === 'safe') {
                    $codes = $step['errorcodes'] ?? [];
                    if (!is_array($codes) || $codes === []) {
                        return 'Safe Flow HTTP response must contain at least one HTTP code.';
                    }
                    $normalizedCodes = [];
                    foreach ($codes as $code) {
                        $code = filter_var($code, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 599]]);
                        if ($code === false) {
                            return 'HTTP codes must be between 100 and 599.';
                        }
                        $normalizedCodes[] = $code;
                    }
                    $step['errorcodes'] = $normalizedCodes;
                    $step['errorcode'] = $normalizedCodes[0];
                } else {
                    $errorCode = filter_var(
                        $step['errorcode'] ?? 200,
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 100, 'max_range' => 599]]
                    );
                    if ($errorCode === false) {
                        return 'HTTP code in Step #' . ($stepIndex + 1) . ' must be between 100 and 599.';
                    }
                    $step['errorcode'] = $errorCode;
                    $step['errorcodes'] = [];
                }
                $step['folders'] = [];
                $step['redirect'] = ['urls' => [], 'type' => 302];
                $step['curls'] = [];
            }
            if ($type === 'safe' && StepSettings::fromArray($step)->getItems() === []) {
                return 'Safe Flow must contain an executable variant.';
            }
        }
        unset($step);
    }
    unset($flow);
    return null;
}

function normalize_offer_paths(array &$flow, int $flowIndex, array $currentFlows, bool $isTrafficBack = false): ?string
{
    $paths = &$flow['paths'];
    if (!is_array($paths) || !array_is_list($paths)) {
        return 'Flow #' . ($flowIndex + 1) . ' paths must be a list.';
    }
    if ($paths === []) {
        return "Flow '{$flow['name']}' must contain at least one path.";
    }
    $currentPaths = is_array($currentFlows[$flowIndex]['paths'] ?? null)
        ? $currentFlows[$flowIndex]['paths']
        : [];
    $seenNames = [];
    foreach ($paths as $pathIndex => &$path) {
        if (!is_array($path)) {
            return 'Path #' . ($pathIndex + 1) . ' must be an object.';
        }
        $pathName = trim((string)($path['name'] ?? ''));
        if ($pathName === '') {
            return 'Path name cannot be empty.';
        }
        if (isset($seenNames[$pathName])) {
            return "Path '{$pathName}' cannot be added twice to the same Flow.";
        }
        $seenNames[$pathName] = true;
        $path['name'] = $pathName;
        $path['weight'] = max(0, (int)($path['weight'] ?? 0));
        $path['active'] = filter_var($path['active'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $steps = &$path['steps'];
        if (!is_array($steps) || !array_is_list($steps) || $steps === []) {
            return "Path '{$pathName}' must contain at least one step.";
        }
        $currentPath = null;
        foreach ($currentPaths as $candidate) {
            if (is_array($candidate) && ($candidate['name'] ?? '') === $pathName) {
                $currentPath = $candidate;
                break;
            }
        }
        if ($currentPath === null && is_array($currentPaths[$pathIndex] ?? null)) {
            $currentPath = $currentPaths[$pathIndex];
        }
        $currentSteps = is_array($currentPath['steps'] ?? null) ? $currentPath['steps'] : [];
        foreach ($steps as $stepIndex => &$step) {
            if (!is_array($step)) {
                return 'Step #' . ($stepIndex + 1) . " in path '{$pathName}' must be an object.";
            }
            $action = (string)($step['action'] ?? 'folder');
            if (!in_array($action, ['folder', 'redirect', 'error'], true)) {
                return 'Invalid action in Step #' . ($stepIndex + 1) . " of path '{$pathName}'.";
            }
            if ($action === 'error' && !$isTrafficBack) {
                return 'HTTP response steps are available only in the Traffic Back campaign.';
            }
            $isLast = $stepIndex === count($steps) - 1;
            if ($action !== 'folder' && !$isLast) {
                return "Only the last step of path '{$pathName}' can use a redirect or HTTP response.";
            }
            if ($action === 'folder') {
                $name = trim((string)($step['name'] ?? ''));
                if ($name === '') {
                    return "Local page in Step #" . ($stepIndex + 1) . " of path '{$pathName}' cannot be empty.";
                }
                $loadType = (string)($step['loadtype'] ?? 'base');
                $currentFolder = null;
                foreach ($currentSteps as $candidateStep) {
                    if (is_array($candidateStep) && ($candidateStep['action'] ?? '') === 'folder' && ($candidateStep['name'] ?? '') === $name) {
                        $currentFolder = $candidateStep;
                        break;
                    }
                }
                $mvtError = normalize_mvt_input(
                    $step['mvt'],
                    is_array($currentFolder['mvt'] ?? null) ? $currentFolder['mvt'] : [],
                    $name
                );
                if ($mvtError !== null) {
                    return $mvtError;
                }
                $step = [
                    'action' => 'folder',
                    'name' => $name,
                    'loadtype' => in_array($loadType, ['base', 'direct'], true) ? $loadType : 'base',
                    'mvt' => $step['mvt'],
                ];
            } elseif ($action === 'redirect') {
                $url = trim((string)($step['url'] ?? ''));
                if (filter_var($url, FILTER_VALIDATE_URL) === false) {
                    return "Redirect URL in Step #" . ($stepIndex + 1) . " of path '{$pathName}' must be a valid URL.";
                }
                $redirectType = (int)($step['type'] ?? 302);
                $step = [
                    'action' => 'redirect',
                    'url' => $url,
                    'type' => in_array($redirectType, [301, 302, 303, 307], true) ? $redirectType : 302,
                ];
            } else {
                $errorCode = filter_var(
                    $step['errorcode'] ?? 200,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 100, 'max_range' => 599]]
                );
                if ($errorCode === false) {
                    return 'HTTP code in Step #' . ($stepIndex + 1) . " of path '{$pathName}' must be between 100 and 599.";
                }
                $step = ['action' => 'error', 'errorcode' => $errorCode];
            }
        }
        unset($step);
    }
    unset($path);
    normalize_item_weights($paths);
    unset($flow['steps'], $flow['optimize_mode']);
    return null;
}

function safe_flow_runtime_filter_error(mixed $node): ?string
{
    if (!is_array($node)) {
        return null;
    }
    $kind = (string)($node['id'] ?? $node['field'] ?? '');
    if (in_array($kind, ['uniqueness', 'conversion_cap_campaign', 'conversion_cap_flow'], true)) {
        return 'Safe Flows do not support uniqueness or conversion cap filters.';
    }
    foreach ($node as $value) {
        $error = safe_flow_runtime_filter_error($value);
        if ($error !== null) {
            return $error;
        }
    }
    return null;
}

function normalize_mvt_input(mixed &$raw, array $current, string $folderName): ?string
{
    if (!is_array($raw)) {
        $raw = ['enabled' => false, 'tests' => []];
    }
    $raw['enabled'] = filter_var($raw['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $tests = &$raw['tests'];
    if (!is_array($tests) || !array_is_list($tests)) {
        return "MVT tests for '{$folderName}' must be a list.";
    }
    $currentTests = is_array($current['tests'] ?? null) ? $current['tests'] : [];
    if (count($tests) < count($currentTests)) {
        return "Existing MVT tests for '{$folderName}' cannot be removed.";
    }

    foreach ($tests as $testIndex => &$test) {
        if (!is_array($test)) {
            return 'TEST' . ($testIndex + 1) . " for '{$folderName}' must be an object.";
        }
        $test['active'] = filter_var($test['active'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $values = &$test['values'];
        if (!is_array($values) || !array_is_list($values)) {
            return 'TEST' . ($testIndex + 1) . ' Values must be a list.';
        }
        $currentTest = is_array($currentTests[$testIndex] ?? null)
            ? $currentTests[$testIndex]
            : null;
        if ($currentTest !== null) {
            if (empty($currentTest['active']) && $test['active']) {
                return 'Archived TEST' . ($testIndex + 1) . ' cannot be restored.';
            }
            $currentValues = is_array($currentTest['values'] ?? null)
                ? $currentTest['values']
                : [];
            if (count($values) < count($currentValues)) {
                return 'Existing Values in TEST' . ($testIndex + 1) . ' cannot be removed.';
            }
        } else {
            $currentValues = [];
        }

        $activeValueCount = 0;
        foreach ($values as $valueIndex => &$value) {
            if (!is_array($value)) {
                return 'Value ' . MvtSettings::valueCode($valueIndex)
                    . ' in TEST' . ($testIndex + 1) . ' must be an object.';
            }
            $value['active'] = filter_var($value['active'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $value['value'] = (string)($value['value'] ?? '');
            if ($value['active']) {
                $activeValueCount++;
            }
            $currentValue = is_array($currentValues[$valueIndex] ?? null)
                ? $currentValues[$valueIndex]
                : null;
            if ($currentValue === null) {
                continue;
            }
            if ((string)($currentValue['value'] ?? '') !== $value['value']) {
                return 'Saved Value ' . MvtSettings::valueCode($valueIndex)
                    . ' in TEST' . ($testIndex + 1) . ' cannot be edited.';
            }
            if (empty($currentValue['active']) && $value['active']) {
                return 'Archived Value ' . MvtSettings::valueCode($valueIndex)
                    . ' in TEST' . ($testIndex + 1) . ' cannot be restored.';
            }
        }
        unset($value);
        if ($raw['enabled'] && $test['active'] && $activeValueCount === 0) {
            return 'TEST' . ($testIndex + 1) . ' must have at least one active Value.';
        }
    }
    unset($test);
    return null;
}

function mergeSettingsRecursive($current, $incoming) {
    if (!is_array($incoming)) {
        if ($incoming === 'false' || $incoming === 'true') {
            return filter_var($incoming, FILTER_VALIDATE_BOOLEAN);
        }
        return $incoming;
    }

    if (array_is_list($incoming)) {
        return compactListRecursive($incoming);
    }

    if (!is_array($current) || array_is_list($current)) {
        $current = [];
    }

    foreach ($incoming as $key => $value) {
        $current[$key] = mergeSettingsRecursive($current[$key] ?? null, $value);
    }

    return $current;
}

function compactListRecursive(array $list): array {
    $result = [];
    foreach ($list as $value) {
        if (is_array($value)) {
            $result[] = array_is_list($value)
                ? compactListRecursive($value)
                : mergeSettingsRecursive([], $value);
            continue;
        }

        if ($value === 'false' || $value === 'true') {
            $result[] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            continue;
        }

        $result[] = $value;
    }

    return $result;
}

/**
 * Validates and saves a partial campaign settings payload.
 *
 * @param array<string, mixed> $input keys of the stored settings JSON, e.g. flows, domains, black.jsconnect
 * @return string|null validation error message, or null when the campaign was saved
 * @throws CampaignDomainException a domain conflicts with another campaign
 */
function save_campaign_input(Db $db, int $campId, array $input, bool $refreshRuntime = true): ?string
{
    $current = $db->get_campaign_settings($campId);
    if (!is_array($current)) {
        return 'Campaign not found!';
    }
    foreach ([
        'normalize_uniqueness_input',
        'normalize_event_input',
        'normalize_conversion_input',
        'normalize_postback_input',
    ] as $normalizer) {
        $error = $normalizer($input);
        if ($error !== null) {
            return $error;
        }
    }
    $isTrafficBack = $campId === Db::TRAFFIC_BACK_CAMPAIGN_ID;
    $flowError = normalize_flow_input($input, $current, $isTrafficBack);
    if ($flowError !== null) {
        return $flowError;
    }
    if ($isTrafficBack && isset($input['flows'])) {
        foreach ($input['flows'] as $flowIndex => $flow) {
            if (($flow['system'] ?? null) === Db::TRAFFIC_BACK_DEFAULT_FLOW) {
                continue;
            }
            $flowName = (string)($flow['name'] ?? 'Flow #' . ($flowIndex + 1));
            if (!is_array($flow['paths'] ?? null) || $flow['paths'] === []) {
                return "Flow '{$flowName}' must contain at least one path.";
            }
            foreach ($flow['paths'] as $pathIndex => $path) {
                if (!PathSettings::fromArray($path)->isExecutable()) {
                    return "Flow '{$flowName}', Path #" . ($pathIndex + 1) . ' must contain executable steps.';
                }
            }
        }
    }
    $settings = mergeSettingsRecursive($current, $input);
    if (empty($settings['uniqueness']['enabled'])) {
        $affectedFlows = find_uniqueness_rule_flows($settings['flows'] ?? []);
        if ($affectedFlows !== []) {
            return 'Remove uniqueness rules before disabling uniqueness counting. Affected flows: '
                . implode(', ', $affectedFlows);
        }
    }
    if (!$db->save_campaign_settings($campId, $settings, $refreshRuntime)) {
        return 'Error saving campaign!';
    }
    return null;
}
