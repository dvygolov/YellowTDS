# Statistics

## Main Capabilities

Campaign statistics let you:

- create multiple saved tables
- configure columns
- configure group by
- save filters
- save order by
- configure MVT grouping
- export tables to XLSX

Sortable column headers are clickable. When the column is wide enough, the sort direction arrow sits to the right of the title; when space is tight, it moves above the title at the top edge of the header so narrow headers do not lose space to the icon.

![Statistics table example](../assets/screenshots/statistics-table-overview.png)

![Statistics table editor modal](../assets/screenshots/statistics-table-editor-modal.png)

The table editor follows the configuration workflow: **Group By** first, then **Columns**, then **Filters**.

When the editor opens, selected dimensions and columns are listed at the top of **Group By** and **Columns**, in the order they appear in the report; the remaining available fields follow below. While you work, rows stay where they are: checking and unchecking does not reorder anything, and only dragging changes the order. A new column added with **+ Status**, **+ Formula**, or **+ Event** appears after the selected ones.

After **Save**, the page switches straight to the saved table — the new one or the one you just edited — so the result is visible without picking it manually in the **Table** list.

## Filters

The **Filters** section of the editor adds field — operator — value rules joined with **AND** or **OR**. Operators: `=`, `!=`, `in`, `not in` (comma-separated values), `contains`, `not contains`, `is null`, `is not null`. `contains` and `not contains` match a single case-insensitive substring; `%` and `_` are treated literally.

The fields depend on where the editor is opened:

- **campaign statistics table** — Country, Lang, OS, OS version, Brand, Model, Device, ISP, Client, Client version, Referer, Flow, Step, Landing, Path, Status and Param (any click parameter, **+ Param** button);
- **global statistics view** — the same fields plus Campaign;
- **dashboard campaign list** — visitor fields, Referer, Flow, Step, Path and Status.

**Step** and **Landing** are the steps a click reached: a click that passed through `landing-a` matches `Landing = landing-a`. Safe clicks have no funnel steps, so these filters leave them out.

A missing Status, Path or Param is shown as the `unknown` group. `is null` selects this group, `is not null` excludes it, while `!=` and `not in` never select it. `contains` also never selects empty values, while `not contains` includes them because an empty value has no matching substring. Safe clicks store no referer, so `Referer is not null` leaves them out as well.

## Refreshing data

The refresh button in the action bar reloads the table data in the background without reloading the page: the selected table (or view in global statistics) and the header date range stay as they are. The icon spins while the request runs.

The first table render uses the same path: the page requests its data first and builds the table afterwards. Refreshes and normal loads therefore return data the same way. Data endpoints:

- `admin/campaignsdata.php` — dashboard campaign list;
- `admin/statisticsdata.php` — campaign statistics tables;
- `admin/statsdata.php` — a global statistics view across campaigns.

## Global statistics across campaigns

