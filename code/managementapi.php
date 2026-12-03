<?php

require_once __DIR__ . '/campaigneditor.php';
require_once __DIR__ . '/systemstatus.php';

final class ManagementApi
{
    private const ACTIONS = [
        'click.get',
        'click.update',
        'clicks.list',
        'cost.distribute',
        'campaigns.list',
        'campaigns.get',
        'campaigns.create',
        'campaigns.update',
        'campaigns.delete',
        'folders.list',
        'tokens.list',
        'tokens.values',
        'stats.get',
        'system.info',
    ];

    /** State-changing actions; every call is written to the log. */
    private const MUTATING_ACTIONS = [
        'click.update',
        'cost.distribute',
        'campaigns.create',
        'campaigns.update',
        'campaigns.delete',
    ];

    private const CLICK_FIELDS = [
        'id', 'campaign_id', 'clickid', 'userid', 'time', 'ip', 'country', 'lang',
        'os', 'osver', 'client', 'clientver', 'device', 'brand', 'model', 'isp',
        'ua', 'flow', 'path', 'step', 'params', 'cost', 'payout', 'status',
    ];

    private const STAT_COLUMNS = [
        'clicks', 'uniques', 'flow_uniques', 'uniques_ratio', 'cra', 'epc', 'uepc',
        'cpc', 'ucpc', 'conversion', 'purchase', 'hold', 'reject', 'trash', 'cpa',
        'ec', 'revenue', 'costs', 'profit', 'roi',
    ];

    private const GROUP_BY_FIELDS = [
        'date', 'country', 'isp', 'lang', 'os', 'osver', 'device', 'brand', 'model',
        'client', 'clientver', 'flow', 'path', 'step', 'landing',
    ];

    private const FILTER_FIELDS = [
        'country', 'lang', 'os', 'osver', 'brand', 'model', 'device', 'isp',
        'client', 'clientver', 'flow', 'step', 'landing', 'path', 'status',
    ];

    private const CLICK_VIEWS = ['allowed', 'blocked', 'leads'];

    /** Filter fields per clicks.list view, mirroring Db::get_clicks_paginated(). param.* is allowed everywhere. */
    private const CLICK_FILTER_FIELDS = [
        'blocked' => ['country', 'lang', 'os', 'osver', 'brand', 'model', 'device', 'isp', 'client', 'clientver', 'flow', 'variant', 'reason'],
        'allowed' => ['country', 'lang', 'os', 'osver', 'brand', 'model', 'device', 'isp', 'client', 'clientver', 'flow', 'step', 'path', 'status'],
        'leads' => ['country', 'lang', 'os', 'osver', 'brand', 'model', 'device', 'isp', 'client', 'clientver', 'flow', 'step', 'path', 'status'],
    ];

    private const FOLDER_TYPES = ['landing' => 'landings', 'white' => 'whites'];
    private const FILTER_OPERATORS = ['=', '!=', 'in', 'not_in', 'is_null', 'is_not_null'];
    private const DEFAULT_STAT_COLUMNS = ['clicks', 'costs', 'revenue', 'profit', 'conversion'];
    private const MAX_BODY_BYTES = 1048576;
    private const MAX_CLICKID_LENGTH = 255;
    private const MAX_COST = 1000000000;
    private const MAX_CLICKS_PAGE_SIZE = 1000;

    public function __construct(private readonly Db $db, private readonly array $settings)
    {
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: array<string, mixed>|string, plain?: bool}
     */
    public static function handleHttp(string $method, array $headers, string $rawBody, array $settings, Db $db): array
    {
        $api = new self($db, $settings);
        $debug = ($settings['debug'] ?? false) === true;

        if (strtoupper($method) !== 'POST') {
            return $debug
                ? $api->fail(405, 'method_not_allowed', 'Method not allowed.')
                : $api->hidden();
        }

        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            $authorized = $api->isAuthorized(self::extractKey($headers, []));
            if (!$authorized) {
                return $debug
                    ? $api->fail(400, 'invalid_json', 'Request body is too large.')
                    : $api->hidden();
            }
            return $api->fail(400, 'invalid_json', 'Request body is too large.');
        }

        $body = [];
        if ($rawBody !== '') {
            $decoded = json_decode($rawBody, true);
            if (!is_array($decoded)) {
                $authorized = $api->isAuthorized(self::extractKey($headers, []));
                if (!$authorized) {
                    return $debug
                        ? $api->fail(400, 'invalid_json', 'Invalid JSON.')
                        : $api->hidden();
                }
                return $api->fail(400, 'invalid_json', 'Invalid JSON.');
            }
            $body = $decoded;
        }

