<?php
require_once __DIR__ . '/password.php';
require_once __DIR__ . '/../settings.php';
require_once __DIR__ . '/../db/db.php';
require_once __DIR__ . '/../campaign.php';
require_once __DIR__ . '/../logging.php';
require_once __DIR__ . '/campaignvalidation.php';

$passOk = check_password(false);
if (!$passOk)
    return send_camp_result("Error: password check not passed!",true);

$action = $_REQUEST['action'] ?? '';
$name = $_REQUEST['name']??'';
$name = is_string($name) ? trim($name) : '';
$campId = $_REQUEST['campId']??-1;
add_log('trace','CampEditor action: '.$action.', name: '.$name.', campId: '.$campId);
switch ($action) {
    case 'add':
        $campId = $db->add_campaign($name);
        if ($campId===false)
            return send_camp_result("Error adding new campaign!",true);
        break;
    case 'dup':
        if (empty($name)) {
            return send_camp_result("Error: campaign name can not be empty!", true);
        }
        $clonedId = $db->clone_campaign($campId);
        if ($clonedId===false)
            return send_camp_result("Error duplicating campaign!",true);
        if (!empty($name)) {
            $renRes = $db->rename_campaign((int)$clonedId, $name);
            if ($renRes === false) {
                return send_camp_result("Error renaming cloned campaign!", true);
            }
        }
        break;
    case 'del':
        $delRes = $db->delete_campaign($campId);
        if ($delRes===false)
            return send_camp_result("Error deleting campaign!",true);
        break;
    case 'ren':
        $renRes = $db->rename_campaign($campId, $name);
        if ($renRes===false)
            return send_camp_result("Error renaming campaign!",true);
        break;
    case 'save':
        $s = $db->get_campaign_settings($campId);
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            return send_camp_result("Error: invalid JSON body!", true);
        }
        $uniquenessError = normalize_uniqueness_input($input);
        if ($uniquenessError !== null) {
            return send_camp_result($uniquenessError, true);
        }
        $eventError = normalize_event_input($input);
        if ($eventError !== null) {
            return send_camp_result($eventError, true);
        }
        $conversionError = normalize_conversion_input($input);
        if ($conversionError !== null) {
            return send_camp_result($conversionError, true);
        }
        $postbackError = normalize_postback_input($input);
        if ($postbackError !== null) {
            return send_camp_result($postbackError, true);
        }
        $flowError = normalize_flow_input($input, $s, (int)$campId === Db::TRAFFIC_BACK_CAMPAIGN_ID);
        if ($flowError !== null) {
            return send_camp_result($flowError, true);
        }
        if ((int)$campId === Db::TRAFFIC_BACK_CAMPAIGN_ID && isset($input['flows'])) {
            foreach ($input['flows'] as $flowIndex => $flow) {
                if (($flow['system'] ?? null) === Db::TRAFFIC_BACK_DEFAULT_FLOW) {
                    continue;
                }
                $flowName = (string)($flow['name'] ?? 'Flow #' . ($flowIndex + 1));
                if (!is_array($flow['paths'] ?? null) || $flow['paths'] === []) {
                    return send_camp_result("Flow '{$flowName}' must contain at least one path.", true);
                }
                foreach ($flow['paths'] as $pathIndex => $path) {
                    if (!PathSettings::fromArray($path)->isExecutable()) {
                        return send_camp_result(
                            "Flow '{$flowName}', Path #" . ($pathIndex + 1) . ' must contain executable steps.',
                            true
                        );
                    }
                }
            }
        }
        $s = mergeSettingsRecursive($s, $input);
        if (empty($s['uniqueness']['enabled'])) {
            $affectedFlows = find_uniqueness_rule_flows($s['flows'] ?? []);
            if ($affectedFlows !== []) {
                return send_camp_result(
                    'Remove uniqueness rules before disabling uniqueness counting. Affected flows: '
                    . implode(', ', $affectedFlows),
                    true
                );
            }
        }
        try {
            $saveRes = $db->save_campaign_settings($campId, $s);
        } catch (CampaignDomainException $e) {
            return send_camp_result($e->getMessage(), true);
        }
        if($saveRes===false)
            return send_camp_result("Error saving campaign!",true);
        break;
    default:
        return send_camp_result("Error: wrong action!",true);
}
return send_camp_result("OK");

function send_camp_result($msg,$error=false): void
{
    $res = ["result" => $msg];
    if ($error){
        $res['error']=true;
    }
    header('Content-type: application/json');
    http_response_code(200);
    $json = json_encode($res);
    echo $json;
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
