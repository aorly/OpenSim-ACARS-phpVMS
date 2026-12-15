![ACARS for phpVMS](docs/previews/banner.png)

# OpenSim ACARS for phpVMS

[Join OpenSim on Discord](https://discord.gg/gE32mte4E) for phpVMS integration help, testing and bug reports.

Preview based on the admin template with sample data. Your phpVMS theme may look different.

![Server overview with integrations and recent client contact](docs/previews/module.png)

The phpVMS server module for OpenSim ACARS. It provides authenticated dispatch and flight tracking endpoints, detailed telemetry storage, a flight-rule manager, desktop branding, scenery synchronization and airline integrations.

The desktop client is maintained in [OpenSim-Acars](https://github.com/aorly/OpenSim-Acars).

## Status

This repository contains the module extracted from the airline installation on 11 December 2026, including the branding manager and reorganized admin navigation. The standalone module is now named `OpenSimAcarsServer`. Its PHP namespace is `Modules\OpenSimAcarsServer`. The Suite module `OpenSimAcars` is separate and uses the same flight endpoints.

The initial extraction has been syntax checked. Installation on a clean upstream phpVMS instance still needs verification. Some features use airline-specific phpVMS customizations and the optional AiracManager integration.

## Contents

- `modules/OpenSimAcarsServer` contains controllers, services, migrations, rule templates and Blade views.
- `public/jetsgo/css/acars-rule-manager.css` styles the rule manager.
- `public/jetsgo/js/acars-rule-manager.js` powers rule editing and validation.

## Requirements

- A working phpVMS 7 installation with its Laravel dependencies and module support.
- PHP 8.1 or later for readonly properties, plus the PHP extensions required by your phpVMS release. Use the higher minimum required by that release.
- MySQL/MariaDB and writable Laravel storage.
- An OpenSim ACARS client compatible with the module's API.

The module uses phpVMS models, enum values, authentication middleware and `PirepService`. Its views use the host's `admin.app` and pilot `app` layouts. Validate these contracts before deploying to another airline.

## Upgrading from JetsGoAcars

This folder change is a manual upgrade. Test it on a copy of the airline first.

1. Finish active flights and any pending updates. Back up the entire installation, database and storage. Save the original module status file and signed release metadata.
2. Enter maintenance mode, pause scheduled jobs and disable the old module. Move its folder outside the application's modules directory. Do not copy the new package into the old folder. Keep the Suite's OpenSimAcars module disabled.
3. Follow the installation steps below. Replace only the old module entry in modules_statuses.json if managing it manually. Update custom PHP imports to Modules\OpenSimAcarsServer and rebuild Composer autoload files if using an optimized classmap.
4. Keep existing database tables, migration history, configuration keys, storage, route names and public assets. API URLs stay unchanged. Existing admin bookmarks redirect to `/admin/opensim-acars-server`. Never roll back migrations for a folder rename.
5. Verify the admin page and test a flight before resuming jobs and reopening the site. For managed updates use a new matching signed package and manifest. Old manifests refer to the old folder and cannot be reused.

## Installation

1. Back up the website, database and Laravel storage. Test installation in staging.
2. Copy the contents of `modules/` and `public/` into the corresponding directories in your phpVMS application. Keep the directory name `OpenSimAcarsServer`.
3. Enable `OpenSimAcarsServer` through your installation's module-management mechanism. Preserve other entries in `modules_statuses.json` if managing that file directly.
4. Run these commands from the phpVMS application root with the site's PHP executable.

```sh
php artisan migrate --path=modules/OpenSimAcarsServer/Database/Migrations --force
php artisan optimize:clear
```

5. Sign in as an administrator and visit `/admin/opensim-acars-server`. Review the flight-rule library and intended scoring policy before enabling rules.
6. Connect the desktop client using the website URL and a pilot API key. Verify dispatch, recording and report submission using a test pilot.

The admin page also provides an installation action for module tables. Migrations contain destructive rollback methods, so restore a verified backup when recovering an installation with flight history.

## Administration

The admin page has four sections.

- **Flight rules** manages conditions, flight phases, timing, severity and score adjustments, with export and policy recovery tools.
- **Branding** controls the app name, airline name, logo and emblem background. Compatible desktop clients load these when connecting. Existing released clients may need an update.
- **Discord** configures live-board and event-feed delivery.
- **Scenery** shows counts of pilots and airports synchronized.

Branding is stored in `storage/app/jetsgo-acars/branding.json`. Back up this file alongside database settings and recorded telemetry. Uploaded logos are embedded in that file. Application-source updates should preserve storage.

## Configuration and integrations

Defaults and environment-variable names are in `modules/OpenSimAcarsServer/Config/config.php`.

| Integration | Configuration |
| --- | --- |
| Discord | `JGO_ACARS_DISCORD_BOT_TOKEN`, channel IDs and delivery mode. Configure the token in the host environment and channel settings in administration. |
| Desktop downloads | `JGO_ACARS_GITHUB_REPO` identifies the desktop release repository. |
| Navigraph | `NAVIGRAPH_CLIENT_ID` and `NAVIGRAPH_CLIENT_SECRET`, with the callback configured for the host's `/acars/navigraph/callback` route. |
| AIRAC | Optional AiracManager services and the `JGO_ACARS_AIRAC_*` settings. Supply data you are authorized to use. |
| Basemap | `JGO_ACARS_BASEMAP_VERSION`, `JGO_ACARS_PMTILES_URL` and `JGO_ACARS_PMTILES_SHA256`. |

AIRAC packages, simulator scenery, pilot reports, tokens and production settings are deployment data and must stay outside this repository.

## API

The default prefix is `/api/v1/acars`. Requests use the host's `api.auth` middleware and pilot credentials.

| Area | Routes |
| --- | --- |
| Client configuration | `GET /bootstrap`, `GET /rules` |
| Dispatch | `GET /dispatch/active` |
| Recording | `POST /flights/start`, `POST /flights/{pirep_id}/position`, `POST /flights/{pirep_id}/finish`, `POST /flights/{pirep_id}/cancel` |
| Scenery | `GET /stand`, `GET /pilot/scenery`, `POST /pilot/scenery` |
| Navigation | `GET /airac/manifest`, `GET /airac/pack`, `GET /airac/clearance` |

Admin mutations require the authenticated admin role and web CSRF protection.

## Development and updates

Use this repository for module changes. Deploy the module and its two public assets together, clear Laravel caches and smoke-test administration, bootstrap, dispatch and report submission. Preserve API compatibility with already-installed desktop clients.

Source checks can be run without a full host.

```sh
find modules -name '*.php' -print0 | xargs -0 -n1 php -l
node --check public/jetsgo/js/acars-rule-manager.js
```

Blade compilation, database migrations, permissions and flight lifecycle behavior need a working phpVMS test host. PHP syntax checking alone does not verify those behaviors.

## Distribution

This repository is public. Redistribution licensing has not been selected. Third-party services, trademarks and navigation datasets retain their respective terms.

## Management and updates

The Overview, Recordings and Updates sections provide client contact receipts, report inspection and signed module updates.

- Client versions come from the client request header. They are reported information.
- Submission receipts begin when this module version is installed. Each report shows its latest attempt, including accepted retries.
- The diagnostic viewer reads one recording on request, checks storage, and reports phase sample counts, available measurements and recording limits.
- The scheduler runs `acars:check-updates` every six hours. The existing phpVMS `schedule:run` cron must be healthy. The Updates page shows the timestamp of the last actual check.
- Administrators explicitly install stable releases. The initial installer supports PHP 8.1+, phpVMS 7 and Laravel 10, with OpenSSL and ZIP extensions.
- Package signatures, archive checksums, file hashes, local modifications, migration hashes, permissions and active/paused flights are checked before replacement.
- The installer backs up affected files, blocks concurrent module requests during installation, clears Laravel caches and records the result. Its checks verify files, PHP/Blade parsing and cache refresh. Verify a pilot connection after deployment.
- Releases changing database migrations, removing tracked files or changing the signing key require a manual upgrade.
- An interrupted replacement leaves maintenance active until recovery. Use the admin recovery action or `php artisan acars:restore-update`. If Laravel cannot boot, see `scripts/recover-update.php` and its usage message.
- Back up `storage/app/jetsgo-acars/management`. It contains update history, backups and client/submission receipts.

### First installation from a release

Download both `acars-module.zip` and `acars-release.json` from the same GitHub release. Deploy the ZIP into the phpVMS root and place the signed JSON at `modules/OpenSimAcarsServer/release.json`. This is the baseline the updater uses to detect local modifications. Install migrations as described above.

### Creating a signed release

Update the module version in `module.json`, run checks, then supply the private PEM key using `ACARS_MODULE_SIGNING_KEY` and run `php scripts/package-release.php`. The output is a verified ZIP and signed release manifest in `dist/`. Attach both files to a stable GitHub release tagged `vX.Y.Z`. Publish only after review. The signing key must stay outside the repository and server; the public verification key ships in `Config/update-public.pub`.

The package script declares no database changes. The installer independently compares migration files with the installed baseline and refuses changes regardless of that declaration.

Run updater regression checks with the Laravel dependencies from a test host:

```sh
php tests/updater.php /path/to/phpvms/vendor/autoload.php
```

## Scenery integration

The private scenery library supports default phpVMS Blade pages and an optional React adapter. See the [GitHub Wiki guide and Blade example](https://github.com/aorly/OpenSim-ACARS-phpVMS/wiki/Scenery-integration-and-Blade-example) and [delivery roadmap](https://github.com/aorly/OpenSim-ACARS-phpVMS/wiki/Pilot-scenery-delivery-to-the-frontend). Geometry delivery remains planned.
