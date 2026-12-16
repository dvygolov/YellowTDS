# API and Endpoints

## Main Runtime Endpoints

- `index.php`
- `js/index.php`
- `api/phpconnect.php`
- `api/postback.php`
- `api/conversion.php`
- `api/manage.php`
- `send.php`
- `next.php`
- `api/updateparams.php`

## Management API

`api/manage.php` is a hidden JSON API for server-side integrations: full campaign control, clicks, costs, statistics and system health. The global key is set in Settings → Security. An empty key disables the API. Send it as `X-Ytds-Key`, `Authorization: Bearer`, or JSON `key`. Requests without a valid key, and non-POST requests, return `404 Not Found`. Debug mode returns JSON errors instead. The body limit is 1 MB. Success: `{"ok":true,"code":"ok","data":{...}}`, failure: `{"ok":false,"code":"...","message":"..."}`. Every state-changing action is written to the log with `source = manage-api`.

The JSON body must include `action`.

### Campaigns

- `campaigns.list` — `[{id, name}]`
- `campaigns.get` — `{campaign_id}` → `{id, name, domains, timezone, settings}`. `settings` is the complete campaign settings JSON exactly as stored in the database (including the PHP Connect `apikey`). Change it and send it back through `campaigns.update`.
- `campaigns.create` — `{name, clone_from?, settings?}`. Without `clone_from` the campaign is created from the `db/default.json` template (system timezone); with `clone_from` it is a copy of another campaign: domains are cleared and a new `apikey` is generated. `settings` is applied on top by the same validator the admin form uses; on an error nothing is created (`422 campaign_invalid` or `409 domain_conflict`). `clone_from=0` is rejected.
- `campaigns.update` — `{campaign_id, name?, settings?}`. Renames and/or updates settings; the response is the saved campaign after normalization (weights, labels, loadtype). `settings` follows the admin form semantics: objects are merged recursively into the stored settings, lists (`flows`, `paths`, `steps`, `urls`, `domains`, …) replace the stored lists, so `flows` is always sent in full. Errors: `422 campaign_invalid` with the same message the admin shows, and `409 domain_conflict` when a domain overlaps another campaign.
- `campaigns.delete` — `{campaign_id}` → `{id, deleted: true}`. SQLite removes the campaign's clicks, blocked clicks, steps and conversions together with it (`ON DELETE CASCADE`), exactly like deleting in the admin panel.
- `folders.list` — `{type: "landing"|"white"}` (default `landing`) → `{type, folders: [...]}`. Folders that folder steps can reference: offer steps use `caching/landings`, Safe Flows use `caching/whites`.

The system **Traffic Back** campaign (`id=0`) is read and updated through `campaigns.get` / `campaigns.update` (settings only); the same code enforces its constraints — no domains, no Safe Flows, the Default flow always last. It cannot be renamed or deleted: `422 traffic_back_protected`. `clicks.list`, `cost.distribute`, `tokens.*` and `stats.get` also accept `campaign_id=0`.

### Clicks, costs, statistics

- `click.get` — `{clickid}` or `{subid}`
- `click.update` — `{clickid, params?, cost?}`. `params` are merged; `cost` replaces the click cost. A `null` param value deletes that token.
- `clicks.list` — `{campaign_id, from, to, view?, page?, size?, sort?, dir?, filters?, search?}`. Paginated clicks of one campaign. `view` is `allowed` (default), `blocked` or `leads`; `size` up to 1000; `sort` is any click column or `param.<name>`, `dir` is `asc`/`desc`; `search` is a substring of `userid`/`clickid`. `filters` — `{condition?: "AND"|"OR", rules: [{field, operator, value?}]}` with the operators `=`, `!=`, `in`, `not_in`, `contains`, `not_contains`, `is_null`, `is_not_null`; the field set depends on the `view` (`blocked` adds `reason` and `variant`, the others add `referer`, `step`, `path`, `status`), `ip` and `param.<name>` work everywhere. Response: `{clicks, page, size, last_page, from, to}`; the `param.*` columns used by filters and sorting are added to the rows.
- `cost.distribute` — `{from, to, amount, campaign_id?, filters?}`. Splits the amount evenly across matching clicks. `campaign_id` is optional: when it is omitted, every campaign is searched, so the amount is distributed across all matching clicks at once; when it is set, only that campaign is updated. `from`/`to` are `YYYY-MM-DD` in the campaign timezone (the Settings timezone when `campaign_id` is omitted) or unix timestamps. Token filter: `{"params":{"utm_campaign":"fb"}}`.
- `tokens.list` — `{campaign_id?, from, to}` → click URL parameter names usable as tokens
- `tokens.values` — `{campaign_id, field, from, to}` → distinct token values (for PixelLink broadcasting)
- `stats.get` — `{campaign_id, from, to, columns?, groupby?, filters?}`. Read-only campaign statistics. `filters` uses the `clicks.list` format; fields: `country`, `lang`, `os`, `osver`, `brand`, `model`, `device`, `isp`, `client`, `clientver`, `referer`, `flow`, `step`, `landing`, `path`, `status` and `param.<name>`. `contains` and `not_contains` take one string: matching is a case-insensitive substring search, `%` and `_` are literal characters, and `not_contains` also includes records with an empty value.

### System

- `system.info` — YellowTDS version, PHP version, timezone, Debug mode flag, GeoBase version and the `status` block: disk, database, cache directory and logs sizes.

The API does not replace postbacks: statuses and payouts arrive through `api/postback.php`.

`api/updateparams.php` remains a public landing-page GET pixel: it updates tokens by `clickid` and never writes cost. Outside Debug mode, failures are masked as `404 Not Found`.

## Conversion Endpoints

`api/postback.php` accepts `clickid`, `status`, optional `payout`, `currency`, a campaign-configured transaction ID parameter, and campaign `pbkey`. The default transaction ID name is `tid`; campaigns can allow several names for different affiliate programs. Send only one non-empty configured name per request. Query and form fields are read explicitly, while cookies and a field duplicated between GET and POST are rejected or ignored as described in [Conversions and Postbacks](postbacks.md). The endpoint returns a structured JSON result unless pbkey protection masks a rejected request as `404 Not Found`.

`api/conversion.php` is a same-origin POST endpoint used by the injected `ytdsConversion(status)` helper. Website status tracking must be enabled in the campaign. It accepts only the current `clickid` and an internal status name or alias; payout is not exposed to the browser.

All conversion sources write the same `conversions` history and update the click snapshot atomically.

## Campaign Integration

The campaign editor's **Integration** section keeps both external launch methods together:

- PHP Connect: copy the endpoint and campaign API key into the bundled `phpclient.php`.
- JavaScript Connect: embed the displayed `js/index.php` script tag and select how the routed page is opened.

The JavaScript action is stored per campaign and supports content replacement, iframe, and redirect modes.

## Admin Endpoints

- `admin/login.php`
- `admin/campeditor.php`
- `admin/clmnseditor.php`
- `admin/clicksdata.php`
- `admin/campaignsdata.php`
- `admin/statisticsdata.php`
- `admin/statsdata.php`
- `admin/fileeditor.php`
- `admin/listfolders.php`
- `admin/zipupload.php`