The **Statistics** button on the [Dashboard](admin-panel.md#dashboard) opens a separate all-campaign statistics page (`admin/stats.php`). It does not replace the campaign table on the dashboard: the dashboard remains the campaign list with row actions, while **Statistics** is for analytical views.

The page provides:

- **+ View** — create a saved view; the view list sits next to the button;
- **editor** — the same editor as campaign tables: metrics, up to three dimensions, filters, and sorting;
- **XLSX** — export the current view with its row hierarchy;
- **refresh** — reload the view data without reloading the page;
- **Delete** — remove the view.

Differences from campaign statistics:

- **Group By** adds a **Campaign** dimension, which can be combined with Date, Country, and other dimensions;
- **MVT** is unavailable because MVT placements belong to a specific campaign;
- the status and event metric catalog is the union of every campaign's settings, so a column configured in one campaign is available in the global report;
- there is no built-in base view: until a view is created, the page shows an empty state.

Only campaigns with data for the selected period appear in the table; campaigns without traffic remain visible on the dashboard. The date range and timezone come from the header and common statistics settings. Status filtering, as in campaign statistics, uses the latest status. Sharing a view into campaigns is not supported because a view is global by definition.

![Global statistics across campaigns](../assets/screenshots/statistics-global-view.png)

![Global view editor with the Campaign dimension](../assets/screenshots/statistics-global-view-editor.png)

## Safe clicks

**Clicks** counts visitors who entered an offer funnel. **Safe clicks** counts Blocked records: visitors routed to Safe Flows or rejected by JS Bot Detection. Both metrics can be used in the same report.

Safe clicks supports the same groupings and filters as the rest of summary statistics. For example, select **Safe clicks** under Columns and **Country** under Group By for a country breakdown, **Flow** to compare Safe Flows with `JS Bot Detection`, or **Landing** to break down selected safe variants.

The **Blocked** view exposes **Flow**, **Variant**, and **Reason**: the Safe Flow name, selected folder/URL/HTTP code, and rejection reason.


## MVT Grouping

Open the table editor with the columns icon. In **Group By**, choose **+ MVT**, then select a `Flow / Step / Landing` placement.

- **All combinations** — the exact assignment across all TESTs, such as `ACB`;
- turn it off to select individual TESTs. Their checked rows can be dragged into the nesting order: TEST1 followed by TEST2 makes `A → A/B/C` branches, and a third selected TEST adds the next level below each branch.

After **OK**, MVT appears as a compact editable **MVT** item in the ordinary **Group By** list and can be moved with the other dimensions. Hover or focus its information icon to see the selected `Flow / Step / Landing` placement and TEST mode; use the pencil to edit it or the trash icon to remove it. The chosen placement scopes the report, so redundant **Flow**, **Step**, and **Landing** dimensions are disabled. Remove the MVT item to restore them.

![MVT grouping in statistics](../assets/screenshots/statistics-mvt-grouping.png)

Combination labels use no separators. A missing TEST number is shown as a dash: TEST1=A, TEST2=C, TEST4=B is displayed as `AC-B`. Sorting and aggregation use the structured JSON assignment rather than parsing this short label.

MVT grouping is always scoped to its campaign, flow, step, and landing, so identically numbered TESTs from different placements cannot mix. A click is counted when it reaches the step. A conversion is attributed to the MVT assignment of every step reached by its recorded conversion step. No separate impression or pageview rows are created.

## Referer Grouping

The **Group By** list includes a **Referer** dimension — the full source URL stored for each click. Use it to see where traffic comes from: each referer forms its own group and can be combined with Date, Country, and other dimensions. Clicks without a referer (direct visits and sources that hide it) fall into the `unknown` group. Clicks recorded before the update carry no referer and also appear as `unknown`.

![Statistics grouped by Referer](../assets/screenshots/statistics-referer-grouping.png)

**Filters** offers the **Referer** field with the same values. To leave `unknown` out of the report, add the rule `Referer is not null`; `Referer is null`, `=`, `in` and `contains` select specific sources or fragments. `Referer not contains facebook` excludes sources containing that substring but keeps `unknown`.

![Statistics filter by Referer](../assets/screenshots/statistics-referer-filter.png)

## Path Grouping

The **Group By** list includes a **Path** dimension — the name of the path selected inside a flow. It shows how much traffic went into each path. Combine **Flow → Path** to tell paths with the same name in different flows apart.

Safe Flow clicks and rows without a stored path fall into the `unknown` group. **Path** grouping does not split traffic by funnel step; use **Step** and **Landing** for that.

![Statistics grouped by Path](../assets/screenshots/statistics-path-grouping.png)

## Custom Metrics

Custom formula columns can use:

- base metrics
- derived metrics

The former built-in Approval, Approval without trash, App, App(t), and related sales CR presets are not special metrics. Build the required business ratio as a formula instead. For example:

- `App`: `purchase/conversion*100`
- `App(t)`: `purchase/(conversion-trash)*100`

Division by zero produces `0`.

## Event Columns

Events enabled in campaign [Events settings](events.md) are added with **+ Event** in the table editor. Choose the metric and calculation in a separate dialog; configured Event columns remain in the main list while the full set of options stays out of the way. Event data is reported in the ordinary statistics table; use the **Flow → Step → Landing** grouping hierarchy to compare the landing pages that produced the samples.

When adding an event column, choose one calculation:

- **Count** — number of recorded samples
- **Average** — arithmetic mean of the recorded values
- **P75** — 75th percentile
- **Min** — smallest recorded value
- **Max** — largest recorded value

**Count** is the default for scroll, visible-time, and custom events. **P75** is the default for LCP, INP, CLS, TTFB, and FCP performance measurements. Sum is deliberately unavailable because adding elapsed times or browser measurements does not produce a meaningful result.

P75 uses the nearest-rank method: sort the available values from smallest to largest and take the value at position `ceil(0.75 × N)`, counting positions from one. Missing measurements are excluded. A group without values displays `0` for Count and `—` for Average, P75, Min, and Max.

## Conversion Attribution

**Settings → General → Conversion attribution** selects one mode for every statistics table:

- **Click time** attributes conversions and all revenue rows to the original click date.
- **Conversion time** attributes initial conversions and revenue to the time of each accepted conversion row.

The **Conversions** base metric counts only the first accepted status for a clickid. Later status changes and paid repeats remain in conversion history but do not increase this metric. The campaign timezone shown in **Misc** controls date grouping. The timezone selector in the page header edits that same campaign value.

## Status Columns

Use **+ Status** in the table editor to choose a campaign status and one calculation:

- **Current** — clickids whose latest accepted status equals the selected status.
- **Count** — every accepted history row with that status; a clickid may count more than once.
- **Unique clickids** — distinct clickids that have the status at least once.
- **Nth occurrence** — clickids whose selected occurrence of the status falls in the attribution period.

Each calculation has its own tooltip in the editor. Lead, Purchase, Reject, and Trash are ordinary **Current** presets. A formula can use a configured status-column token as well as the built-in metric tokens.

Filtering by **Status** always uses the latest status snapshot. Its value is free text, so a removed historical status can still be entered manually.

![Status column editor](../assets/screenshots/statistics-status-column.png)

## Unique Clicks

**Uniques** counts Campaign unique clicks. **Flow uniques** sums unique flow entries and is available without Group by Flow. **U/C**, **EPuC**, and **CPuC** use Campaign uniques. Legacy clicks are not backfilled, and legacy-only or mixed groups show `—`. See [Uniqueness Counting](uniqueness.md).
