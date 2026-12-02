# Black Settings and Flows

## Main Areas

- JS Connect action
- JS Checks
- flows

## JS Checks

This is an additional verification stage that runs in the visitor's browser. Before black content is shown, the page loads the `js/detect.js` script, which executes the selected tests and requests the real content only after all of them pass.

When any test fails, the offer flow does not run and the click is stored in Blocked clicks with `flow = JS Checks` and a reason equal to the failed test name (for example, `browserscreen`), or `timeout` if an interactive test received no visitor action in time.

Tests come in two kinds:

- **Non-interactive** run instantly on page load and require no visitor participation.
- **Interactive** wait for a real visitor action until **Timeout** expires. Every enabled interactive test must pass: content is requested only when all of them are done.

| Test | Kind | What It Checks |
| --- | --- | --- |
| **Mouse click / Touch start** (`pointerdown`) | Interactive | A real mouse click or screen touch. Bots without user input emulation are cut off by the timeout. |
| **Text typing** (`keydown`) | Interactive | Any key press. Suitable for desktop traffic; causes false positives on mobile traffic without keyboard input. |
| **Device motion** (`devicemotion`) | Interactive, Android only | Real accelerometer reading changes. Passes automatically on non-Android devices, so it does not disturb desktop and iOS traffic. |
| **Device orientation** (`deviceorientation`) | Interactive, Android only | Real gyroscope reading changes. Passes automatically on non-Android devices. |
| **Audio engine existence** (`audiocontext`) | Non-interactive | Presence of `AudioContext`. A missing audio stack is typical for stripped-down headless environments and emulators. |
| **Time zone** (`timezone`) | Non-interactive | The browser's timezone offset must fall within the **Minimum/Maximum allowed timezone** range. Catches bots whose server timezone does not match the campaign GEO. The range fields are shown only while this test is enabled. |
| **Browser screen** (`browserscreen`) | Non-interactive | Screen presence and size consistency. Failure means: zero browser window size (`outerWidth`/`outerHeight` — a typical sign of headless without window emulation), zero `screen.width`/`screen.height`, or a viewport wider than the physical screen. |
| **Automation detection** (`automation`) | Non-interactive | One combined check of browser automation: the `navigator.webdriver` flag and its rewritten getter; the CDP `Runtime.enable` leak that Puppeteer, Playwright and similar clients switch on (an extra `error.name` read and a call to `Error.prepareStackTrace` on `console.*`, plus open DevTools); native function tampering by stealth plugins and fingerprint spoofers (`Proxy` wrappers, own properties on `navigator`, a dirty `navigator.webdriver` inside a freshly created iframe); globals left by Selenium, ChromeDriver, Puppeteer, Playwright, PhantomJS (`__pwInitScripts`, `$cdc_…`, `domAutomation`); and a mobile User-Agent that disagrees with the real engine and hardware (mobile UA without multi-touch, an iOS UA on Chromium, an Android UA on a desktop CPU — what device emulation looks like). Any of these fails the click with the `automation` reason; the exact cause is logged to the debug console. |

## Flows

A flow contains:

- name
- filters
- paths (whole funnels)
- distribution
- optimization settings

Flows are evaluated in order. Drag the handle to the left of a flow name to reorder it. When the handle has keyboard focus, `↑` and `↓` provide the same control.

When [uniqueness counting](uniqueness.md) is enabled, flow filters include Campaign and Flow uniqueness conditions. Safe Flows never expose this filter.

## Filter Value Format

For fields with **in** and **not in**, enter multiple values as a comma-separated list without quotes: `en,it`, `desktop,mobile,other`, `Android,iOS`. Spaces around commas are ignored, and matching is case-insensitive. These operators require an exact value match; use **contains** or **not contains** for partial matching when the selected filter supports them.

**Safe Flow** filters and **Flow Filters** share the same core rule set. **Uniqueness**, **Conversion cap (campaign)**, and **Conversion cap (flow)** are available only in offer flows. A flow with no rules is a catch-all: in that case the block shows only the AND/OR toggle and the **+ Add rule** / **+ Add group** buttons, with no rule row.

