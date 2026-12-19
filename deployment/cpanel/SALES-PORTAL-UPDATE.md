# AeroSoft360: salesperson login and phone portal update

Prepared for the existing https://erp.supuncompanies.com installation.
Account home: `/home/camymarket`.

This is an application update ZIP, not a database backup or a new installation.
It includes the built website, matching backend, Composer dependencies, catalogue
register JSON files and migration files. It excludes live credentials, `.env`,
uploaded files, database records, runtime storage and cached configuration.
Building this ZIP does not deploy it or create salesperson accounts.

## 1. Back up the existing installation

Save a database backup and copies of the existing ERP application/public files.
Keep the live `.env`, APP_KEY and storage unchanged. Use a short maintenance
window so old browser sessions do not submit transactions during the upload.
Do not extract this update into `/home/camymarket/public_html` or another website.

## 2. Upload and extract

In cPanel File Manager, enable **Show Hidden Files**. Upload the ZIP into
`/home/camymarket`, then extract there, merging these two folders:

| ZIP folder | Hosting destination |
| --- | --- |
| `aerosoft360/` | `/home/camymarket/aerosoft360/` (private backend) |
| `erp.supuncompanies.com/` | `/home/camymarket/erp.supuncompanies.com/` (public website) |

Overwrite the matching application files in both folders. Preserve existing
`.env`, `storage/`, `bootstrap/cache/` and older hashed frontend assets. The
archive does not contain replacements for the private runtime/configuration
files. Do not delete the existing folders before extracting. The domain document
root must remain `/home/camymarket/erp.supuncompanies.com`.

## 3. Apply only the salesperson permission cleanup

Use cPanel Terminal with the PHP binary matching the ERP domain. If `php` is
different from that domain's PHP, substitute the matching cPanel PHP executable.

```sh
cd /home/camymarket/aerosoft360
php hosting-check.php
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan migrate:status
```

Check that the existing installation already has
`2026_10_19_000024_link_users_to_sales_representatives` recorded as run, and that
the active ERP has the `users.sales_rep_id` link and the existing customer PO and
article/size pricing tables. If that prerequisite is missing, stop and have the
installer review its targeted installation first. Do not run the historical
migration queue to resolve missing prerequisites.

After backup and prerequisite verification, apply only this new migration:

```sh
php artisan migrate --path=database/migrations/2026_12_19_000001_restrict_salesperson_access.php --force
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

This removes broad ERP permissions from the Salesperson role. It leaves other
roles, prices, stock, customers, accounts and transaction records intact. The
backend also enforces the portal restriction even if legacy role permissions
remain. No seed, full migration, database import or stock initialization is
needed for this feature. Other bundled historical migrations and barcode data
are not instructions to install or reimport them.

If the server still serves old PHP code, ask the hosting administrator to reload
the ERP domain's PHP process/OPcache through the hosting controls.

## 4. Create one login per salesperson

1. Sign in as Administrator.
2. Open **Administration > Access Control > Users > Add user**.
3. Enter their name, unique email and a private password of at least 8 characters.
4. Select role **Salesperson**, enable the account and save. No separate
   salesperson registration or manual linking is required. The internal identity
   for PO ownership is created automatically. Existing accounts retain their
   original identities and PO history when edited.
5. Give that person their credentials privately and the HTTPS website address.

Do not grant Accounting or Administrator roles to a salesperson. The company
must register customers before salespeople can select them on a PO.

## 5. Verify on a phone before use

Refresh the website after uploading. On the existing company selection screen,
open **Y-mac** and sign in with the salesperson account. Verify:

- The dedicated portal has **Create PO**, **Price list** and **My POs**.
- Article search, size/colour selection and selling prices work at phone width.
- PO creation follows **Customer > Items > Review**, with collapsible article rows,
  **Complete set** and **Customize sizes & colours**. Complete sets use original
  pack quantities for every selected colour; custom sizes use per-colour pieces.
  Check both methods and their piece/value totals before operational use.
- No production costs, accounting screens or stock management are available.
- Add quantities, select a registered customer, review the total and submit a
  clearly identified test PO approved by the company.
- The new PO appears in that person's **My POs** and the administrator's existing
  **Sales > Customer POs** queue, awaiting company processing.
- Another salesperson cannot see that PO. Signing out prevents further access.
- In the company's **Customer POs**, verify the source, submitter and submission
  time. New portal requests show **Pending acceptance**, with **Accept PO** and
  **Reject PO** beside the decision. Rejection requires a reason. The salesperson
  sees the decision and reason in **My POs**. Acceptance does not create an order;
  use **Create sales order** afterwards. Pending/rejected requests cannot be
  converted or invoiced directly. Editing a decided draft requires acceptance
  again. Source and decisions are kept in existing audit logs; no additional
  migration is needed for this workflow. Earlier records without a source audit
  are labelled as unrecorded rather than attributed to a guessed submitter.
- **View PO** is shown in the first column under every PO number, so details can
  be opened without scrolling to the Actions column. Viewing a PO does not accept
  or reject it or change its contents.
- An administrator can still open the existing ERP and process POs normally.

Submitted POs use the logged-in salesperson and current catalogue selling prices.
They remain drafts pending company acceptance and processing. Submitting a PO does not invoice,
receive payment or change inventory. Salespeople cannot edit/delete/convert POs.

Local checks passed for account registration/login/logout, API restrictions,
price enforcement, own-order history, frontend tests and the production build.
Hosted integration, real-phone layout and operational verification are still
required; this ZIP has not been uploaded automatically.

If installation fails, restore application files from backup while preserving
the live environment, storage and database. Do not restore broad Salesperson
permissions as part of a rollback. Remove the uploaded ZIP from the server after
successful extraction and verification.
