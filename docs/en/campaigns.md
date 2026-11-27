# Campaigns

## What a Campaign Is

A campaign is the top-level configuration unit. It contains:

- domains
- Safe Page settings
- black settings
- scripts
- postbacks
- statistics

## Main Actions

From the dashboard you can:

- create a campaign
- duplicate a campaign
- open campaign statistics by clicking the campaign name
- open the editor through **Actions → Settings**
- delete a campaign

Renaming is available inside the campaign editor: click the pencil icon to the right of the campaign name at the top of the sidebar. A standard prompt asks for the new name. The system **Traffic Back** campaign cannot be renamed or deleted.

## Traffic Back System Campaign

**Traffic Back** (`id=0`) is always present on the dashboard and handles requests for which no suitable campaign or flow is found. It has no **Domains**, **Safe Page**, or **Integration** sections. Its other flows work like regular campaign flows, while the final **Default** flow is mandatory: it is a filterless catch-all that cannot be deleted or moved away from the last position. On a fresh installation, **Default** returns HTTP 200.

Traffic Back supports statistics, custom reports, conversions, and postbacks like any other campaign. Its clicks appear in the **Allowed** click log with `click_type=black`; there is no separate Trafficback view.

During an upgrade, the legacy Trafficback URL and existing clicks are migrated to the system campaign, saved Trafficback columns are moved to **Allowed**, and the previous timezone becomes the campaign timezone. The separate global table and Trafficback URL setting are no longer used.
