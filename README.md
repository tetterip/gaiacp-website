# gaiacp.digital

The website of [GaiaCP](https://github.com/tetterip/GaiaCP), the open source billing and provisioning panel for small
hosting businesses: **https://gaiacp.digital** (English) and **https://gaiacp.digital/el/** (Greek).

Plain static files, no build step: edit the HTML, push to `main`, and Plesk Git deploys it. The one exception is
`stats/`, GaiaCP's anonymous usage statistics, which needs PHP (8.1+, with pdo_sqlite) on the domain.

```
index.html          English page
el/index.html       Greek page (same layout; keep both in step)
404.html
assets/style.css    the only stylesheet (light only, colours from the panel's Gaia theme)
assets/site.js      screenshot tabs; star count and latest release from the GitHub API (cached an hour)
assets/img/         logos, screenshots (.webp, light + dark), social.png for link previews
.htaccess           HTTPS, no www, security headers, caching (Apache)
robots.txt, sitemap.xml
stats/index.html    usage statistics page (el/stats/index.html in Greek), drawn by assets/stats.js
stats/ping.php      receives an install's weekly numbers (POST JSON from `gaiacp:usage-statistics`)
stats/summary.php   the public totals as JSON (worked out at most once an hour)
stats/lib.php       shared: checks what is sent, the SQLite file, the totals
```

## Usage statistics

GaiaCP installs whose admin agreed send, once a week, a random ID, versions, language, country, currency, the bundled
plugins that are on and counts as ranges (`App\Support\UsageStatistics` in the GaiaCP repository). `ping.php` keeps the
latest numbers per ID in an SQLite file **outside** the site's folder: `GAIACP_STATS_DIR`, or `gaiacp-stats` next to it
(on Plesk `/var/www/vhosts/gaiacp.digital/gaiacp-stats`, created on the first ping). No IP address is stored; to keep
them out of the web server's own logs too, turn off the access log for the domain (Plesk → Logs → Log settings) or
exclude `/stats/ping.php` from it. An install silent for 90 days is deleted; one counts as active when it sent in the
last 30. On the page, a value shared by fewer than five installs is counted under Other.

Try it locally: `php -S localhost:8000`, then
`curl -X POST localhost:8000/stats/ping.php -d @example.json` with the JSON from `php artisan gaiacp:usage-statistics --dry-run`.

## Screenshots

Taken from the demo data (`php artisan db:seed --class=DemoSeeder` on a fresh SQLite) at 1440×900 and 390×844, scale 2,
then saved as WebP 1600 px wide (phone 780 px), in the panel's light theme. The site is light only.

## Preview

```
php -S localhost:8000      # or: python3 -m http.server
```

## Licence

GPL-3.0-or-later, like GaiaCP.
