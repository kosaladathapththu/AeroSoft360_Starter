# AeroSoft360

## Salesperson logins and phone ordering (19 December 2026)

Administrators can register each salesperson directly in **Administration > Access Control > Users > Add user** with a separate email and password and the **Salesperson** role. No separate salesperson registration or manual linking is required. The application creates the internal salesperson identity automatically when saving the login, so PO ownership remains compatible with the existing ERP. Existing accounts keep their original identity and PO history when edited. Accounts can be disabled or their passwords reset through the existing user management screen.

Signing in with this role opens the dedicated responsive sales portal on phones and desktops. It includes searchable articles and per-size selling prices, a customer PO form with size/colour selection, editable piece quantities, cash/credit terms, a total for review, and the salesperson's own PO history. Customers must already be registered by the company. Orders enter the existing company Customer POs queue as drafts for processing; submission does not invoice, collect payment or change inventory. PO history labels these drafts as awaiting company processing.

Salesperson PO creation follows the admin's **Customer > Items > Review** flow. Articles open as collapsible rows, with **Complete set** or **Customize sizes & colours**, original catalogue size packs, multiple colours, per-colour quantities and a running pieces/value total. Complete-set quantities apply to each selected colour; only colours available across every included size can be ordered as complete sets. Custom sizes use individual selling prices. Price overrides, inventory figures and customer accounting balances are not shown in this portal. Draft details stay intact when switching between its tabs.

**Customer POs** clearly identifies the submission source, submitting login and time. Salesperson portal requests show **Pending acceptance**, with **Accept PO** and **Reject PO** beside the decision. Company users with accounting management permission review the items and confirm the decision; rejecting requires a reason. The salesperson sees the decision, reason, reviewer and time in **My POs**. Acceptance enables the separate **Create sales order** action; pending/rejected requests are blocked from conversion and direct PO invoicing by the API. Editing an accepted/rejected draft reopens acceptance. Decisions and source snapshots use the existing audit log, so this addition needs no database migration. Earlier submissions are identified from their existing submission audit entries; records without provenance are explicitly labelled as unrecorded. Downloads include the source and acceptance information.

Salespeople cannot access costs, accounting, stock management, other ERP screens, another representative's orders, PO conversion, editing or deletion. The API enforces this restriction even when the old Salesperson role still has broad permissions. PO submission forces the logged-in representative and current catalogue selling prices, rejects unavailable articles/sizes/colours, and ignores supplied price overrides or opening balances. An audit entry identifies the submitting login.

Deploy the frontend and backend together. On an existing installation, apply only the targeted permission cleanup migration after reviewing the deployed schema:

```powershell
cd backend
php artisan migrate --path=database/migrations/2026_12_19_000001_restrict_salesperson_access.php
```

This removes ERP permissions from the Salesperson role only; the protected portal does not need those permissions. Existing installations must already have the earlier users-to-sales-representatives migration installed. Use the hosted HTTPS site on phones. Verification uses an isolated in-memory SQLite database, never the ERP database:

```powershell
php -d extension=pdo_sqlite backend/tests/verify_sales_portal.php
cd frontend
npm test
npm run build
```

### Master and piece barcode lookup

The scan screen preserves previous printed master and piece barcodes and accepts bare registered article numbers, even if an article has labels but has not yet been received into the inventory master. It shows the full recorded size/colour catalogue and actual inventory balance scopes. A piece scan identifies its size/colour and highlights that combination. Article totals and catalogue pack quantities are not fabricated into size/colour inventory. The explicit registration button now includes the prior 218 master labels and seven colour labels, for 3,843 supplied values overall, preserving existing values and quantities.

## Supplied barcode registration (16 December 2026)

The standalone `/barcode` and `/barcodes` screen now reports the installed supplied-label count out of 3,618. After password confirmation, an administrator can explicitly click Register all supplied barcodes. The protected, rate-limited action applies only the reviewed variant-label and gender-label setup/imports; normal requests never create registry tables. Repeating the import preserves identities and does not change stock, pricing or product masters. The gender registry keeps 9346 ladies/gents and 9347 ladies/gents distinct, and includes 1100 ladies, using the exact values printed in the supplied PDFs. The ERP scan card accepts readers, phone cameras or typed values and shows article, size, colour, gender/group, type and total article quantity, with no prices. Gender labels can be received through the same article-total inventory workflow. Hosting must receive this update before its registration button or new scan mappings are available.