        if (!$api->isAuthorized(self::extractKey($headers, $body))) {
            return $debug
                ? $api->fail(401, 'unauthorized', 'Invalid or missing API key.')
                : $api->hidden();
        }

        unset($body['key']);
        return $api->dispatch($body);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>|string, plain?: bool}
     */
    public function dispatch(array $request): array
    {
        $action = trim((string)($request['action'] ?? ''));
        if ($action === '') {
            return $this->fail(400, 'missing_action', 'Missing action.');
        }
        if (!in_array($action, self::ACTIONS, true)) {
            return $this->fail(400, 'unknown_action', 'Unknown action.');
        }

        try {
            $result = match ($action) {
                'click.get' => $this->clickGet($request),
                'click.update' => $this->clickUpdate($request),
                'clicks.list' => $this->clicksList($request),
                'cost.distribute' => $this->costDistribute($request),
                'campaigns.list' => $this->campaignsList(),
                'campaigns.get' => $this->campaignsGet($request),
                'campaigns.create' => $this->campaignsCreate($request),
                'campaigns.update' => $this->campaignsUpdate($request),
                'campaigns.delete' => $this->campaignsDelete($request),
                'folders.list' => $this->foldersList($request),
                'tokens.list' => $this->tokensList($request),
                'tokens.values' => $this->tokensValues($request),
                'stats.get' => $this->statsGet($request),
                'system.info' => $this->systemInfo(),
            };
        } catch (InvalidArgumentException $e) {
            $result = $this->fail(422, 'invalid_request', $e->getMessage());
        } catch (Throwable $e) {
            ytds_log('error', 'manage-api', $e->getMessage(), ['action' => $action]);
            $result = $this->fail(500, 'internal_error', 'Internal server error.');
        }
        if (in_array($action, self::MUTATING_ACTIONS, true)) {
            $data = is_array($result['body'] ?? null) && is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
            $clickid = $request['clickid'] ?? $request['subid'] ?? null;
            ytds_log('info', 'manage-api', $action, [
                'status' => $result['status'],
                'campaign_id' => $data['id'] ?? $data['campaign_id'] ?? $request['campaign_id'] ?? null,
                'clickid' => is_scalar($clickid) ? (string)$clickid : null,
            ]);
        }
        return $result;
    }

    public function isAuthorized(string $providedKey): bool
    {
        $configured = trim((string)($this->settings['apiKey'] ?? ''));
        if ($configured === '' || $providedKey === '') {
            return false;
        }
        return hash_equals($configured, $providedKey);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $body
     */
    public static function extractKey(array $headers, array $body): string
    {
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_scalar($value)) {
                continue;
            }
            $header = strtolower($name);
            if ($header === 'x-ytds-key') {
                return trim((string)$value);
            }
            if ($header === 'authorization' && preg_match('/^Bearer\s+(\S+)/i', (string)$value, $matches) === 1) {
                return trim($matches[1]);
            }
        }
        $bodyKey = $body['key'] ?? '';
        return is_scalar($bodyKey) ? trim((string)$bodyKey) : '';
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function clickGet(array $request): array
    {
        $clickid = $this->readClickId($request);
        if ($clickid === '') {
            return $this->fail(400, 'missing_clickid', 'Missing clickid.');
        }
        $click = $this->db->get_click_by_clickid($clickid);
        if ($click === []) {
            return $this->fail(404, 'click_not_found', 'Click not found.');
        }
        return $this->ok($this->publicClick($click));
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function clickUpdate(array $request): array
    {
        $clickid = $this->readClickId($request);
        if ($clickid === '') {
            return $this->fail(400, 'missing_clickid', 'Missing clickid.');
        }
        $hasParams = array_key_exists('params', $request);
        $hasCost = array_key_exists('cost', $request);
        if (!$hasParams && !$hasCost) {
            return $this->fail(400, 'missing_fields', 'Provide params and/or cost.');
        }

        $click = $this->db->get_click_by_clickid($clickid);
        if ($click === []) {
            return $this->fail(404, 'click_not_found', 'Click not found.');
        }

        $params = null;
        if ($hasParams) {
            $params = $this->mergeParams(is_array($click['params'] ?? null) ? $click['params'] : [], $request['params']);
        }
        $cost = null;
        if ($hasCost) {
            $cost = $this->readCost($request['cost']);
        }

        if (!$this->db->update_click_fields((int)$click['id'], $params, $cost)) {
            return $this->fail(500, 'update_failed', 'Failed to update click.');
        }

        $updated = $this->db->get_click_by_clickid($clickid);
        return $this->ok($this->publicClick($updated === [] ? $click : $updated));
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function clicksList(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId === null) {
            return $this->fail(400, 'missing_campaign_id', 'Missing campaign_id.');
        }
        if ($this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }
        $view = (string)($request['view'] ?? 'allowed');
        if (!in_array($view, self::CLICK_VIEWS, true)) {
            return $this->fail(422, 'invalid_request', 'view must be allowed, blocked or leads.');
        }
        $timezone = $this->campaignTimezone($campaignId);
        [$startTs, $endTs] = $this->readTimeRange($request, $timezone);
        $page = self::readBoundedInt($request['page'] ?? 1, 'page', 1);
        $size = self::readBoundedInt($request['size'] ?? 100, 'size', 1, self::MAX_CLICKS_PAGE_SIZE);
        $sort = (string)($request['sort'] ?? 'time');
        if (!in_array($sort, Db::CLICK_SORT_FIELDS, true) && preg_match('/^param\.[A-Za-z0-9_]+$/', $sort) !== 1) {
            return $this->fail(422, 'invalid_request', 'Unknown clicks sort field.');
        }
        $dir = strtolower((string)($request['dir'] ?? 'desc'));
        if (!in_array($dir, ['asc', 'desc'], true)) {
            return $this->fail(422, 'invalid_request', 'dir must be asc or desc.');
        }
        $search = $request['search'] ?? '';
        if (!is_string($search) || strlen($search) > 255) {
            return $this->fail(422, 'invalid_request', 'search must be a string of up to 255 characters.');
        }
        [$filters, $paramColumns] = $this->readClickFilters($request['filters'] ?? null, $view);
        if (str_starts_with($sort, 'param.')) {
            $paramColumns[] = substr($sort, 6);
        }
        $result = $this->db->get_clicks_paginated(
            $view,
            $startTs,
            $endTs,
            $campaignId,
            $page,
            $size,
            $sort,
            $dir,
            $filters,
            array_values(array_unique($paramColumns)),
            $search
        );
        $clicks = [];
        foreach ($result['data'] as $click) {
            $clicks[] = $this->publicClick($click, ['reason', 'variant']);
        }
        return $this->ok([
            'campaign_id' => $campaignId,
            'view' => $view,
            'from' => $startTs,
            'to' => $endTs,
            'page' => $page,
            'size' => $size,
            'last_page' => $result['last_page'],
            'clicks' => $clicks,
        ]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function costDistribute(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId !== null && $this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }

        $amount = $this->readCost($request['amount'] ?? null);
        // Without campaign_id the amount is distributed across every campaign.
        $timezone = $campaignId !== null ? $this->campaignTimezone($campaignId) : (string)($this->settings['timezone'] ?? 'UTC');
        [$startTs, $endTs] = $this->readTimeRange($request, $timezone);
        $paramEquals = $this->readParamEquals($request['filters'] ?? null);

        $result = $this->db->distribute_click_cost($campaignId, $startTs, $endTs, $amount, $paramEquals);
        if ($result['updated'] === 0) {
            return $this->fail(404, 'clicks_not_found', 'No clicks matched the cost distribution filter.');
        }
        return $this->ok([
            'campaign_id' => $campaignId,
            'updated' => $result['updated'],
            'amount' => $amount,
            'cost_per_click' => $result['cost_per_click'],
        ]);
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function campaignsList(): array
    {
        $campaigns = [];
        foreach ($this->db->get_campaigns_list() as $row) {
            $campaigns[] = [
                'id' => (int)($row['id'] ?? 0),
                'name' => (string)($row['name'] ?? ''),
            ];
        }
        return $this->ok(['campaigns' => $campaigns]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function campaignsGet(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId === null) {
            return $this->fail(400, 'missing_campaign_id', 'Missing campaign_id.');
        }
        $name = $this->db->get_campaign_name($campaignId);
        if ($name === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }
        return $this->ok($this->campaignPayload($campaignId, $name));
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function campaignsCreate(array $request): array
    {
        $name = $this->readCampaignName($request);
        if (strcasecmp($name, Db::TRAFFIC_BACK_CAMPAIGN_NAME) === 0) {
            return $this->fail(422, 'invalid_request', 'Campaign name is reserved.');
        }
        $cloneFrom = null;
        if (array_key_exists('clone_from', $request)) {
            $cloneFrom = self::readNonNegativeInt($request['clone_from'], 'clone_from');
            if ($cloneFrom === Db::TRAFFIC_BACK_CAMPAIGN_ID) {
                return $this->fail(422, 'invalid_request', 'clone_from must be a campaign id.');
            }
            if ($this->db->get_campaign_name($cloneFrom) === '') {
                return $this->fail(404, 'campaign_not_found', 'Source campaign not found.');
            }
        }
        $settings = $this->readSettingsPatch($request);

        $campaignId = $cloneFrom !== null
            ? $this->db->clone_campaign($cloneFrom, false)
            : $this->db->add_campaign($name, false);
        if ($campaignId === false) {
            return $this->fail(500, 'create_failed', 'Failed to create campaign.');
        }
        $campaignId = (int)$campaignId;
        if ($cloneFrom !== null && !$this->db->rename_campaign($campaignId, $name, false)) {
            $this->db->delete_campaign($campaignId, false);
            return $this->fail(500, 'create_failed', 'Failed to create campaign.');
        }
        if ($settings !== null) {
            $conflict = false;
            try {
                $error = save_campaign_input($this->db, $campaignId, $settings, false);
            } catch (CampaignDomainException $e) {
                $error = $e->getMessage();
                $conflict = true;
            }
            if ($error !== null) {
                $this->db->delete_campaign($campaignId, false);
                return $conflict
                    ? $this->fail(409, 'domain_conflict', $error)
                    : $this->fail(422, 'campaign_invalid', $error);
            }
        }
        $this->db->rebuild_runtime_cache();
        return $this->ok($this->campaignPayload($campaignId, $name), 'created');
    }

    /**
     * Objects in settings are merged into the stored JSON, lists replace stored lists (same as the admin form).
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function campaignsUpdate(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId === null) {
            return $this->fail(400, 'missing_campaign_id', 'Missing campaign_id.');
        }
        if ($this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }
        $hasName = array_key_exists('name', $request);
        $settings = $this->readSettingsPatch($request);
        if (!$hasName && $settings === null) {
            return $this->fail(400, 'missing_fields', 'Provide name and/or settings.');
        }
        $name = null;
        if ($hasName) {
            $name = $this->readCampaignName($request);
            if ($campaignId === Db::TRAFFIC_BACK_CAMPAIGN_ID) {
                return $this->fail(422, 'traffic_back_protected', 'Traffic Back campaign cannot be renamed.');
            }
            if (strcasecmp($name, Db::TRAFFIC_BACK_CAMPAIGN_NAME) === 0) {
                return $this->fail(422, 'invalid_request', 'Campaign name is reserved.');
            }
        }
        if ($settings !== null) {
            try {
                $error = save_campaign_input($this->db, $campaignId, $settings, false);
            } catch (CampaignDomainException $e) {
                return $this->fail(409, 'domain_conflict', $e->getMessage());
            }
            if ($error !== null) {
                return $this->fail(422, 'campaign_invalid', $error);
            }
        }
        if ($name !== null && !$this->db->rename_campaign($campaignId, $name, false)) {
            return $this->fail(500, 'update_failed', 'Failed to rename campaign.');
        }
        $this->db->rebuild_runtime_cache();
        return $this->ok($this->campaignPayload($campaignId), 'updated');
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function campaignsDelete(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId === null) {
            return $this->fail(400, 'missing_campaign_id', 'Missing campaign_id.');
        }
        if ($campaignId === Db::TRAFFIC_BACK_CAMPAIGN_ID) {
            return $this->fail(422, 'traffic_back_protected', 'Traffic Back campaign cannot be deleted.');
        }
        if ($this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }
        if (!$this->db->delete_campaign($campaignId)) {
            return $this->fail(500, 'delete_failed', 'Failed to delete campaign.');
        }
        return $this->ok(['id' => $campaignId, 'deleted' => true], 'deleted');
    }

    /**
     * Landing and white page folders available for folder steps.
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function foldersList(array $request): array
    {
        $type = (string)($request['type'] ?? 'landing');
        if (!isset(self::FOLDER_TYPES[$type])) {
            return $this->fail(422, 'invalid_request', 'type must be landing or white.');
        }
        $directory = realpath(cache_absolute_path(get_cache_path(self::FOLDER_TYPES[$type])));
        $folders = [];
        if ($directory !== false) {
            foreach (scandir($directory) ?: [] as $item) {
                if ($item !== '.' && $item !== '..' && $item !== '.gitkeep' && is_dir($directory . DIRECTORY_SEPARATOR . $item)) {
                    $folders[] = $item;
                }
            }
        }
        sort($folders, SORT_STRING);
        return $this->ok(['type' => $type, 'folders' => array_values($folders)]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function tokensList(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId !== null && $this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }
        $timezone = $campaignId !== null ? $this->campaignTimezone($campaignId) : (string)($this->settings['timezone'] ?? 'UTC');
        [$startTs, $endTs] = $this->readTimeRange($request, $timezone);
        return $this->ok([
            'campaign_id' => $campaignId,
            'from' => $startTs,
            'to' => $endTs,
            'tokens' => $this->db->get_click_param_keys($campaignId, $startTs, $endTs),
        ]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function tokensValues(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId === null) {
            return $this->fail(400, 'missing_campaign_id', 'Missing campaign_id.');
        }
        if ($this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }
        $field = trim((string)($request['field'] ?? ''));
        if (str_starts_with($field, 'param.')) {
            $field = substr($field, 6);
        }
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $field) !== 1) {
            return $this->fail(422, 'invalid_request', 'field must be a token name.');
        }
        $timezone = $this->campaignTimezone($campaignId);
        [$startTs, $endTs] = $this->readTimeRange($request, $timezone);
        return $this->ok([
            'campaign_id' => $campaignId,
            'field' => $field,
            'from' => $startTs,
            'to' => $endTs,
            'values' => $this->db->get_distinct_click_param_values($campaignId, $startTs, $endTs, $field),
        ]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array{status: int, body: array<string, mixed>}
     */
    private function statsGet(array $request): array
    {
        $campaignId = $this->readCampaignId($request);
        if ($campaignId === null) {
            return $this->fail(400, 'missing_campaign_id', 'Missing campaign_id.');
        }
        if ($this->db->get_campaign_name($campaignId) === '') {
            return $this->fail(404, 'campaign_not_found', 'Campaign not found.');
        }

        $timezone = $this->campaignTimezone($campaignId);
        [$startTs, $endTs] = $this->readTimeRange($request, $timezone);
        $columns = $this->readStatColumns($request['columns'] ?? null);
        $groupBy = $this->readGroupBy($request['groupby'] ?? null);
        $filters = $this->readStatsFilters($request['filters'] ?? null);

        $rows = $this->db->get_statistics(
            $columns,
            $groupBy,
            $campaignId,
            (string)$startTs,
            (string)$endTs,
            $timezone,
            $filters
        );
        return $this->ok([
            'campaign_id' => $campaignId,
            'from' => $startTs,
            'to' => $endTs,
            'columns' => $columns,
            'groupby' => $groupBy,
            'rows' => $rows,
        ]);
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function systemInfo(): array
    {
        // The admin directory is renamed to adminPath on installs that use a custom path.
        $adminPath = trim((string)($this->settings['adminPath'] ?? ''), '/\\');
        if ($adminPath === '' || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $adminPath) !== 1) {
            $adminPath = 'admin';
        }
        return $this->ok([
            'version' => $this->readTextFile(__DIR__ . '/' . $adminPath . '/version.txt'),
            'php_version' => PHP_VERSION,
            'timezone' => (string)($this->settings['timezone'] ?? 'UTC'),
            'debug' => ($this->settings['debug'] ?? false) === true,
            'geo_bases_version' => $this->readTextFile(__DIR__ . '/bases/update.txt'),
            'status' => (new SystemStatus(__DIR__, $this->settings))->get(),
        ]);
    }

    private function readTextFile(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $content = trim((string)file_get_contents($path));
        return $content === '' ? null : $content;
    }

    /**
     * @param array<string, mixed> $request
     */
    private function readClickId(array $request): string
    {
        $value = $request['clickid'] ?? $request['subid'] ?? '';
        if (!is_scalar($value)) {
            throw new InvalidArgumentException('clickid must be a string.');
        }
        $clickid = trim((string)$value);
        if (strlen($clickid) > self::MAX_CLICKID_LENGTH) {
            throw new InvalidArgumentException('clickid is too long.');
        }
        return $clickid;
    }

    /**
     * @param array<string, mixed> $request
     */
    private function readCampaignId(array $request): ?int
    {
        if (!array_key_exists('campaign_id', $request)) {
            return null;
        }
        return self::readNonNegativeInt($request['campaign_id'], 'campaign_id');
    }

    /** 0 is the system Traffic Back campaign. */
    private static function readNonNegativeInt(mixed $value, string $name): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1)) {
            throw new InvalidArgumentException($name . ' must be a non-negative integer.');
        }
        if ((int)$value < 0) {
            throw new InvalidArgumentException($name . ' must be a non-negative integer.');
        }
        return (int)$value;
    }

    private static function readBoundedInt(mixed $value, string $name, int $min, ?int $max = null): int
    {
        $int = self::readNonNegativeInt($value, $name);
        if ($int < $min || ($max !== null && $int > $max)) {
            throw new InvalidArgumentException($name . ' must be between ' . $min . ' and ' . ($max ?? PHP_INT_MAX) . '.');
        }
        return $int;
    }

    private function readCampaignName(array $request): string
    {
        $name = $request['name'] ?? null;
        if (!is_string($name) || trim($name) === '') {
            throw new InvalidArgumentException('name must be a non-empty string.');
        }
        return trim($name);
    }

    /**
     * @return array<string, mixed>|null null when settings is absent
     */
    private function readSettingsPatch(array $request): ?array
    {
        if (!array_key_exists('settings', $request)) {
            return null;
        }
        $settings = $request['settings'];
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
            throw new InvalidArgumentException('settings must be an object.');
        }
        return $settings;
    }

    private function readCost(mixed $value): float
    {
        if (!is_numeric($value) || is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException('Cost must be a number greater than or equal to 0.');
        }
        $cost = (float)$value;
        if (!is_finite($cost) || $cost < 0 || $cost > self::MAX_COST) {
            throw new InvalidArgumentException('Cost must be a number greater than or equal to 0.');
        }
        return $cost;
    }

    /**
     * @param array<string, mixed> $existing
     * @return array<string, string>
     */
    private function mergeParams(array $existing, mixed $incoming): array
    {
        if (!is_array($incoming) || array_is_list($incoming) && $incoming !== []) {
            throw new InvalidArgumentException('params must be an object.');
        }
        foreach ($incoming as $key => $value) {
            if (!is_string($key) || preg_match('/^[A-Za-z0-9_]{1,64}$/', $key) !== 1) {
                throw new InvalidArgumentException('Invalid params key.');
            }
            if (in_array($key, ['clickid', 'subid', 'cost', 'cpc', 'key', 'action'], true)) {
                throw new InvalidArgumentException('params contains a reserved key.');
            }
            if ($value === null) {
                unset($existing[$key]);
                continue;
            }
            if (!is_scalar($value)) {
                throw new InvalidArgumentException('params values must be scalars.');
            }
            $existing[$key] = (string)$value;
        }
        return $existing;
    }

    /**
     * @param array<string, mixed> $request
     * @return array{0: int, 1: int}
     */
    private function readTimeRange(array $request, string $timezone): array
    {
        if (!array_key_exists('from', $request) || !array_key_exists('to', $request)) {
            throw new InvalidArgumentException('from and to are required.');
        }
        $startTs = $this->parseTimeBoundary($request['from'], $timezone, false);
        $endTs = $this->parseTimeBoundary($request['to'], $timezone, true);
        if ($startTs > $endTs) {
            throw new InvalidArgumentException('from must be earlier than to.');
        }
        return [$startTs, $endTs];
    }

    private function parseTimeBoundary(mixed $value, string $timezone, bool $endOfDay): int
    {
        if (is_int($value) || (is_string($value) && preg_match('/^\d{9,12}$/', $value) === 1)) {
            $timestamp = (int)$value;
            if ($timestamp <= 0) {
                throw new InvalidArgumentException('Invalid date.');
            }
            return $timestamp;
        }
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('Invalid date.');
        }
        $raw = trim($value);
        try {
            $zone = new DateTimeZone($timezone);
        } catch (Exception) {
            $zone = new DateTimeZone('UTC');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw . ($endOfDay ? ' 23:59:59' : ' 00:00:00'), $zone);
            if ($date === false) {
                throw new InvalidArgumentException('Invalid date.');
            }
            return $date->getTimestamp();
        }
        try {
            return (new DateTimeImmutable($raw, $zone))->getTimestamp();
        } catch (Exception) {
            throw new InvalidArgumentException('Invalid date.');
        }
    }

    /**
     * @return array<string, string>
     */
    private function readParamEquals(mixed $filters): array
    {
        if ($filters === null || $filters === []) {
            return [];
        }
        if (!is_array($filters) || array_is_list($filters)) {
            throw new InvalidArgumentException('filters must be an object.');
        }
        $params = array_key_exists('params', $filters) ? $filters['params'] : $filters;
        if (!is_array($params) || (array_is_list($params) && $params !== [])) {
            throw new InvalidArgumentException('filters.params must be an object.');
        }
        $equals = [];
        foreach ($params as $key => $value) {
            if (!is_string($key) || preg_match('/^[A-Za-z0-9_]{1,64}$/', $key) !== 1) {
                throw new InvalidArgumentException('Invalid cost filter parameter name.');
            }
            if (!is_scalar($value)) {
                throw new InvalidArgumentException('Cost filter values must be scalars.');
            }
            $equals[$key] = (string)$value;
        }
        return $equals;
    }

    /**
     * @return list<string>
     */
    private function readStatColumns(mixed $columns): array
    {
        if ($columns === null) {
            return self::DEFAULT_STAT_COLUMNS;
        }
        if (!is_array($columns) || $columns === []) {
            throw new InvalidArgumentException('columns must be a non-empty array.');
        }
        $selected = [];
        foreach ($columns as $column) {
            if (!is_string($column) || !in_array($column, self::STAT_COLUMNS, true)) {
                throw new InvalidArgumentException('Unknown statistics column.');
            }
            if (!in_array($column, $selected, true)) {
                $selected[] = $column;
            }
        }
        return $selected;
    }

    /**
     * @return list<string>
     */
    private function readGroupBy(mixed $groupBy): array
    {
        if ($groupBy === null) {
            return [];
        }
        if (!is_array($groupBy)) {
            throw new InvalidArgumentException('groupby must be an array.');
        }
        $selected = [];
        foreach ($groupBy as $field) {
            if (!is_string($field) || !in_array($field, self::GROUP_BY_FIELDS, true)) {
                throw new InvalidArgumentException('Unknown groupby field.');
            }
            if (!in_array($field, $selected, true)) {
                $selected[] = $field;
            }
        }
        return $selected;
    }

    /**
     * @return array<string, mixed>
     */
    private function readStatsFilters(mixed $filters): array
    {
        if ($filters === null || $filters === []) {
            return [];
        }
        if (!is_array($filters)) {
            throw new InvalidArgumentException('filters must be an object.');
        }
        if (isset($filters['rules']) && is_array($filters['rules'])) {
            foreach ($filters['rules'] as $rule) {
                if (!is_array($rule)) {
                    throw new InvalidArgumentException('Invalid statistics filter.');
                }
                $field = (string)($rule['field'] ?? '');
                $operator = (string)($rule['operator'] ?? '');
                $isParam = str_starts_with($field, 'param.') && preg_match('/^param\.[A-Za-z0-9_]+$/', $field) === 1;
                if ((!$isParam && !in_array($field, self::FILTER_FIELDS, true)) || !in_array($operator, self::FILTER_OPERATORS, true)) {
                    throw new InvalidArgumentException('Invalid statistics filter.');
                }
            }
            $condition = strtoupper((string)($filters['condition'] ?? 'AND'));
            return [
                'condition' => $condition === 'OR' ? 'OR' : 'AND',
                'rules' => array_values($filters['rules']),
            ];
        }

        $rules = [];
        foreach ($filters as $field => $value) {
            if (!is_string($field)) {
                throw new InvalidArgumentException('Invalid statistics filter.');
            }
            if ($field === 'params') {
                if (!is_array($value)) {
                    throw new InvalidArgumentException('filters.params must be an object.');
                }
                foreach ($value as $paramName => $paramValue) {
                    if (!is_string($paramName) || preg_match('/^[A-Za-z0-9_]+$/', $paramName) !== 1 || !is_scalar($paramValue)) {
                        throw new InvalidArgumentException('Invalid statistics filter.');
                    }
                    $rules[] = ['field' => 'param.' . $paramName, 'operator' => '=', 'value' => (string)$paramValue];
                }
                continue;
            }
            if (!in_array($field, self::FILTER_FIELDS, true) || !is_scalar($value)) {
                throw new InvalidArgumentException('Invalid statistics filter.');
            }
            $rules[] = ['field' => $field, 'operator' => '=', 'value' => (string)$value];
        }
        return $rules === [] ? [] : ['condition' => 'AND', 'rules' => $rules];
    }

    private function campaignTimezone(int $campaignId): string
    {
        return $this->timezoneOf($this->db->get_campaign_settings($campaignId));
    }

    /**
     * @return array<string, mixed>
     */
    private function campaignPayload(int $campaignId, ?string $name = null): array
    {
        $name ??= $this->db->get_campaign_name($campaignId);
        $settings = $this->db->get_campaign_settings($campaignId);
        $settings = is_array($settings) ? $settings : [];
        return [
            'id' => $campaignId,
            'name' => $name,
            'domains' => $this->normalizeDomains($settings['domains'] ?? []),
            'timezone' => $this->timezoneOf($settings),
            'settings' => $settings,
        ];
    }

    private function timezoneOf(mixed $settings): string
    {
        $timezone = is_array($settings) ? (string)($settings['statistics']['timezone'] ?? '') : '';
        if ($timezone === '' || !in_array($timezone, timezone_identifiers_list(), true)) {
            return (string)($this->settings['timezone'] ?? 'UTC');
        }
        return $timezone;
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>} rules for Db::get_clicks_paginated() and the param.* names they reference
     */
    private function readClickFilters(mixed $filters, string $view): array
    {
        if ($filters === null || $filters === []) {
            return [[], []];
        }
        if (!is_array($filters) || !isset($filters['rules']) || !is_array($filters['rules'])) {
            throw new InvalidArgumentException('filters must be an object with a rules list.');
        }
        $rules = [];
        $paramColumns = [];
        foreach ($filters['rules'] as $rule) {
            if (!is_array($rule)) {
                throw new InvalidArgumentException('Invalid clicks filter.');
            }
            $field = (string)($rule['field'] ?? '');
            $operator = (string)($rule['operator'] ?? '');
            $isParam = preg_match('/^param\.([A-Za-z0-9_]+)$/', $field, $matches) === 1;
            if ((!$isParam && !in_array($field, self::CLICK_FILTER_FIELDS[$view], true))
                || !in_array($operator, self::FILTER_OPERATORS, true)) {
                throw new InvalidArgumentException('Invalid clicks filter.');
            }
            $value = $rule['value'] ?? null;
            $normalized = ['field' => $field, 'operator' => $operator];
            if (in_array($operator, ['=', '!='], true) && !is_scalar($value)) {
                throw new InvalidArgumentException('Invalid clicks filter value.');
            }
            if (in_array($operator, ['in', 'not_in'], true)) {
                if (is_string($value)) {
                    $value = array_map('trim', explode(',', $value));
                }
                if (!is_array($value) || array_filter($value, 'is_scalar') !== $value) {
                    throw new InvalidArgumentException('Invalid clicks filter value.');
                }
                $value = array_map('strval', array_values($value));
            }
            if (!in_array($operator, ['is_null', 'is_not_null'], true)) {
                $normalized['value'] = is_scalar($value) ? (string)$value : $value;
            }
            if ($isParam) {
                $paramColumns[] = $matches[1];
            }
            $rules[] = $normalized;
        }
        if ($rules === []) {
            return [[], []];
        }
        $condition = strtoupper((string)($filters['condition'] ?? 'AND'));
        return [['condition' => $condition === 'OR' ? 'OR' : 'AND', 'rules' => $rules], $paramColumns];
    }

    /**
     * @param mixed $domains
     * @return list<string>
     */
    private function normalizeDomains(mixed $domains): array
    {
        if (!is_array($domains)) {
            return [];
        }
        $normalized = [];
        foreach ($domains as $domain) {
            if (is_string($domain) && trim($domain) !== '') {
                $normalized[] = trim($domain);
                continue;
            }
            if (is_array($domain) && is_string($domain['name'] ?? null) && trim($domain['name']) !== '') {
                $normalized[] = trim($domain['name']);
            }
        }
        return array_values(array_unique($normalized));
    }

    /**
     * @param array<string, mixed> $click
     * @param list<string> $extraFields view-specific columns to keep (reason, variant); param.* columns are always kept
     * @return array<string, mixed>
     */
    private function publicClick(array $click, array $extraFields = []): array
    {
        $public = [];
        foreach ($click as $field => $value) {
            $keep = in_array($field, self::CLICK_FIELDS, true)
                || in_array($field, $extraFields, true)
                || (is_string($field) && str_starts_with($field, 'param.'));
            if ($keep) {
                $public[$field] = $value;
            }
        }
        foreach (['id', 'campaign_id', 'time', 'step'] as $intField) {
            if (array_key_exists($intField, $public)) {
                $public[$intField] = (int)$public[$intField];
            }
        }
        foreach (['cost', 'payout'] as $floatField) {
            if (array_key_exists($floatField, $public)) {
                $public[$floatField] = (float)$public[$floatField];
            }
        }
        if (array_key_exists('params', $public) && !is_array($public['params'])) {
            $public['params'] = [];
        }
        if (array_key_exists('path', $public) && !is_string($public['path'])) {
            $public['path'] = '';
        }
        return $public;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{status: int, body: array<string, mixed>}
     */
    private function ok(array $data, string $code = 'ok'): array
    {
        return ['status' => 200, 'body' => ['ok' => true, 'code' => $code, 'data' => $data]];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function fail(int $status, string $code, string $message): array
    {
        return ['status' => $status, 'body' => ['ok' => false, 'code' => $code, 'message' => $message]];
    }

    /**
     * @return array{status: int, body: string, plain: bool}
     */
    private function hidden(): array
    {
        return ['status' => 404, 'body' => 'Not Found', 'plain' => true];
    }
}
