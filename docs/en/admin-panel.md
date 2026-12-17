# Admin Panel

## Main Pages

- `admin/index.php` — campaigns dashboard
- `admin/campsettings.php` — campaign settings
- `admin/statistics.php` — statistics tables
- `admin/clicks.php` — click logs
- `admin/database.php` — statistics cleanup and SQLite maintenance

## Main Capabilities

- manage campaigns
- refresh table data with the refresh button, without reloading the page
- configure traffic logic
- inspect statistics
- inspect click data
- manage folders and files
- scroll the campaign list within the available dashboard height
- view free disk space and the SQLite database, cache, and log sizes in the action bar above the table
- reset active filters with the funnel button, which appears only while filters are applied

![Campaign dashboard](../assets/screenshots/admin-dashboard-campaigns.png)

Every action-bar button shares the same height, and the buttons on the right (refresh, reset filters, columns, export) are icon-only with a tooltip.

The status indicators adapt to the window width: a wide screen shows labels and values, a narrower one keeps icons and values only, and narrow screens collapse them into a **System** button with a dropdown. That button shows the free disk space and a coloured dot for the worst metric.

The **DB** size includes the main SQLite file and its WAL/SHM sidecar files. Click the indicator to open database maintenance. **Cache** covers the complete configured cache directory, including uploaded landing and safe pages. Values are recalculated at most once per minute so large directories do not slow down the Dashboard. Free disk space is highlighted in yellow below 15% and red below 5%.

The **Settings** button opens [system settings](system-settings.md), plugin controls, and update actions. The **Logs** status item opens the [server log viewer](testing-and-diagnostics.md#server-logs). The line under the Yellow TDS title in the header shows the YellowTDS version and the GeoBases date; clicking it opens **Settings → Updates**.

The header shows the selected date range next to a calendar icon; hovering over it reveals the reporting timezone. The calendar opens on the month of the range's last date and highlights the interval. Scrolling the mouse wheel over the calendar moves between months. The arrow-icon button in the calendar header resets the range to today and is hidden while today is selected.

## Mobile Layout

The admin panel adapts to phones: the action bar wraps into two rows, the status indicators collapse into a dropdown, and campaign table columns that do not fit are moved into an expandable part of the row. The **+** button to the left of a campaign name reveals cards with the remaining metrics.

![Dashboard on a phone](../assets/screenshots/admin-dashboard-mobile.png)

On narrow screens the column selector modal stacks the column list and the filters. The statistics and click pages use the same action bar: buttons stay icon-only and the filter controls wrap onto their own rows.

## Delete Clicks

The **DB** page lists each campaign with click and blocked-record counts for the header date range and for all stored data. **Traffic Back** appears as a regular campaign; there is no separate **GLOBAL** row or special cleanup mode.

One or several rows can be selected, and **Select all** includes Traffic Back. Cleanup removes clicks, status and payout snapshots, conversion history, associated funnel steps with their event data, plus matching blocked records. Campaign settings, `common`, files, cache, and server logs remain untouched.

YellowTDS recounts the selection and warns about recent traffic before starting. No automatic backup is created: type `DELETE` to confirm the irreversible operation. Records are removed in batches of 1,000 clicks. Closing the page stops between batches, and reopening it offers to resume. Clicks received after the cleanup starts are not added to that operation.

After deletion, YellowTDS automatically checkpoints and runs `VACUUM`, then reports the database size before and after. VACUUM can block statistics writes, so run maintenance during a low-traffic window. If disk space is insufficient or compaction is interrupted, deletion remains complete and **Retry compaction** retries VACUUM only. **Compact database** runs compaction without deleting statistics.

![Database maintenance](../assets/screenshots/database-maintenance.png)

## File Management

The **Add Existing** action opens a searchable checkbox list, so several safe-page or landing folders can be added at once. Selections persist while filtering. In long lists only the folder area scrolls, while search and the **Cancel** / **Add selected** buttons remain available.

Selected folder names are displayed as fixed identifiers and do not receive mouse or Tab focus. Redirect, CURL, and HTTP-code fields remain editable.
