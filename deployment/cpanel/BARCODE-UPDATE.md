# AeroSoft360 barcode update — existing cPanel installation

Prepared for the existing `https://erp.supuncompanies.com` installation under
`/home/camymarket`, using the repository's previous cPanel layout.
This ZIP is an application update, not a database replacement.

## 1. Back up the live installation

Download a fresh database backup from the live ERP. Back up both existing folders:

```
/home/camymarket/aerosoft360
/home/camymarket/erp.supuncompanies.com
```

Keep the existing private `.env`, `APP_KEY`, database, users/passwords, runtime
storage and uploads. The ZIP excludes these. No local business records are included.
Do not import local SQL, run seeders, use `migrate:fresh`, generate a new APP_KEY,
or replace the live database. Do not change DNS or the existing document root.

## 2. Upload and extract

In the existing cPanel File Manager, upload the ZIP to `/home/camymarket` and
extract it **into `/home/camymarket`**. Enable Show Hidden Files. Allow overwrite
of matching application files. The archive contains these folders directly:

```
aerosoft360/                 private Laravel application
erp.supuncompanies.com/      public website, assets, .htaccess and index.php
START-HERE.md                these instructions
PACKAGE-MANIFEST.json        file hashes
```

Do not extract into `public_html`, the Camy website, or inside either ERP folder.
Do not delete existing directories. Preserve old hashed assets for open sessions.
The ERP domain's document root remains `/home/camymarket/erp.supuncompanies.com`.
The backend must remain outside the public document root.

## 3. Apply only the barcode migrations below

Use cPanel Terminal as the account owner. The previous hosting configuration used
PHP 8.2. Confirm the ERP domain's version in MultiPHP Manager; if different, use
its matching `/opt/cpanel/ea-phpXX/root/usr/bin/php` binary in every command below.

```sh
cd /home/camymarket/aerosoft360
/opt/cpanel/ea-php82/root/usr/bin/php artisan down
/opt/cpanel/ea-php82/root/usr/bin/php artisan config:clear
/opt/cpanel/ea-php82/root/usr/bin/php artisan route:clear
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate:status
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_12_03_000001_create_barcode_management.php --force
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_12_03_000002_add_barcode_variant_audience.php --force
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_12_03_000003_add_barcode_optional_prices.php --force
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_12_04_000001_create_permanent_article_barcodes.php --force
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_12_04_000002_create_permanent_article_colour_barcodes.php --force
/opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_12_04_000003_add_9346_beige_black_barcode.php --force
/opt/cpanel/ea-php82/root/usr/bin/php artisan view:clear
/opt/cpanel/ea-php82/root/usr/bin/php artisan up
```

Run commands in order and stop if any fails. Resolve the error before reopening
the application. Do not run a general `artisan migrate`: older pending migrations
include stock-changing/catalogue cleanup actions unrelated to this update.
Laravel skips these migrations if already recorded as complete. The permanent
article migration requires `database/data/article-barcode-register-2026-12-04.json`
from the same package. It imports the exact identities printed in the 218-label
article PDF. Do not recreate or replace this register. For registered articles,
regeneration must return the saved article barcode; existing variant barcodes are
preserved separately. Uploading the older 3 December ZIP does not install this
new permanent register; use the next package containing the JSON and migration.
The 9346 colour migration also requires `database/data/article-colour-barcode-register-9346.json`.
Its six colour codes match the separate boxed PDF and preserve all earlier barcode values.
The additional Beige/Black migration requires `database/data/article-colour-barcode-register-9346-beige-black.json` and appends the seventh colour without changing the first six.

These are additive schema migrations. They preserve existing master prices,
stock quantities, financial records and users. The third migration retains a
historical nullable label-price field for compatibility, but the current barcode
screen, scan API, previews and print/PDF labels never expose prices.
If the hosted database already has barcode data in another system/table, reconcile
it before issuing new barcodes; do not replace existing values automatically.

`artisan down` protects backend requests during setup. The static frontend can
still load but API calls will be unavailable until `artisan up`. If PHP OPcache
keeps old code, ask the hosting administrator to reload only the ERP PHP-FPM pool.
No Composer/npm command is needed on the host: locked PHP dependencies and
production frontend assets are included.

## 4. Open and check

Open **https://erp.supuncompanies.com/barcode** and use Ctrl+F5.

1. Sign in with the existing administrator account and confirm its password.
2. The standalone screen must have no ERP sidebar and no price field or toggle.
3. Search/type the article, type, colour and size. Boys/girls is optional.
4. New articles/combinations require Add new values before Generate.
5. Generate a real product label, then scan its barcode in Scan a barcode.
   It must show article/name, type, colour, size and optional group, with no price.
6. Check Print and Download PDF. Barcode text must be below the bars, without overlap.
7. Re-generate the same combination and confirm the barcode stays unchanged.
8. Confirm the existing ERP login, article pricing, inventory and reports still work.

New article sizes without a known master price are marked unpriced; configure
their selling prices through the existing ERP master before selling them. The
barcode screen does not change existing prices or stock.

## Rollback

Restore the previous application files if needed. Preserve `.env`, APP_KEY,
storage and the additive barcode tables/columns. Do not run migration rollback
against issued barcode records. Never overwrite the live database with a local
copy. The package has not been uploaded or deployed automatically.

## Verification results and known limits

The production build, all 17 frontend suites and the dedicated barcode integration
suite passed. The complete release runner passed 19 of 22 backend suites. Three
existing checks also fail when run with the unchanged baseline classes:

- `verify_collection_payment.php`: its fixture lacks `commission_category`.
- `verify_customer_openings.php`: null representative passed to commission policy.
- `verify_dashboard.php`: article-total stock-pool precedence assertion.

These failures were not introduced by the barcode update and were not patched as
part of this package. The full ERP release gate is therefore not green. Verify
these existing workflows on staging before live rollout. Physical printer/scanner
verification and installation on the actual host have not been performed here.
