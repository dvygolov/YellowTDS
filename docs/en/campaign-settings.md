# Campaign Settings

## Main Sections

The campaign settings page includes:

- Domains
- Flows
- Conversions
- Events
- Misc
- Postbacks
- Integration
- Scripts

The **Traffic Back** system campaign has no **Domains**, **Integration**, or Safe Flows. Its final **Default** flow is a mandatory filterless catch-all; a fresh installation configures it to return HTTP 200. See [Campaigns](campaigns.md#traffic-back-system-campaign).

![Traffic Back settings with the mandatory Default flow](../assets/screenshots/traffic-back-settings.png)

The campaign name is shown at the top of the sidebar. Use the pencil icon beside it to rename a regular campaign without returning to the dashboard; the Traffic Back name is fixed. Compact icons repeat the primary section icons; Safe Flows use a shield and offer flows use a separate route icon.

Every primary section starts with a consistent icon, title, and one-line description of its scope. These introductions are navigation aids; they do not change how campaign settings are saved.

All editor sections use one full-size treatment for text actions. Icon-only actions use the same height as the step controls, including rows added without reloading the page.

## Mobile Layout

On a phone the sidebar becomes a slide-in drawer. The **☰** button in the sticky top bar opens it, picking a section closes the drawer, and the bar shows the current section name. The campaign name and the close button stay visible while the drawer scrolls.

Content uses the full width, fields and buttons get larger, and **Save settings** sticks to the bottom so it is reachable anywhere on the page. Step and path dialogs keep **Cancel** / **Save** pinned at the bottom as well. Win Probability rows reflow: name and percent on top, bar and volume below.

![Campaign settings on a phone](../assets/screenshots/campaign-settings-mobile.png)

![Section menu on a phone](../assets/screenshots/campaign-settings-mobile-nav.png)

## Domains

The **Domains list** group contains every campaign domain. Each row shows its check result and keeps the reputation and delete buttons aligned with the domain field.

The shield button runs a VirusTotal and Google Safe Browsing reputation check for the domain in one request. A green shield means both checks are clean (or VirusTotal has no data for the host yet), a red shield means VirusTotal detections or a Safe Browsing list match, and a gray shield means the check produced no result. Hover the icon: the tooltip shows the VirusTotal detection and engine counts, reputation and categories, together with the Safe Browsing threat types. API keys are set in **Settings → Integrations**; without a key the corresponding check is reported as not configured. The check runs only on demand, from the row button.

Possible DNS check statuses: a green checkmark means the domain points to this server's IP; a `CF` badge means the domain is behind the Cloudflare proxy, which is valid; a gray question mark means the server's public IP could not be detected (local setup or a reverse proxy on the same host), so the IP match is skipped — the tooltip still shows where the domain resolves; a yellow triangle means a real problem: no DNS record found or the domain points to someone else's IP. Hover the icon for details.

Domains are stored in lowercase without a scheme or path. A hostname, IP/`localhost`, and an optional port are supported. A wildcard is allowed only at the beginning: `*.example.com` matches `a.example.com` and `a.b.example.com`, but not the `example.com` apex. Overlapping rules across campaigns are rejected and the editor names both conflicting campaigns. New and duplicated campaigns start with an empty domain list.

On save, YellowTDS automatically writes `caching/runtime/domains.php` and the complete campaign settings to `caching/runtime/campaign-<id>.php`. Runtime includes these PHP files directly. If the domain index or the selected campaign file is missing or unreadable, the request falls back to the normal SQLite lookup; the next campaign save recreates the full set.

![Campaign settings overview](../assets/screenshots/campaign-settings-overview.png)

## Flows

This section combines Safe Flows, the fixed **JS Checks** gate, and regular offer flows. Routing order is Safe Flows → JS gate → offer flows → **Traffic Back**. The first matching flow wins; empty filters are a catch-all.

**Add Safe Flow** creates a safe route whose filters and Safe action are edited on one page without Steps. **Add Flow** creates an offer funnel with paths (whole funnels), distribution, and Thompson Sampling. Safe Flows and offer flows can be reordered only within their own group, while the JS gate remains between them. A campaign without Safe Flows disables the safe branch without another switch. See [Safe Flows](white-settings.md).

**Save user path (Sticky)** reuses step variants when a visitor returns, but flow matching still runs on every visit. The **Add JS Checks** button inserts the fixed gate into the flow list and its sidebar entry, and the trash button in the gate row removes it again; there is only one gate, so the add button is disabled while it exists. That section configures timeout, tests, and timezone.

![JS Checks settings: timeout, tests, and timezone only](../assets/screenshots/js-checks-settings.png)

Use the `−/+` control beside **Flows** to collapse or expand the whole tree. The same control beside an individual flow affects only its paths. Tree state is saved per campaign.

![Safe Flows and the JS gate in campaign settings](../assets/screenshots/campaign-safe-flows.png)


## Integration

Campaign launch methods are collected on one screen:

- **PHP Connect** shows the `api/phpconnect.php` URL and the campaign API key used by the bundled `phpclient.php`.
- **JavaScript Connect** shows the ready-to-embed `<script>` tag and controls whether the routed page replaces the current content, opens in an iframe, or redirects the browser.

JavaScript Connect Action is a campaign-wide integration setting and is no longer shown under Flows.

![Campaign integration settings](../assets/screenshots/campaign-settings-integration.png)

## Scripts

Backfix, redirects, and image lazy loading use the same explicit **Off/On** switches as the campaign-wide flow options. Feature-specific fields appear only while the corresponding switch is On.

## Events

This section configures enabled scroll-depth and visible-time thresholds plus the allowlist for custom browser events. Only those enabled `scroll_*`, `stay_*`, and custom events are available in the **Events** searchable chip field of an S2S rule. Performance/RUM metrics are not S2S events. See [Events](events.md) for collection semantics.

## Misc

The **Misc** section contains **Uniqueness counting**, its identifier method and sliding TTL, plus the campaign timezone used by reports and daily conversion caps. Timezone options retain their IANA identifier and show the current UTC offset, for example `Europe/Samara (UTC+04:00)`; the offset can change with daylight-saving rules. The timezone selector in the statistics header edits this same value. See [Uniqueness Counting](uniqueness.md) for identifier, flow-filter, cookie, GET-array, and statistics behavior.

## Conversions

This section contains the campaign status catalog, transaction-ID deduplication, the comma-separated transaction ID parameter names accepted from different affiliate programs, successful-form conversion settings, and the optional website helper. See [Conversions and Postbacks](postbacks.md).

## Postbacks

The Postbacks section contains Key protection and outgoing S2S rules. With **Key protection** enabled, an incoming postback must include `pbkey`; list accepted values as comma-separated entries in **Allowed key values**. Rejected postbacks are masked as `404 Not Found` outside Debug Mode.

Each S2S rule has two searchable chip fields: **Conversion statuses** from the Conversions catalog and **Events** from enabled scroll/time/custom browser events. They use OR semantics: any selected status or event is enough to run the rule. See [Conversions and Postbacks](postbacks.md) for macros, one-time browser-event delivery, and fire-and-forget behavior for event-triggered S2S only.