## New article-size-colour barcode batch (15 December 2026)

`/barcodes` (also `/barcode`) now generates the new size/colour label identities when using the simplified screen. Every new label includes article, size and colour, without prices. The confirmed register is `backend/database/data/variant-barcode-register-2026-12-15.json`: 3,613 unique labels across 186 articles, including article 9346 with seven colours and sizes 40–44 (35 labels). The 33 articles lacking colour data were deferred by the user; their confirmed sizes are 40–44 and they can be added through the generator later with their actual colours. No colours are guessed.

The generator returns a registered new identity for repeated article/size/colour requests. New combinations can be saved with Add new values; missing articles require a type. Earlier article-only and colour-only label values are retained for historical compatibility and are not used in the new PDFs or the new simplified generation flow. Inventory scanning identifies the size/colour but stock additions still use the shared article total. Receiving a registered label for an article absent from inventory previews zero stock, then creates its inventory master only when the user saves the receipt. Sales require configured catalogue prices; no price is inferred from a barcode.

Local register installed. Hosting must receive the backend, frontend, JSON and the targeted additive migration `2026_12_15_000001_create_variant_label_barcodes.php` before these printed values work there. Never run the full historical migration queue to install this batch. The PDFs are under `output/pdf/AeroSoft-Article-Size-Colour-Barcodes-Confirmed-*` and `AeroSoft-9346-7-Colours-Sizes-40-44.pdf`. The deferred list is `output/pdf/AeroSoft-Variant-Barcode-Missing-Data.csv`.

## Mobile and phone camera

Use the hosted HTTPS ERP on the phone. The shared layout adapts navigation, search, forms, dialogs, tables and checkout to phone/tablet widths. Wide tables scroll horizontally within their cards. Inventory > Update Stock by Barcode and Sales > Point of Sale have **Scan with phone camera**, with rear-camera preference and permission/error guidance. The camera stops after one decoded barcode, when cancelled, or when the page is hidden. A scan only identifies an article or adds a POS basket item; stock updates still require saving or completing the sale. Desktop keyboard scanners remain supported. Phone camera access requires HTTPS and browser permission; the computer's 127.0.0.1 address is not a phone-accessible website.

## Receive inventory by barcode

For sales, open **Sales > Point of Sale** and focus **Scan barcode**. Each scan adds one piece to the basket; article-only labels offer matching catalogue sizes and colours. Change **Pieces** for a larger sale, select the customer, salesperson and payment account, and complete checkout. The existing invoice posting deducts inventory once, preserving the selected colour. Insufficient stock rejects the checkout. Scanner lookup alone never deducts stock. Verify with `php -d extension=pdo_sqlite backend/tests/verify_pos_barcode.php` (in-memory SQLite only).

Open **Inventory > Update Stock by Barcode** with a user who has `stock.manage`. Connect a USB or Bluetooth barcode reader in keyboard mode and configure Enter as its suffix. Click Scan barcode, scan an existing printed label or enter an existing article number, enter whole pieces, and click **Add pieces to stock**. Inventory is counted by article: the screen shows one total across sizes and colours, with no size selection. When saving, existing size/colour quantities are consolidated into the shared article balance with their sum preserved and movement history retained. The screen previews current and resulting quantities. A scan alone does not change stock; every saved addition creates a finished-goods stock movement and audit record. Retrying the same save cannot add the quantity twice.

Existing permanent article, article/colour and variant barcodes identify the article without changing their values. All barcode stock additions update the shared article total. Printed articles without an ERP inventory master must first be added in Pricing List. No database migration is needed for this feature.

Isolated verification: `php -d extension=pdo_sqlite backend/tests/verify_barcode_stock.php` (SQLite in memory only).

## Barcode Management

The seventh 9346 colour, Beige/Black, has the separate immutable entry `AC:9346:BGE-BLK` in `backend/database/data/article-colour-barcode-register-9346-beige-black.json`. Its additive import migration is `2026_12_04_000003_add_9346_beige_black_barcode.php`; its single-label PDF is `output/pdf/AeroSoft-9346-Beige-Black-Barcode.pdf`. It is installed locally and preserves the six earlier colour codes. Include both this migration and its JSON file in the next hosting update.