| Filter | What It Checks | Operators | What To Enter |
| --- | --- | --- | --- |
| **OS** | Operating system from User-Agent/Client Hints. | **in**, **not in** | DeviceDetector OS names: `Android`, `iOS`, `Windows`, `Mac`, `GNU/Linux`, `Ubuntu`. Use commas for multiple values. |
| **OS version** | Operating system version. | **in**, **not in**, **<=**, **>=** | Version numbers: `10`, `11`, `14`, `17.1`. Comparisons use version comparison. |
| **Device** | Device type from DeviceDetector. | **in**, **not in** | `desktop`, `mobile`, `tablet`, `other`, or an exact device type from the list below. |
| **Bot** | Server-side bot detection by User-Agent. | **=** | Select **Yes** or **No** in the UI. Saved rules use `yes` and `no`. |
| **Brand** | Device manufacturer. | **contains**, **not contains**, **in**, **not in** | Examples: `Apple`, `Samsung`, `Xiaomi`, `Huawei`. The value may be empty when the brand is unknown. |
| **Model** | Device model. | **contains**, **not contains**, **in**, **not in** | Examples: `iPhone`, `SM-G991B`, `Pixel 8`. Desktop traffic often has an empty model. |
| **Client** | Client/browser from User-Agent. | **contains**, **not contains**, **in**, **not in** | Examples: `Chrome`, `Mobile Safari`, `Firefox`, `Facebook`, `Instagram`. Use **contains** for broad browser families. |
| **ClientVer** | Client/browser version. | **<=**, **>=**, **in**, **not in** | Examples: `120`, `120.0`, `17.4`. Comparisons use version comparison. |
| **Country** | Visitor country by IP. | **in**, **not in** | Two-letter [ISO 3166-1 alpha-2 country codes](https://en.wikipedia.org/wiki/ISO_3166-1_alpha-2): `US`, `IT`, `RU`, `DE`, `BR`. |
| **Language** | Primary browser language from `Accept-Language`. | **in**, **not in** | Two-letter [ISO 639-1 language codes](https://en.wikipedia.org/wiki/List_of_ISO_639_language_codes): `en`, `it`, `ru`, `de`. |
| **UserAgent** | Full User-Agent string. | **contains**, **not contains** | String fragments: `facebook`, `facebot`, `curl`, `gce-spider`, `yandex.com`, `odklbot`. |
| **ISP** | ISP/ASN organization by IP. | **contains**, **not contains** | Provider or datacenter name fragments: `facebook`, `google`, `amazon`, `azure`, `digitalocean`, `microsoft`. |
| **Referer** | HTTP `Referer` header. | **=**, **!=**, **contains**, **not contains** | A full URL or source fragment. Empty value is allowed when you need to check missing referer. |
| **Domain** | Campaign domain receiving the request. | **in**, **not in** | Current request host, for example `example.com`, `promo.example.com`. |
| **Host** | Incoming request host or explicit `tds_host` prefill. | **in**, **not in** | Usually the same as **Domain** for direct traffic. Useful for server-side integrations that pass host explicitly. |
| **VPN&Tor** | IP proxy/VPN plugin result. | **=** | Select **Detected** or **NOT Detected** in the UI. |
| **IP Base** | Whether the IP is present in a text base under `bases/`. | **in**, **not in** | One or more base filenames: `bots1.txt,bots2.txt`. Files may contain IP addresses and CIDR ranges. |
| **URL Parameter** | URL query parameter existence or value. | **in**, **not in**, **exists**, **not exists** | First field: parameter name, such as `utm_source`; second field for **in/not in**: comma-separated values, such as `fb,tt`. |
| **Uniqueness** | Visitor uniqueness in campaign or flow scope. | **is unique**, **is not unique** | Flow-only. Available after [uniqueness counting](uniqueness.md) is enabled. Scope: **Campaign** or **Flow**. |
| **Conversion cap (campaign)** | Daily conversion cap across the whole campaign. | `<`, `<=`, `=`, `!=`, `>=`, `>` | Flow-only. Select campaign statuses and a numeric daily limit. |
| **Conversion cap (flow)** | Daily conversion cap for the current flow. | `<`, `<=`, `=`, `!=`, `>=`, `>` | Flow-only. Counts only rows attributed to the current flow. |

**Language** checks the browser's primary language from the HTTP `Accept-Language` header. YellowTDS takes the highest-priority language, lowercases it, and keeps the first two characters. Use two-letter [ISO 639-1 language codes](https://en.wikipedia.org/wiki/List_of_ISO_639_language_codes): `en`, `it`, `ru`, `de`, `fr`, `es`, `pt`, `tr`, and so on. Region subtags are not stored: `en-US` and `en-GB` are matched as `en`.

**Country** checks the visitor country by IP and uses two-letter uppercase [ISO 3166-1 alpha-2 country codes](https://en.wikipedia.org/wiki/ISO_3166-1_alpha-2): `US`, `IT`, `RU`, `DE`, `BR`.

**Device** checks the device type returned by the bundled DeviceDetector library. Accepted values are:

`desktop`, `smartphone`, `tablet`, `feature phone`, `console`, `tv`, `car browser`, `smart display`, `camera`, `portable media player`, `phablet`, `smart speaker`, `wearable`, `peripheral`.

The filter also supports the convenience alias `mobile`: it means phone traffic and expands to `smartphone`, `feature phone`, and `phablet`. A `feature phone` is a basic phone with a browser; a `phablet` is a large smartphone between a phone and a tablet. Tablets are not included in `mobile`; add `tablet` separately when needed. For example, `mobile,tablet` matches phones and tablets, while `mobile` matches phones only.

The `other` alias groups the remaining rare device types: `console`, `tv`, `car browser`, `smart display`, `camera`, `portable media player`, `smart speaker`, `wearable`, and `peripheral`. `other` does not include `desktop`, `smartphone`, `feature phone`, `phablet`, or `tablet`.

The **Bot** filter uses DeviceDetector's server-side User-Agent classification and accepts **Yes** or **No**. It runs before browser checks and does not replace the separate **JS Checks** stage. When a Safe Flow rule blocks a bot, Blocked clicks keeps reason `bot` and the complete original User-Agent.

Every flow also has two separate daily conversion rules:

- **Conversion cap (campaign)** counts all accepted history rows for the selected statuses across the campaign.
- **Conversion cap (flow)** counts only rows attributed to the current flow.

Choose one of `<`, `<=`, `=`, `!=`, `>=`, or `>`, one or more campaign statuses, and a numeric value. Counts include accepted paid-repeat or upsell rows. A day is bounded by the campaign timezone and always uses conversion-row time, independent of the statistics attribution setting. When a flow no longer matches its cap rule, YellowTDS evaluates the next flow and then the mandatory Default flow of the **Traffic Back** system campaign.

![Conversion cap filter](../assets/screenshots/conversion-cap-filter.png)

## Paths and steps

An offer flow rotates **paths** — explicit named funnels. Each path consists of any number of steps, and a step inside a path is one concrete action without variants:

- local page from folder (with its load mode and own MVT)
- external redirect (last step only)

HTTP response as a path step is available only in the system Traffic Back campaign (its Default path returns code 200 on a fresh install). Offer funnels do not need response codes: blocking lives in Safe Flows.

In the paths list every path has a name link (opens the path editor), and on the right a weight (for weighted), an active toggle, and duplicate/delete buttons. A path switched off disappears from the flows tree in the left menu but stays in the paths list with its toggle in the Off position; switching it back on returns it to the tree in its previous place. Duplicating copies the whole funnel — the main workflow for testing "same funnel, different landing". **Add Path** opens a name popup: the path is created only after confirming, and steps are added later via **Add Step**. The path editor header keeps only the name. Paths and steps are reordered by dragging the handle on the left; when the handle is focused, `↑` and `↓` keys work too. A terminal step (redirect) stays locked in the last position.

Steps are added and edited through a popup: **Add Step** opens a modal with the action and its value (a folder with load mode and MVT, or a redirect URL with its type), and the pencil button on a step row opens the same popup prefilled. While the last step of a path is a redirect, **Add Step** is disabled, and the redirect option is unavailable when editing a non-last step: a terminal action can only be the last step.

Rotation applies to whole paths: a click receives one path and walks it to the end. For Thompson Sampling the **Optimize for** field offers every status from the Conversions catalog, including custom ones: optimization counts conversions by the selected status name. The **Path Win Probability** block shows each active path's estimated win probability together with the volumes it was computed from (impressions and conversions): paths with no stats are also listed, while paths switched off do not take part in rotation and are not shown in the block. Until total impressions reach 10, the block shows **Not enough data yet** instead of probabilities. Steps are not shown in the left menu — only paths are; the step chain is edited on the path page.

![Path editor: step chain with edit buttons](../assets/screenshots/campaign-path-editor.png)

![Add step popup: action, folder, load mode and MVT](../assets/screenshots/campaign-step-popup.png)

When upgrading from the old model, steps with variants are automatically expanded into explicit paths: the cartesian product of variants, with weights multiplied and normalized to 100%. Click history is attached to the new path names; combinations beyond the limit of 64 paths per flow are dropped with a log entry.

## Passing parameters to funnel steps

YellowTDS does not forward the incoming link's query parameters to funnel pages automatically. To pass labels to the offer, add macros directly to the terminal step's **Redirect URL**:

```
https://offer.tld/lander?utm_source={c.utm_source}&utm_campaign={c.utm_campaign}&cid={clickid}
```

Substitution rules:

- A macro must occupy the **entire value** of a query parameter: `?src={c.utm_source}` works, `?src=fb_{c.utm_source}` does not.
- Macros in the path (`/lander/{clickid}/`) or inside string values are not substituted.
- If a macro value is not found, the macro stays in the URL as is — check the parameter name spelling.

Available macros:

| Macro | Value |
|---|---|
| `{c.name}` | Visitor query parameter `name`, e.g. `{c.utm_source}`, `{c.sub1}` |
| `{clickid}` | Click ID |
| `{userid}` | Visitor ID (empty when the uniqueness method does not create a userid) |
| `{domain}`, `{time}` | TDS domain and click unix time |
| `{ip}`, `{country}`, `{lang}`, `{os}`, `{osver}`, `{client}`, `{clientver}`, `{device}`, `{brand}`, `{model}`, `{isp}`, `{ua}` | Visitor parameters |
| `{hash:macro}` | MD5 of another macro's value, e.g. `{hash:c.sub1}` |
| `{random:min-max}` | Random number from the range |

Visitor parameters are stored with the click in every integration mode (direct, JS Connect, PHP Connect) and are visible in the params column in Clicks. The `cpc` parameter from the link is recorded as the click cost and is not included in params.

Landing HTML supports the `{clickid}`, `{userid}`, and `{px}` macros. White pages and Safe Flow redirect URLs are served without macro processing.

## Landing MVT

Every local-page step has an **MVT** section. The Copy button beside each Test name copies its placeholder, such as `#TEST1#`; put it into the landing HTML and add text or HTML Values to the Test. YellowTDS selects one Value independently and uniformly for every active TEST and performs a trusted string replacement. The same placeholder may occur more than once in the HTML.

TEST numbers follow creation order. Values use A, B … Z, AA, and subsequent codes. A saved Value is read-only: archive it and append another Value when the content must change. Archived TESTs and Values stay in the configuration with their original number or code, so numbering never rolls back.

![MVT settings for a folder entry](../assets/screenshots/campaign-settings-mvt.png)

One `clickid + step` always keeps the same landing and MVT inside the selected path. A new click first reuses the path saved in the current PHP session. When **Save user path** is enabled, the existing `saved_paths` cookie provides a five-day fallback. Direct Load refreshes and Back navigation read the assignment already recorded for the reached step instead of selecting again.

Only active TESTs and Values participate in new assignments. A previously assigned archived Value continues to render for an existing click, session, or Sticky path while MVT remains enabled. When MVT is disabled, YellowTDS does not replace placeholders and does not scan or repair the landing HTML.
