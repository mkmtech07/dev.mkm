# Retail point of sale

POS adds branch counters and cash registers to the Business Workspace. It uses the existing `billing_items` catalog, tenant customers, billing profiles, sales invoices, payment ledger and inventory movements. A POS invoice appears in the regular Billing list, sales reports and authorized customer history. The POS records supply counter, cashier, drawer, held-bill and refund details for the same invoice.

## Enable POS and configure a counter

Grant **Customer Management**, **Billing and GST Invoicing**, **Inventory** and **POS** through a subscription plan or a business override in Module Manager. Each grant must be effective. Purchase Management and the optional branch-management module are independent of POS. There is no automatic POS grant. Entitlement removal stops new sales, quotes and other POS operations. Authorized users with an unresolved shift can still reconcile it under **Reconcile open shifts** in an active branch.

1. In the Business Workspace, select an active branch. Set up its billing profile or a matching business-wide profile. Confirm that catalog tax rates, inclusive pricing and inventory tracking reflect how each item is sold.
2. Create or identify an active warehouse at that branch. Set its on-hand balances through Inventory. A counter always sells from its configured warehouse, even if another warehouse is the branch default.
3. From **POS counters**, create a counter with a business-unique code. Select its warehouse and 58 mm or 80 mm paper. Optionally enter a receipt header and footer. An Owner or Business Admin can assign active cashiers who already have access to the branch.
4. In **POS settings**, set the per-line discount limit and optional printed return policy. The default discount limit is zero. Fixed discounts are limited to the selected percentage of the pre-discount line value.

Counter codes are unique across the business. A counter can be deactivated, moved to another warehouse in its branch, or lose its operating cashier assignment after its open shift is reconciled. A branch or warehouse with an open shift cannot be deactivated.

## Open and reconcile a shift

In **Cashier shifts**, select an eligible counter and count the opening cash. The database allows one active shift per counter and one active shift per cashier in a business, even across that business’s branches. Sales require the operator’s active shift. Managers, Owners and Business Admins can record audited cash-in and cash-out entries against an open shift. Each entry needs an amount and a reason, and cash out cannot exceed expected drawer cash.

Expected cash is opening cash plus cash sales and cash in, less actual cash refunds and cash out. UPI, cards, bank transfers, cheques and other non-cash methods are excluded. Count the drawer and enter the actual amount. The shift records actual cash minus expected cash as the difference. A discrepancy or a supervisor closing another cashier’s shift requires a reason. Closing records the actor and count permanently. Record any later physical cash correction on an active shift with the reason and prior shift reference in the entry description when applicable. The shift detail page provides reconciliation, movement history and a printable summary.

After Accounting commencement, the shared invoice and payment ledger captures POS sales and refunds. Float, drawer cash-in/out and the actual counted close transfer cash between ledger accounts. An authorized accounting adjustment handles an evidenced variance. [Business Accounting and Expenses](business-accounting.md)

## Sell, scan and receive payment

The POS product list and quote use available-to-sell stock, including active online reservations at the counter warehouse. The final stock deduction uses the shared inventory ledger. [Business E-commerce](business-ecommerce.md)

- **Open POS** opens the full-width Vue terminal. Search by product name or SKU, narrow by category and load more results as needed. Catalog availability refers to the shift warehouse. Use **F2** for the barcode field and **F3** for product search.
- A USB or Bluetooth keyboard-mode scanner should send its barcode followed by Enter. One active exact match adds a unit. A repeat scan increments the same line. An unknown or ambiguous match prompts the cashier to search by SKU or name. Enter in the scanner field only submits the barcode. No camera or hardware SDK is used.
- Choose walk-in or search active customers by name, code or phone. **Quick add customer** uses the existing customer validation, policy, sequence and entitlement limit. Search first when a customer might already exist. POS search and cart responses expose only the customer’s ID, name, code and mobile. Authorized users can open existing customer history from the transaction.
- The quote uses current catalog prices and billing’s decimal quantities, half-up line rounding, GST calculations and invoice rules. POS offers no unit-price override and uses a zero manual rounding adjustment. Walk-ins use the counter’s state. A manager or higher can select another supported place of supply for a customer with the required data. Use authorized Billing for sales requiring extra recipient details or special handling.
- For discounts above the configured limit, request approval with a reason. A manager, Owner or Business Admin reviews the exact quote in **Discount approvals**. The terminal can refresh the approval. A matching approval can be used for one sale. A price, tax, quantity, discount or buyer change that affects the quote requires a new approval.
- Enter a cash allocation and the amount tendered, or choose **Exact cash**. For split payments, allocate the payable total across payment rows and confirm each non-cash payment after receiving it. Cash change is tendered cash less the cash allocation. The system records only the cash allocation as a sales payment and drawer inflow. The operator records UPI, card and other methods manually. Provider settlement, gateways and terminal integrations are outside this phase.
- Checkout validates the active business, module dependencies, operator, branch, counter and shift again inside the tenant-locked database transaction. It checks the quote against current pricing, customer eligibility and stock. It then saves and issues the invoice through Billing, allocates the regular invoice number, posts movements to the counter warehouse, records payments and drawer cash, and links the POS transaction. A failed step rolls back every write, including the sequence advance.
- When the outcome is uncertain, **Retry same checkout** resubmits the same request key and payload. The tenant-scoped key is unique and an exact retry returns the original sale. A changed payload with the same key is rejected. The terminal keeps the active cart in that browser tab’s session storage when available. The application must be reachable to quote or post a transaction.