Article 9346 has six additional permanent colour-specific barcodes, separately registered in `backend/database/data/article-colour-barcode-register-9346.json`. The migration `2026_12_04_000002_create_permanent_article_colour_barcodes.php` imports Brown, Black, Brown/Tan, Black/Tan, Beige/Tan and Beige/Brown without changing any previous article or variant barcode. The user photo caption `Blake/Tan` is standardized to Black/Tan. No size, price or audience is inferred. The separate boxed PDF is `output/pdf/AeroSoft-9346-Colour-Barcodes.pdf`. The local ERP register is installed; production needs this migration and matching JSON in its next update. The generator requires selecting the registered colour for this article and returns the exact printed code, while scan details identify that colour.

The 4 December 2026 article-label batch has an immutable register at `backend/database/data/article-barcode-register-2026-12-04.json`, containing 218 unique article numbers from ARTICLES.xlsx. The matching additive migration `2026_12_04_000001_create_permanent_article_barcodes.php` imports these identities into `article_barcodes` without changing existing variant barcodes or the article master. The PDF at `output/pdf/AeroSoft-Article-Barcodes.pdf` uses exactly these values. Re-generation of registered article numbers returns the saved article barcode, independent of colour, size, price or later group inputs. Labels contain only AeroSoft, the article number, an available group, and Code 128 bars. Four articles with absent or conflicting group information have a blank group. A future hosting update must include this migration AND its JSON register; never recreate the printed identities from a different algorithm or overwrite them. The local ERP has been updated; production has not received this new register yet.

The `/barcode` client route is a standalone barcode generator with no ERP sidebar. Its main flow is **Type → Article → Colour → Size → optional Boys/Girls → Generate barcode**. Text fields offer searchable existing values and accept typed new ones. New articles and new size/colour combinations require checking **Add new values** before generation; new articles require a type and can include a name. All additions are saved transactionally to the original ERP master tables. The result provides print and PDF buttons; quantity and dimensions are under Print options. Product lookup is under Scan a barcode. Prices are absent from the form, scan responses, previews and printed/PDF labels, including requests from older clients. The ERP sidebar entry **Inventory > Barcode Management** opens this standalone screen.

Use the existing ERP administrator account, then confirm that account's current password to unlock management for 20 minutes. There is no separate or hardcoded barcode password. Existing logged-in users with `workspace.view` can scan products, including size, colour, category and audience classification. Scan responses never expose prices or production costs. Anonymous/public phone lookup is not enabled.

All records stay in the existing ERP database. The simplified flow reads the original articles and per-size colour availability, and automatically registers only the exact selected catalogue size and colour when generating. It never creates an article-wide size/colour Cartesian product or overwrites existing catalogue text. Optional boys/girls is stored on the selected variant and does not overwrite the article's classification. The additive registry links original pricing rows to unique article/size/colour variants and unique immutable barcode values. Costs and prices remain in the original pricing records. A slash is part of a combined colour such as `BLACK/TAN`; commas and semicolons separate available colours. Missing colours and conflicting pack prices are blocked rather than guessed. Barcode-linked source rows cannot be deleted, resized or have their linked colours removed through existing editors/imports; price edits remain supported. Catalogue administration and bulk/history services remain in the backend, without adding controls to the simplified generator.

### Setup and release checks

No production database migration is performed by the application or at request time. Before release, inspect the deployed schema and any existing barcode data, back up the database, and verify pending migrations. Do not run the entire historical migration queue blindly: an older migration changes stock quantities. Apply this new migration specifically to a reviewed existing installation:

```powershell
cd backend
php artisan migrate --path=database/migrations/2026_12_03_000001_create_barcode_management.php
php artisan migrate --path=database/migrations/2026_12_03_000002_add_barcode_variant_audience.php
php artisan migrate --path=database/migrations/2026_12_03_000003_add_barcode_optional_prices.php
```

The migrations create the normalized size/colour/variant/barcode and print-history tables, optional article/variant audience fields and an explicit availability flag for master selling prices. A historical nullable label-price field is retained for migration compatibility but is no longer used or exposed. Existing prices, stock and barcode values are preserved. New source rows inherit an unambiguous existing price for that size or are marked unpriced. Unpriced rows cannot be sold through POS or order pricing until their master price is configured. The first migration's `down()` intentionally refuses to delete permanent barcode records; application rollback retains the additive schema. Existing external barcode data must be reconciled before generating new values.

