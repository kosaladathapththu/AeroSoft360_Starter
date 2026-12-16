# AeroSoft360 — existing cPanel installation update

Target: https://erp.supuncompanies.com
Account: /home/camymarket

## Master and piece barcode details (16 December 2026)

This release keeps and registers the earlier 218 master labels and seven 9346 colour labels alongside the 3,618 newer labels. The supplied-label status therefore shows **3,843**. After extracting into `/home/camymarket`, open `/barcode`, confirm the administrator password and click **Register all supplied barcodes** if needed. Existing saved identities are preserved; no stock is added by registration.

The ERP scan field accepts bare article numbers such as `9346` and `2306`, earlier printed master values, old piece barcodes, new variant values and the ladies/gents labels. A master scan shows the article overview, recorded sizes/colours/groups, valid catalogue combinations and actual stock balances. A piece scan highlights its matching size/colour. Catalogue pack quantities are never presented as inventory. Article-total stock is shown once with an explanation that per-size/colour counts are not recorded. Size-only or colour-only stock rows show their actual scope. No prices or production costs appear in these details. Scan errors now appear beside the scan input.

## 16 December 2026: register supplied labels and show ERP scan details

Extract this update into `/home/camymarket`, preserving `.env`, storage and the database. Then open `/barcode` or `/barcodes`, sign in as administrator and confirm the current administrator password. The page displays a registration count out of **3,618**. Click **Register all supplied barcodes** if setup is incomplete. This is an explicit administrator action applying ONLY the reviewed variant registry and gender-label setup/import; ordinary page loads, scans and generation never install tables. Existing saved values and stock quantities remain unchanged. Repeated registration is safe; mismatched existing identities are not overwritten.

The 3,618 values include the 3,613 variant labels and these five exact printed gender labels:

| Barcode | Article | Gender |
|---|---|---|
| AS26L9346 | 9346 | ladies |
| AS26G9346 | 9346 | gents |
| AS26L9347 | 9347 | ladies |
| AS26G9347 | 9347 | gents |
| AS26L1100 | 1100 | ladies |

Open **Scan a barcode — product details**, click its input and scan (or use the phone-camera button). The ERP shows article, size/colour when present, gender/group, type and total article stock. No price or cost is shown. Registration does not receive stock; use Inventory > Update Stock by Barcode to enter actual pieces. A registered gender label missing its inventory master can create that article when a receipt is explicitly saved. POS still requires a configured sale item and selling price.

For example, `AS26V0002078` identifies article 2501 / size 36 / BE. If barcode generation still reports Server Error after registration, inspect the latest dated Laravel log for that attempt; this release does not assume every server error has the same cause. The customer PO duplicate-number fix is included.

CLI alternative (only these two targeted files; do not run the historical queue):

```sh
cd /home/camymarket/aerosoft360
php artisan migrate --path=database/migrations/2026_12_15_000001_create_variant_label_barcodes.php --force
php artisan migrate --path=database/migrations/2026_12_16_000001_register_gender_label_barcodes.php --force
php artisan route:clear
php artisan config:clear
```

## Customer PO save feedback

Failed record saves now display their error beside the save button, including the Customer PO review screen. Field validation errors take priority over the generic API summary, and invalid order-step fields show a visible explanation. The four-colour scenario (one ten-piece set per colour at LKR 1,450 per piece) is verified in memory to create 40 pieces / LKR 58,000 without issuing stock. This feedback fix needs no additional migration. A particular hosted failure still requires its actual server response or log to diagnose; this package does not claim to resolve an unknown production database error.

## New variant labels: targeted update required

This package includes 3,613 new article-size-colour barcode identities (186 articles; 9346 has seven colours, sizes 40–44). Thirty-three articles without confirmed colours are deliberately deferred and can be generated later through `/barcodes`. Upload frontend and backend together, including `database/data/variant-barcode-register-2026-12-15.json`. Back up the live database, verify the existing barcode setup, then run ONLY this new additive migration for this batch from the private backend directory:

