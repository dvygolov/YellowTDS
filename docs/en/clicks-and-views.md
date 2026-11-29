# Clicks and Views

## Supported Views

`admin/clicks.php` supports:

- Allowed
- Blocked
- Leads

Clicks from the **Traffic Back** system campaign appear under **Allowed** with `click_type=black`, just like regular campaign clicks. There is no separate Trafficback view.

For Safe clicks, the **Blocked** view shows **Flow** (the Safe Flow or `JS Bot Detection`), **Variant** (the selected folder, URL, or HTTP code), and **Reason**. The summary **Safe clicks** metric is described under [Statistics](statistics.md#safe-clicks).

![Allowed clicks view](../assets/screenshots/clicks-allowed-view.png)

![Blocked clicks view](../assets/screenshots/clicks-blocked-view.png)