## Held bills

**Hold bill** stores item IDs, quantities, requested discounts, an optional customer, reference, timestamp and cashier. The held bill remains independent of invoice numbering, payments and stock. Search **Held bills** by reference, label or customer. Resume it from your shift at the original counter. Cashiers can work with their own held bills on assigned counters. Supervisors can handle bills for that counter in their branch. Update or cancel explicitly. Clearing the terminal cart leaves the held bill available in the list. On resume the terminal checks prices, stock, discounts and the customer again, and shows the saved lines so they can be corrected. The held bill version and sale link prevent two terminals from selling the same bill.

## Print or reprint a receipt

After checkout or from **POS transactions**, open **Thermal receipt**. Print through the browser, selecting the printer’s 58 mm or 80 mm paper, 100% scale and disabling browser headers and footers. The page uses the issued invoice snapshots, payment amounts, and the header, footer, paper setting and return policy saved at checkout. It uses the existing local billing logo when configured. Reprinting uses the original record. The regular A4 invoice PDF stays available from Billing and the terminal where authorized. If a POS invoice includes a private recipient address or GSTIN, a cashier can issue a restricted receipt and an authorized manager can print the complete invoice. Browser and printer settings control thermal margins, cutting and prompts.

## Returns, credit notes and actual refunds

Open **POS transactions** and search for the original invoice number. Choose the eligible lines and a processing counter in its branch. For a financial credit, select **Financial credit**. For physical goods received, choose **Physical return, no restock** or **Physical return to original warehouse**. Only previously deducted stock can be restocked. Physical returns can optionally issue an accompanying credit. The app tracks the remaining physical and financial quantities separately and applies the existing credit quantities, taxes and eligibility checks. The original warehouse must still be active to restock. A return or credit does not record a disbursement.

Once money is actually returned, an authorized manager selects the credit note, original payment and refund amount and records the reason and confirmation. The refund is bounded separately by the unused amount on the original payment and credit note and the remaining paid credit. For a split original sale, post a refund against each applicable original payment. Cash refunds require the approving operator’s active shift in the original branch and sufficient physical drawer cash. Digital refunds use the original recorded method and leave drawer cash unchanged. The shared payment ledger receives a linked negative entry and the original payment stays intact.

Refunds without an original payment and eligible credit note, cross-branch refunds, arbitrary goodwill payments, external refund execution, GST credit outside Billing’s supported conditions, and restocking into an alternate warehouse are outside this workflow. Use the original POS transaction for corrections. Billing provides its POS link when the transaction is available to the operator.

## Access and reporting

| Role | POS access |
| --- | --- |
| Owner and Business Admin | Manage counters, settings and cashier assignments. Approve discounts and returns, record refunds and drawer movements, and review or close shifts. All Branches supports reporting and history. |
| Manager | Operate and manage counters, approve discounts and returns, record refunds and movements, review shifts and see reports within assigned branches. |
| Cashier | Operate an assigned counter and own shift, sell, hold and resume authorized carts, and see and reprint own sales. Customer fields remain role-restricted. |
| Accountant | Read transactions, payment and refund history, reconciliation and reports in the assigned branch. |
| Staff | POS is unavailable. |