```powershell
php backend/tests/inspect_barcode_catalogue.php
php backend/tests/verify_barcodes.php
cd frontend
npm ci
npm test
npm run build
```

The inspection script is read-only and refuses remote hosts or non-local ERP configurations. The barcode integration tests use only in-memory SQLite and cover real API authentication/permissions, password confirmation, invalid combinations, permanent identities, uniqueness, source protection, atomic rollback, optional prices and print history. Frontend tests independently decode rendered Code 128 bars with ZXing. Also verify migration/locking behavior on MySQL/MariaDB and scan a physical print before production rollout.

Label dimensions are configurable; no printer model is required. The simplified generator defaults to 80 × 35 mm, with selling price omitted. Wider labels may be required for long barcode values: the renderer rejects labels that would squeeze barcode bars or quiet zones. Use the printer's actual-size setting. Keyboard scanners and manual lookup are supported. The backend records prepared print/PDF requests and immutable label snapshots, not confirmation of physical printing. Output jobs are limited to 2,000 labels.

Development verification on 3 December 2026: local MySQL connectivity was restored and only the barcode migration was applied after saving a catalogue snapshot under `.runtime/`. The 216 articles and 1,225 size/pricing rows were preserved. Read-only analysis found 3,735 catalogue combinations, 21 distinct sizes, 58 colour spellings, 65 combinations with conflicting prices/costs, and 21 articles without size rows. No barcodes were issued and no master values were automatically corrected. Catalogue reconciliation, MySQL concurrency checks, physical printer testing and production deployment remain outstanding.

AeroSoft360 is being rebuilt as a database-backed finance, manufacturing and management ERP for Supun AeroSoft (Pvt) Ltd.

The current milestone implements the first controlled transaction flow:

`Supplier -> Purchase Order -> Approval -> GRN -> Raw Material Batch Stock -> General Ledger`

## Local setup

Backend requirements for the current XAMPP development environment: PHP 8.0+, Composer and MariaDB/MySQL.

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Set the MySQL connection in `backend/.env` before migration.

Frontend:

```powershell
cd frontend
npm install
npm run dev
```

Open the URL shown by Vite, normally `http://127.0.0.1:5173`.

## Payment vouchers

Payment vouchers are available in **Finance & Reports → Payment Vouchers**. Create an expense payment or select a posted supplier receipt, save a draft, then review and post it. Posting debits the expense or supplier payable account and credits the selected cash/bank account. Drafts do not affect the ledger. Supplier payments reduce the payable aging report. Posted vouchers are locked; cancellation requires a reason and date and creates a reversal journal. Every voucher can be printed or saved as PDF from its preview.

For an existing installation, run `php artisan migrate` after updating to create the payment voucher tables. Creating, editing, posting, and cancelling vouchers require `accounting.manage`; viewing and printing use `workspace.view`.

## Development access profiles

| Profile | Email | Password | Access |
|---|---|---|---|
| Administrator | `admin@aerosoft360.lk` | `Admin@123` | All current actions |
| Reporting | `reports@aerosoft360.lk` | `Report@123` | View and reporting only |
| Stock operator | `stock@aerosoft360.lk` | `Stock@123` | View, GRN and stock updates |
| System viewer | `viewer@aerosoft360.lk` | `Viewer@123` | Full-system read-only view |

These are local development credentials and must be replaced before production deployment.

## Verification

```powershell
cd backend
php artisan test --filter=ProcureToStockTest
```

The test verifies partial receipt, batch stock, balanced accounting, and rollback when received quantity exceeds the PO balance.

## Chart of Accounts and Cash Flow

Open **Finance & Reports > Chart of Accounts** to create accounts, mark cash/bank accounts, assign cash-flow activities, view dated balances and account ledgers, or download CSV reports. Account changes require a reason and retain an audit record. Used account structures are protected; system accounts stay active. Deactivate other accounts instead of deleting their history.

**Finance & Reports > Cash Flow** shows posted cash movements, opening and closing balances, operating/investing/financing activities, and a ledger reconciliation. Unclassified movements remain visible. Internal transfers are excluded from external receipts/payments. Mixed journal counterpart amounts are allocated proportionally, with cent rounding preserved. The financial statements and spreadsheet export use this same calculation.

