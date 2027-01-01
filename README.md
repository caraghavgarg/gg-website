# ggassociates.in – website theme and plugin

The WordPress theme and plugin for the Garg Garg & Associates group website.

- `gg-theme/` – the GG Theme (design, header, menu bars, page layouts).
- `gg-site/` – the GG Site plugin (services, team, due dates, Acts & Rules hub, calculators, enquiry and careers forms, GST Registration Drafter, one-click setup, updater).
- `dist/` – ready-to-install zips and `versions.json`. The website checks `dist/versions.json` and shows a normal WordPress update when a version here is newer than the installed one.

## Acts and Rules (`gg-site/includes/law*.php`)

Bare Acts and Rules are stored in the website's database and shown at `/law/…`, under each head's
"Act & Rules" block. Refreshed daily at 2:50 PM India time and by **Acts & Rules → Sync now** in the
dashboard. Sources: CBIC (GST), Income Tax Department, India Code. A government link is replaced only once
the website holds that Act.
The Income Tax site refuses the hosting server, so `office-law-sync/` (run on the office PC) sends the
Income-tax Acts and Rules. Make its key on the Acts & Rules page. Add a hosting cron job that calls `wp-cron.php` every 5 minutes so the time is kept.

## Releasing a change

1. Edit files in `gg-site/` or `gg-theme/`.
2. Raise the version: `GGS_VER` and the `Version:` header in `gg-site/gg-site.php`, or `Version:` in `gg-theme/style.css`.
3. Run `./build.sh` and commit everything, including `dist/`.
4. On the website: Dashboard → Updates → Check again → update.

If the repository is made private, add a read-only GitHub access key in Settings → GG Site → Updates on the website.