```sh
php artisan migrate --path=database/migrations/2026_12_15_000001_create_variant_label_barcodes.php --force
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

Do not run the full historical migration queue. Do not replace `.env`, runtime storage or business records. This targeted migration adds the new registry and print snapshots, retaining old printed identities and all existing stock quantities. New generation uses the new registry; stock receipts still update shared article totals. Verify a printed new label in scan lookup, stock receiving and POS (where master pricing is configured). This package has not been deployed automatically.

## 15 December 2026: mobile layout and phone barcode scanning

Shared mobile layouts now cover navigation, record search, form controls, tables, dialogs and POS. Inventory > Update Stock by Barcode and Sales > Point of Sale include Scan with phone camera. Open https://erp.supuncompanies.com on the phone and allow camera access; no phone pairing or separate scanner application is needed. This uses the ERP on the phone, rather than forwarding scans to a desktop browser. Camera scanning stops after one result and never changes stock by itself. Inventory additions use the shared article quantity; completed sales reduce stock through the existing invoice posting.

Upload the built public files and matching private backend application files together. Retain the live .env, database and runtime storage. This mobile/camera change requires no new migration. The earlier barcode registers and inventory tables must already be installed before barcode workflows can work; inspect missing prerequisites separately rather than running the historical migration queue. Keep camera access allowed for the same origin if a Permissions-Policy header is configured (camera=(self)); microphone access is not needed.

After upload and cache clearing, refresh the phone browser. Check the menu and search, a customer form, an inventory table, barcode receiving and POS. Scan an existing Code 128 label with the rear camera, verify the identified article, and enter pieces before saving. Test physical camera scanning on Android Chrome and iPhone Safari before operational use. No live deployment or physical phone verification is implied by preparing this package.

This ZIP updates the application files. Creating it does not deploy anything.

21 November update: Customer PO article entry uses compact controls and summary
rows. Open one article to edit its sizes and colours; Collapse all articles shows
the order list and totals together. Adding an article opens it for editing.
Collections To Be Paid now fits its columns into the workspace and uses labelled
rows on narrower screens. These layout changes require no migration or SQL import.
The full payment voucher Excel report described below is included.

20 November update: cancelled and revised payment vouchers now show LKR 0.00
as the payment amount in the list and printed voucher. The original amount is
labelled separately for history. This applies to previously cancelled vouchers
as well; do not cancel them again or change their stored amounts. Cancellation
asks whether to cancel and show zero, with a No option to keep the voucher.
Cancel and Delete draft have separate visible labels. Posted vouchers retain
their original journal and cancellation reversal; only eligible drafts can be
deleted. This display/confirmation update needs no new migration or SQL import.
After upload, clear caches as described below and hard-refresh the browser.

Payment Vouchers now includes a Full payment vouchers report button. It downloads
an Excel workbook with Summary, Vouchers and Payment lines sheets for all vouchers,
independent of page filters. Original, cancelled and net posted amounts are separate;
the workbook includes reasons, revision links, journal references and reversal checks.
This report requires no database migration or SQL import.

20 November validation: production build and all 16 frontend suites passed;
17 of 20 standalone backend suites passed, including payment vouchers and
cash flow. The full release check is not green: collection-payment fixtures
lack commission_category, customer-opening checks encounter a null commission
representative, and the dashboard article stock-pool assertion fails. These
areas require follow-up before treating this as a fully validated release.

19 November update: Payment Vouchers can be edited while draft and deleted with
a required reason. Editing a posted voucher reverses it on a chosen accounting
date and creates a linked replacement draft for review; posted records are never
deleted. A replacement draft stays linked in history and must be corrected by
editing it or by posting and cancelling it. Before using these controls, run the
one-time migration in step 3:

    php artisan migrate --path=database/migrations/2026_11_19_000001_create_payment_voucher_revisions.php --force

If an earlier attempt failed with MySQL's “index name is too long” error, upload
the corrected migration from this update and rerun the command. It detects the
partially created table and adds the shorter index without dropping data.

19 November update: users with purchase-order management access can add a material
from the New Purchase Order form. The material is saved to the catalog and selected
on the order; inventory is added only when goods are received. This update adds no
database migration and requires no SQL import.

General Ledger layout follow-up: the table fits the workspace without horizontal
scrolling, wraps descriptions/actions, and uses labelled cards on narrow screens.
No migration, SQL import or transaction cleanup is required. This ZIP does not
contain or execute the one-time journal cleanup command. Preserve all live data.

Latest follow-up: invoices show article and colour without size columns; matching
article/colour/rate rows are combined for display only. Stock size records remain
unchanged. Full record lists replace Next/Previous pagination across the app.
Cash Flow includes an optional cash/bank account selector and correct treatment
of opening reversals. General Ledger offers permanent deletion of manual and
account-opening journals together with their linked reversal and lines. Deletion
requires a reason and confirmation, retains an audit snapshot, and is blocked in
closed periods. Source-generated invoice/payment journals are handled in their
source modules. Uploading this package does not delete any transaction.
These follow-up changes require no new migration or database import.

Latest 13 November update: customer/supplier/product ledger selection uses a
visible searchable list with empty-state feedback. Ledger movements show all
matching rows without Next/Previous pagination. The app and public login pages
include the copyright footer and linked Supun IT Solutions credit. PHP 8.5
database configuration avoids deprecated constants that corrupted login JSON.
Includes multi-line journals and journal reversal described below.
No new database migration or SQL import is required for these changes.

13 November: New Journal Entry supports multiple account rows with individual
debits, credits and optional memos. Add/remove lines and review live totals;
each line must have one positive debit or credit, and totals must balance.
This form update needs no migration or SQL import.

12 November journal reversal update: General Ledger now offers Reverse for
posted manual journals and account opening journals. Enter a posting date and
reason, then confirm. The original entry stays posted; a linked opposite entry
offsets it. Repeat requests return the existing reversal. Posted journals cannot
be deleted. Other system journals must be reversed through their source workflow.
No migration or SQL import is required for this journal reversal update.
After upload, run config:clear, route:clear and view:clear, then hard-refresh.
Uploading this package does not reverse JV-2611-0354 or change any balance.

Latest update (10 November): compact invoice entry; dashboard simplification;
transparent Y-mac logo in the top navigation; refined sidebar brand text;
article-level quotations using the original active article catalog, available
colours, customer contact details, fixed/quoted prices and line totals.
Quotation conversion retains article quantities, colours and quoted prices.
These latest changes require NO new database migration or SQL import.
After extraction, run config:clear and view:clear as the account owner, then
hard-refresh the browser. Preserve the live .env, APP_KEY and database.
This follow-up adds deletion for open quotations and fixes deletion of quotation-
originated sales orders. These changes require no database migration.
It contains the new Supun Group portal, four company logos, the separate Y-mac
login, upcoming pages for the other companies, and the current ERP code.
This release also includes the latest invoice layout, compact workflow links,
shared record pagination and customer-first collections with multi-invoice
allocations, commission selection and dated cheque clearance/return tracking.
Only Y-mac accepts the existing AeroSoft360 credentials. Other companies do
not yet have hosted ERP systems or login accounts through this portal.

## Update-only package: preserve live records

This package includes the latest inventory overview, Excel stock-count templates,
preview and count updates, article/item searches, and collection corrections and
receipt improvements. It also includes the redesigned Purchasing Overview, full-page
purchase entry forms and the complete Inventory Overview list without pagination.
It contains application code and compiled website assets only.
Local test customers, stock counts, payments and other checking records are not included.
No database dump, seeders, uploaded workbook or local environment is packaged.
The inventory feature requires no new migration. The specific collection migrations
below are needed only if not already installed; Laravel skips recorded migrations.
Do not run database seeders, migrate:fresh, or import a local SQL/database file.
Your existing live business records and passwords remain in the hosted database.

## 1. Back up before replacing files

Download a fresh database backup from the live system. In cPanel, back up the
two existing folders below as well. Keep backups outside public directories.
Keep the current private `.env` and APP_KEY unchanged.

    /home/camymarket/aerosoft360
    /home/camymarket/erp.supuncompanies.com

## 2. Upload and extract

Upload this ZIP into `/home/camymarket`, then extract into `/home/camymarket`.
Choose overwrite for the matching application files. The ZIP already has
the two directory names directly inside it:

    aerosoft360/                 private backend application code
    erp.supuncompanies.com/      public built website, assets and brands

Do not extract into `public_html`, into either existing application folder,
or into the Camy website. Do not delete or replace whole live directories.
Use the account owner and normal permissions (typically files 0644 and
directories 0755); preserve the private environment file's restrictions.

This update deliberately excludes `.env`, environment templates, database
SQL files, bootstrap cache contents and the entire runtime storage folder.
It preserves the live users, passwords, customer records, balances, uploads,
sessions and application key. Uploading code does not update database data.
Do not import SQL, reset the database, seed data or regenerate APP_KEY.
Earlier collection updates require the migration in step 3 only if it has not already run. It adds collection
history tables and account 1120 (Cheques in Hand), without rewriting invoices
or earlier receipts. Stop and resolve any account-code conflict reported by it.

## 3. Apply pending migrations only, then clear cached configuration

Laravel skips migration files already recorded as complete. Apply the voucher
revision migration before using posted-voucher corrections. The earlier commands
below are only for an installation that has not yet received the preceding
collection and catalogue updates.

In cPanel Terminal, use the PHP binary matching the ERP domain:

    cd /home/camymarket/aerosoft360
    /opt/cpanel/ea-php82/root/usr/bin/php artisan config:clear
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_19_000001_create_payment_voucher_revisions.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_06_000001_create_customer_collections.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_09_000001_group_cheques_under_current_assets.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_09_000002_add_card_collection_charges.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_09_000003_make_collection_collector_optional.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_09_000004_add_collection_corrections.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --path=database/migrations/2026_11_10_000001_reconcile_verified_article_catalog.php --force
    /opt/cpanel/ea-php82/root/usr/bin/php artisan route:clear
    /opt/cpanel/ea-php82/root/usr/bin/php artisan view:clear

The commands above assume the ERP still uses PHP 8.2 as previously configured.
If MultiPHP Manager shows a different version, use its corresponding binary.
If PHP OPcache continues serving old backend code, reload the ERP's PHP-FPM
pool through the server administrator. Do not restart unrelated applications.

## Current article and inventory changes

The catalogue migration uses the verified Production Pricing sheet from pricing
 aerosoft (1).xlsx: 195 distinct article codes, with size rows grouped by code.
It corrects names/categories in place and removes unused Uncategorized records
and the placeholder category. Referenced legacy records are archived instead
of deleting their transaction or stock history. It does not change prices,
quantities, invoice balances, receipts or login accounts. It is tracked by Laravel
and will not run again after successful installation.

Inventory Item now displays the article code only. Excel stock templates contain
Article code, Category and Stock, one row per active article. Upload automatically
previews changes; an explicit confirmation and reason are required to update stock.
A downloaded template or preview does not update inventory.

## 4. Verify the update

1. Open https://erp.supuncompanies.com in a private browser window, or sign
   out of the ERP first. Existing signed-in sessions still open the ERP.
2. The home page should show Y-mac, Supun Traders, Fuji Industries and Camy
   Smart with their logos. Check on a phone too.
3. Y-mac should open its separate login page. Sign in with an existing account
   and verify the dashboard and customer balances.
4. Each other company should show “Hosting is upcoming” with no password form.
5. In Collections, open Record collection. Choose a customer, enter the amount,
   tick invoices and verify full/partial settlements before saving. Cheques use
   the Cheques & collections tab for dated clearance or a reasoned return.
   Pending cheques must not increase available cash. Test in staging first.
   Check invoice entry starts without a preselected article.
6. Check existing reports, downloads and the database backup function.
7. Open Inventory Overview: active articles should appear, including unassigned stock.
   Item should show the code only. Uncategorized entries should be absent.
   The temporary stock-fill button must be gone. Edit stock opens an inline page.
   In Bulk Inventory Import, download an Excel template and inspect its Instructions
   sheet. Download and preview do not change balances. Apply only verified real counts.
   Raw material count changes require an open accounting period and post journals.
8. In Payment Vouchers, confirm drafts can be edited and deleted with a reason.
   Posted voucher edits must reverse the original on the selected adjustment date
   and create a linked replacement draft; review and post it to complete the correction.
9. Use Ctrl+F5 if the browser displays the previous page. Keep old hashed
   assets temporarily so already open browser sessions continue to work.

If checks fail, restore the previous application files from your backup.
Do not restore or overwrite the business database for a presentation-only
rollback. Keep the live environment and storage intact.

The existing Laravel 9 backend remains outside vendor security support.
This update does not upgrade the framework or certify the whole installation
as security-audited. A supported-framework upgrade remains separate work.
