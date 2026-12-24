# Installation on Plesk shared hosting

This guide installs EDRMS-Continuum on a sub-domain such as `edrms.example.org`, on a Plesk hosting plan with PHP 8.2+ and MySQL. No SSH access is required.

## 1. Prepare the sub-domain

1. **Websites & Domains › Add Subdomain**: name `edrms`, keep the proposed document root.
2. **PHP**: choose PHP 8.2 or later.
3. **SSL/TLS Certificates › Let's Encrypt**: secure the sub-domain, and keep the *301 redirect from HTTP to HTTPS*.

## 2. Create the database

**Databases › Add Database**

- Database name: e.g. `edrms`
- Related site: the sub-domain
- Create a database user and a strong password; note the three values (name, user, password).

The application needs less than 50 MB of database space: files are stored on disk, not in the database.

## 3. Deploy the code

**Option A — Laravel Toolkit (recommended when the Plesk menu shows "Laravel").**
Install a Laravel application on the sub-domain from the Git repository `https://github.com/mkadmi-prog/edrms-continuum.git`, branch `main`. The toolkit runs `composer install`, points the document root to `public/` and lets you run Artisan commands from the interface.

**Option B — Git and PHP Composer tools.**
1. **Git**: add the repository `https://github.com/mkadmi-prog/edrms-continuum.git` and deploy it into the sub-domain folder.
2. **PHP Composer**: run *Install* (production, without dev dependencies).
3. **Hosting Settings**: change the document root to `edrms.example.org/public`.

## 4. Configure `.env`

In **Files**, copy `.env.example` to `.env` and set at least:

```
APP_URL=https://edrms.example.org
DB_DATABASE=...      # from step 2
DB_USERNAME=...
DB_PASSWORD=...
EDRMS_ADMIN_NAME="Your name"
EDRMS_ADMIN_EMAIL=you@example.org
EDRMS_ADMIN_PASSWORD=a-long-password
EDRMS_DEMO=true      # false for an installation that must never be reset
```

Never commit `.env`: it holds the passwords and is excluded from Git.

## 5. Initialise

Run these Artisan commands (Laravel Toolkit › Artisan, or a one-off scheduled task, or SSH):

```
php artisan key:generate --force
php artisan migrate --force --seed
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Then sign in with the administrator account of step 4.

## 6. Scheduled tasks

Add **one** scheduled task (Plesk › Scheduled Tasks), every minute:

```
cd /var/www/vhosts/example.org/edrms.example.org && php artisan schedule:run
```

It runs the nightly verification of the audit trail (02:30), the weekly fixity check of every file (Sunday 02:45) and, when demonstration mode is on, the nightly reset of the demonstration (03:15).

## 7. Updating

Pull the new version (Git › Deploy, or Laravel Toolkit › Pull), then run:

```
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

`config:cache` must be run again after every update: the cached configuration
does not contain the settings of the new version until it is rebuilt.

### From 0.3 to 0.4 (mail register and approval circuits)

1. Pull the new version (Deployment › Deploy).
2. `php artisan migrate --force` (adds the mail and workflow tables).
3. Demonstration installation: `php artisan edrms:demo-reset --force` (adds the Director General account, letters and circuits).
4. `php artisan config:cache`

### From 0.1 to 0.2 (retention schedule and disposition)

1. Pull the new version.
2. `php artisan migrate --force` (adds the levels, retention, hold and disposition tables; existing data is kept).
3. Demonstration installation: `php artisan edrms:demo-reset --force` rebuilds the demo with the NRAA scheme.
   Real installation: `php artisan edrms:import-nraa` loads the common scheme and retention schedule of the NRAA.
4. `php artisan config:cache`
5. Optionally enable the scheduled task (section 6): it recomputes the retention dates every night.

### From 0.4 to 0.5 (nominative list, PDF conversion, intermediate storage)

1. Laravel Toolkit › Deployment › **Deploy**.
2. Artisan: `migrate --force` (adds the name of the document and the transfer to intermediate storage).
3. Artisan: `edrms:demo-reset --force` if the site runs the demonstration (to load the new examples).
4. Artisan: `config:cache`, then Ctrl+F5 in the browser.

### From 0.5 to 0.6 (classification assistant)

1. Laravel Toolkit › Deployment › **Deploy**.
2. Artisan: `migrate --force` (adds one table; existing data is kept).
3. Artisan: `config:cache`, then `route:cache`, then `view:cache`.

Nothing to install, no key and no outside connection. Do not run `demo-reset`: it is not needed.
For an experiment, switch off *Demonstration mode* and *learn from the decisions of archivists* in Settings.

The PDF conversion of images uses the GD extension of PHP, enabled by default on Plesk.

## Useful commands

| Command | Purpose |
| --- | --- |
| `php artisan edrms:verify-audit` | Verify the SHA-256 chain of the audit trail |
| `php artisan edrms:fixity` | Recompute the SHA-256 of every stored file |
| `php artisan edrms:import-nraa` | Load or update the NRAA (Oman) common classification scheme and retention schedule (`--scheme-only` without the schedule) |
| `php artisan edrms:retention-refresh` | Recompute the retention dates of every folder |
| `php artisan edrms:demo-reset --force` | Erase everything and reload the demonstration (only when `EDRMS_DEMO=true`) |
| `php artisan test` | Run the automated tests (development installation) |

## Backups

Plesk **Backup Manager** can save the database and the files (`storage/app/records`) daily. Keep at least one copy outside the server.