Sales, credits, incoming payments and actual refunds are reported on their own business dates. Branch, counter and cashier filters on sales and refunds use the original sale; drawer reports use the shift that actually processed the cash. Reports show transaction counts, average gross sale, payment and refund summaries, cash register activity and top items with physical stock deducted. Reports and CSVs omit purchase cost and profit. CSV text uses the existing spreadsheet formula protection. The dashboard includes today’s sales, cash, digital payments and refunds with current counters, open shifts and held bills. Billing reports count each POS invoice once and include the negative manual refund entry in net payments.

## Tables and local activation

`2026_11_27_000003_create_business_pos_tables.php` creates `pos_settings`, `pos_counters`, `pos_counter_assignments`, `pos_shifts`, `pos_cash_movements`, `pos_transactions`, `pos_discount_approvals`, `pos_holds`, `pos_hold_lines`, `pos_returns`, `pos_return_lines` and `pos_refunds`. It also indexes active catalog searches. Existing sales invoices, payments and inventory movements are retained as recorded.

The route group lives in `routes/web.php` under `admin.business.pos.*`. `app/Http/Controllers/Admin/Pos/` contains the register, selling and transaction-history controllers. `app/Services/Pos/` contains authorization, register, catalog, checkout, hold, return and reporting services. Blade views live in `resources/views/admin/business/pos/` and the Vue terminal lives in `resources/js/admin/pos/`.

Shared changes cover `CustomerRecords.php` and `BusinessCustomerController.php`, Billing’s `BillingAccess.php`, `SalesInvoices.php` and `SalesAdjustments.php`, and Inventory’s `SalesStock.php` and `StockLedger.php`. The existing sales invoice, payment ledger and stock controllers route POS corrections through the POS transaction. `BusinessWorkspaceController.php`, `AppServiceProvider.php`, `config/business_modules.php`, the dashboard, sidebar and Billing views, `resources/js/admin.js` and `resources/css/admin.css` handle workspace integration. The automated coverage is in `BusinessPosTest.php`, `ModuleEntitlementsTest.php`, `pos-cart.test.js` and `pos-terminal.test.js`.

Use an intended local database connection and confirm its target before applying the additive migration. From the project root, if the Phase 1–6 migrations are already applied, run these commands and open a second terminal for Vite.

PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
& D:\xampp\php\php.exe artisan migrate:status
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000003_create_business_pos_tables.php
& D:\xampp\php\php.exe artisan optimize:clear
& D:\xampp\php\php.exe artisan route:list --name=admin.business.pos
npm.cmd run dev
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate:status
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000003_create_business_pos_tables.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --name=admin.business.pos
npm run dev
```

For an isolated production build use `npm.cmd run build -- --outDir storage/app/private/pos-build-phase7` in PowerShell or `npm run build -- --outDir storage/app/private/pos-build-phase7` in Git Bash. Deploy the entire generated `manifest.json` and `assets/` directory together in the release’s `public/build`. The POS Vue screen is loaded from the admin entry as a separate chunk. Publishing the complete build supplies its JS and CSS and the matching admin assets. Production releases use the manifest, with no development-server marker at `public/hot`.

## Browser verification with MKM Demo Retail

1. On a verification copy, grant POS and its dependencies for **MKM Demo Retail**. Select **Medinipur Main Branch**. Pick an active warehouse with available stock for the existing **USB Keyboard** item. Record starting quantities at that warehouse and at the branch default if they differ. Confirm the item’s SKU, barcode, price and tax treatment in the catalog.
2. Configure and assign a counter at that warehouse. Open a shift with a known starting float. Scan the USB Keyboard’s saved barcode twice or search by SKU. Verify the quantity increments on one line and the reported stock matches the selected warehouse. Try an unknown barcode and an unapproved discount.
3. Hold the cart, verify stock and invoice counts, then find and resume it. Use a split cash and UPI payment or cash with change. Print at 58 mm and 80 mm, download the A4 invoice and reprint. Confirm one issued invoice and one set of payments and stock movements, and verify the selected warehouse lost the sold quantity.
4. Open the sale in Billing and the POS transaction history. As an authorized manager, record a physical return of one resalable keyboard, separately issue its credit note and record any actual refund against the original payment. Verify stock and drawer change only for their applicable actions. Verify excess quantities and refunds are rejected.
5. Reconcile the shift and print its summary. Check POS reporting, CSV exports, customer history where applicable, and access as Cashier, Manager and Accountant. Remove the POS grant with a second shift open. Verify checkout is blocked and the operator can reconcile the open shift.

Automated feature tests use in-memory SQLite. Browser verification against the demo database, physical scanner and printer testing, and concurrent checkout and stock posting on MySQL remain separate verification steps.
