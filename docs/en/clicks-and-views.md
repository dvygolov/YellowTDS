# Clicks and Views

## Supported Views

`admin/clicks.php` supports:

- Allowed
- Blocked
- Leads

Clicks from the **Traffic Back** system campaign appear under **Allowed** with `click_type=black`, just like regular campaign clicks. There is no separate Trafficback view.

For Safe clicks, the **Blocked** view shows **Flow** (the Safe Flow or `JS Bot Detection`), **Variant** (the selected folder, URL, or HTTP code), and **Reason**. The summary **Safe clicks** metric is described under [Statistics](statistics.md#safe-clicks).

## Columns and filters

The columns button opens the column setup; filters (`=`, `!=`, `in`, `not in`, `contains`, `not contains`, `is null`, `is not null`) are saved there as well. `contains` and `not contains` match a case-insensitive substring. The filter fields depend on the view:

- **Allowed** and **Leads** — Country, Lang, OS, OS version, Brand, Model, Device, ISP, Client, Client version, IP, Referer, Flow, Step, Path, Status and Param;
- **Blocked** — visitor fields, IP, Flow, Variant, Reason and Param.

Safe clicks store no referer, so **Blocked** offers it neither as a column nor as a filter field. `Referer is null` and `is not null` select or exclude clicks without a referer — the same `unknown` group that the [statistics](statistics.md#referer-grouping) groupings show. `Referer contains facebook` keeps only clicks with that substring, while `not contains` excludes them but keeps clicks without a referer.

![Allowed clicks view](../assets/screenshots/clicks-allowed-view.png)

![Blocked clicks view](../assets/screenshots/clicks-blocked-view.png)
