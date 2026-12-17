# Shared Hosting Installation

Installing YellowTDS on ordinary shared hosting has not changed: select a domain, upload the files, and open the admin panel in a browser.

## Hosting requirements

Admin links and redirects preserve the installation subdirectory and configured admin directory name. Internal navigation uses an origin-relative path, such as `/tds/private-panel/login.php`. Behind an HTTPS proxy, the PHP backend port is not appended to public URLs; a nonstandard public port must be present in Host or explicitly forwarded by the proxy.

- PHP 8.2 or newer (PHP 8.2 stops receiving fixes on 31 Dec 2026 — prefer 8.3+ for new installations; the VPS installer installs 8.5);
- the PHP `sqlite3` extension;
- permission for PHP to write inside the YellowTDS directory;
- HTTPS for the selected domain or subdomain.

The `curl`, `mbstring`, `xml`, `zip`, and `maxminddb` extensions are recommended but are not required for a basic installation.

## Installation

1. Download and extract the latest release ZIP:

   ```text
   https://github.com/dvygolov/YellowTDS/releases/latest
   ```

   The asset is named `yellowtds-<version>.zip`, for example `yellowtds-03.12.26.1.zip`. Releases are built automatically whenever `code/` changes; each release description lists the changes since the previous release. The `multipleconfigs` branch ZIP also works — it contains the same distribution in the `code/` directory.

2. Upload the contents of the `yellowtds-<version>/` folder to the website directory. It is the complete distribution.
3. Enable PHP 8.2+, SQLite, and HTTPS in the hosting control panel.
4. Open the admin panel and finish the configuration:

   ```text
   https://example.com/admin/
   ```

YellowTDS can be placed at the website root or in a subdirectory. For a subdirectory installation, include it in the admin URL, for example `https://example.com/tds/admin/`.

## Updating GeoBases

GeoIP databases are not included in the ZIP. After the first login, open **Settings → Updates** and click **Update GeoBases**: the button downloads `country.mmdb` and `asn.mmdb` into `bases/` and records the update date.

To keep the bases fresh automatically, add a daily cron job in your hosting panel:

```text
php /path/to/site/cron/refresh_geo_bases.php
```

Check the hosting panel for the PHP path and command format. The script updates the bases only while **Auto-update daily** is on in **Settings → Updates**. On a VPS, `install.sh` creates this cron job.

## Security note

The admin panel opens directly and does not require `.htaccess`. Before sending production traffic, however, the web server must block direct access to the SQLite database, settings, and logs. Direct Load also requires its service URLs to be routed to `index.php`.

Apache and LiteSpeed use `.htaccess` for these rules; nginx uses equivalent site configuration. If the host already routes missing URLs to `index.php`, Direct Load works without any additional action. If no such rule exists and the configuration cannot be changed, Direct Load is unavailable; use Base Load instead.

This is web-server protection, not a separate YellowTDS installation step. Ready-to-use examples are available under [Required Web-Server Rules](hosting-panels.md#required-web-server-rules).