Payment vouchers use active cash/bank and expense accounts from this chart. Customer collections include a **Deposit to** account; posting credits receivables and debits that selected cash/bank account. Drafts and unpaid invoices do not affect cash flow; voucher cancellation affects cash on its reversal date. Apply migrations with `php artisan migrate` when updating another installation.

Additional isolated checks (in-memory SQLite):

```powershell
php tests/verify_chart_and_cash_flow.php
php tests/verify_payment_vouchers.php
php tests/verify_collection_payment.php
```

## Connected business workflows

The additional modules use the existing AeroSoft360 records and posting services:

| Location | Module | Connections |
|---|---|---|
| Sales | Point of Sale | One atomic checkout creates the customer PO, sales order, invoice, stock/serial issue, collection and accounting journals. Repeated checkout references do not duplicate a sale. |
| Sales | Quotations | Customer, salesperson, article and size pricing snapshots; one conversion into a linked PO and sales order. Invoicing continues through the existing dispatch workflow. |
| People & Products | Categories, Brands, Units | Shared classifications assigned to the original article/pricing records. Changes require a reason. Existing classifications are retained. |
| Purchasing & Inventory | Supplier Invoices | Registers the supplier bill against one posted GRN and supplies its due date to aging. The GRN already created inventory and liability, so invoice registration does not post them twice. |
| Purchasing & Inventory | Purchase Returns | Uses original GRN lines and available batch stock; reduces inventory and supplier liability. Reasoned, dated reversals restore both. Returns cannot exceed unpaid supplier balances. |
| Purchasing & Inventory | Bulk Inventory Import | CSV preview and atomic additions to existing raw-material batches or finished article sizes. Raw material additions use the existing stock adjustment journals. A retry of the same import reference is idempotent. |
| Purchasing & Inventory | Inventory Operations / Stock Ledgers | Existing receiving, stock, return and adjustment screens, plus dated quantity ledgers by product and batch/size. |
| Purchasing & Inventory | Serials & Warranty | Registers identifiers against existing stock, issues serials with invoices, derives the customer and warranty dates from the invoice, and records reasoned service claims/outcomes. Invoice bills include issued serials and warranty dates. |
| Finance & Reports | Customer / Supplier Ledgers | Posted invoices, collections, GRNs, supplier payments, returns and reversals, with opening/closing balances and source-module links. Unassigned manual control-account entries remain in General Ledger. |
| Finance & Reports | All Payables | All liability account balances plus supplier-document aging, including returns, payments and their reversal dates. |
| Finance & Reports | Cashier Closing | Dated cash/bank ledger reconciliation and physical/reconciled count. Differences require explanations; reopening requires a reason. Later backdated ledger changes are flagged. A cash count does not silently post an adjustment. |
| Finance & Reports | Head Office Salaries | Department-filtered existing payroll lines. Payment debits salaries payable and credits the selected cash/bank account; reversal restores both. Historical paid flags are preserved without paying them again. Posted payroll is locked to its journal. |
| Finance & Reports | Head Office Expenses | Administrative expense account 5400 linked to the original expense payment vouchers. |
| Finance & Reports | Recurring Journals | Reviewed monthly, quarterly or annual templates. Each due date posts once to an open accounting period, retaining the original month-end anchor. Stopping a template requires a reason. |

Existing Customers, Suppliers, Pricing List, Purchase Orders, Receive Goods, stock screens, Payroll, Payment Vouchers, Chart of Accounts, General Ledger and Reports remain the primary records. The screenshot's “Bill to Invoice” is represented by **Supplier Invoices**, and “Current Stock” by the existing raw/finished stock screens.

Serial tracking is optional per article. Enable **Require serials when invoicing this article** in Categories / Brands / Units product classification to enforce a serial for every sold piece. Register serials for available stock before dispatch, or explicitly attach serials to an existing invoice within its original product/size quantity. Registering/attaching serials never adds or issues stock again. Issued serial/warranty history protects the original invoice against editing/deletion. Warranty claim outcomes do not automatically issue replacements or refunds; stock and accounting movements must use their corresponding workflows.

Apply the three `2026_10_28_000003` through `000005` migrations when updating another installation. The workflow migration can resume after partially completed MySQL DDL without dropping existing tables.

Additional regression commands:

```powershell
php backend/tests/verify_connected_workflows.php
node frontend/tests/verify-stock-import.cjs
node frontend/tests/verify-report-print.cjs
```

All PHP integration fixtures use an in-memory SQLite database, not business records.
