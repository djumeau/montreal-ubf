# Deployment

How the live site is updated and kept running. Back to the [README](../README.md).

Production runs on shared cPanel hosting with no SSH access:

1. Push to GitHub, then in cPanel → **Git Version Control**, click **Update from Remote**.
2. `vendor/`, `public/build/` and `storage/app/` are not in Git, so upload them through File Manager when they change:
   - after `composer update`: run `composer install --no-dev --optimize-autoloader`, zip `vendor/`, then run `composer install` to restore dev tools locally;
   - after any CSS/JS or Blade class change: `npm run build`, then zip `public/build/`.
   - Zip with `tar -a -cf name.zip *` from **inside** the folder, and extract the zip **inside** the matching folder on the server.
3. Log in, then in the dashboard open **Maintenance** and click **Clear caches** (or visit `/clear-all`). If a new migration was deployed, back up the database, then click **Run migrations**.

## Maintenance routes

[routes/web.php](../routes/web.php) has a few helper routes that run Artisan over HTTP, since the server has no shell:

- **Dashboard → Maintenance** (`/maintenance`, Admin only): a **Clear caches** button (`optimize:clear`) and a **Run migrations** button (`config:clear` then `migrate --force`), which is disabled while every migration has run and lists the ones waiting when a new file is deployed. The migration status is shown below. Back up the database before running migrations. This replaces uncommenting `/run-migrations` for an ordinary deploy. The same page lists the site's features ([config/site-features.php](../config/site-features.php), names in `lang/*/dashboard/maintenance/features.php`), with a **Download (Word)** button. A live feature that handles personal data and went live after the Privacy Policy's date (`privacy_policy_updated` in the same file, also shown on the policy page) is flagged **Update needed**, with a badge on the sidebar's Maintenance link, until the policy and its date are updated or the feature gets a `privacy_reviewed` date. When a feature is built, add it to that file.
- `/clear-all`: always on, signed-in users only; clears caches (`optimize:clear`). Kept as a fallback when a dashboard page won't load after a deploy.
- `/migration-status`: always on, signed-in users only; lists migrations as Ran / Pending.
- `/optimize-images`: always on, Admin only; recompresses the images already on the site (`images:optimize`). It reports what it would do; with `?apply=1` it does the heaviest 15 (reload until none are left), keeping the originals in `storage/app/private/image-backups`, to delete once the images are checked.
- `/run-migrations`, `/run-seeders`, `/fresh-migrations`, `/reset-migrations`, `/repair-storage` and the seeder routes: in a commented-out block. Uncomment only for the one deploy that needs them, then comment them out again. **`/run-seeders`, `/fresh-migrations` and `/reset-migrations` wipe live data**, and some of these routes don't require sign-in. The event seeder only loaded the first events when the site was set up; running it again would replace every event.
- `/run-analytics-close-month` and `/run-geoip-update`: in the same commented-out block, signed-in users only; a fallback for the two scheduled analytics tasks if the cron job isn't running.

## Scheduled tasks (cron)

[routes/console.php](../routes/console.php) schedules two analytics tasks (Montreal time):

- `analytics:close-month`, daily at 00:30: summarizes each finished month, then deletes its detailed rows. It catches up by itself on missed days or months.
- `analytics:update-geoip`, Wednesdays at 03:00: downloads the latest MaxMind GeoLite2 City and ASN databases, each only when MaxMind has a newer one.

They need one cron job in cPanel → **Cron Jobs**, with **Common Settings → Once Per Fifteen Minutes** (`*/15 * * * *`; a single number in Minute, e.g. `5`, would run it only once an hour and miss the task times). Command:

```
cd /home/ACCOUNT/SITE-FOLDER && /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

- `/home/ACCOUNT/SITE-FOLDER`: the folder holding `artisan` (the home directory is shown in cPanel's **General Information** panel).
- `/opt/alt/php84/usr/bin/php`: the server runs CloudLinux, so cron jobs need its command-line PHP. `/usr/local/bin/ea-php84` and `/opt/cpanel/ea-php84/...` don't exist there, and the default `php` is a web (cgi-fcgi) build. Change `84` to follow the site's PHP version.
- The task times fall on a quarter hour, so a 15-minute cron always reaches them.

**Testing a change to the cron job**: temporarily send the output to a file instead of `/dev/null`, e.g. `>> /home/ACCOUNT/cron-test.log 2>&1`, set Minute to `*` (every minute), and read the file in File Manager. `No scheduled commands are ready to run.` means it works; "No such file or directory" means a wrong folder or PHP path. Then set Minute back to `*/15`, restore `/dev/null` and delete the file.

**Checking it later**: the output isn't kept, but `storage/logs/laravel.log` gets an `Analytics: close-month` line each night at 00:30, and `Analytics: GeoLite2 database updated` when a newer database was installed, with its edition (City or ASN); a `.sha256` file appears next to each `.mmdb` in `storage/app/geoip/` after its first update.
