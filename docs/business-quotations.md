# Business quotations and estimates

Quotations are branch-scoped commercial offers. They use the Business Workspace, tenant customers, `billing_items`, the effective branch billing profile and the existing Billing calculation, GST and A4 document services. Grant **Quotations**, **Customer Management** and **Billing and GST Invoicing** through Module Manager or a subscription plan. Inventory and POS are optional. Stores with Inventory enabled can see branch availability in item search. Stock remains subject to the warehouse chosen when an invoice is issued.

## Creating and sharing a quotation

1. Select a concrete active branch and open **Create quotation**. The billing profile selector shows the effective profile for that branch. A branch profile takes precedence over the business profile. Configure it in Billing.
2. Choose an active customer or use **Quick add customer**. The quick form uses the customer directory’s validation, numbering, limits and permissions. Open the full customer form for GSTIN or other details, or enter authorized billing and delivery address overrides on the quote.
3. Search the catalog by item name, SKU or barcode. Add products and services, enter decimal quantities, and review unit prices, line discounts, supported place of supply and the tax preview. A blank unit price uses the current catalog price. Owners, Business Admins and assigned Managers can set a quotation-specific unit price or discount using the shared Billing rules.
4. Set the quotation date, valid-until date, delivery date, customer-facing terms and notes. Save a draft to preview the PDF, or finalize from the form. Finalizing assigns a number and locks the commercial snapshot. The settings supply defaults for future drafts, including validity, title, series, terms, notes and signatory.
5. Download or print the A4 document, or copy the customer-facing summary. After communicating through your chosen channel, use **Mark as sent** with an optional recipient and reference. Record customer acceptance or rejection manually and keep a decision reference where available. The audit reflects the staff member’s entry. Messaging, delivery confirmations, public acceptance links and electronic signatures are outside this phase.

The PDF uses the saved customer, supplier and line snapshots. It includes the local billing logo, the quotation or estimate heading, GST treatment, commercial terms and authorized signatory. It states that it is not a tax invoice. The renderer uses the existing Dompdf restrictions on external resources and escapes document text. Internal notes are visible on authorized workspace screens and excluded from print, PDF, the copyable summary and CSV.

## Numbering and lifecycle

`QMAIN/2627/00001` contains the series, financial year and five-digit sequence. The scope is business, GST registration or unregistered scope, financial year and series. Leave the business quotation series blank to use each branch’s effective billing series. The default validity is 30 days. Drafts have an internal ID and do not allocate a final number. Finalization uses the existing workspace transaction and locks the quotation sequence. Quotation and sales invoice sequences are independent.

| State | Available next actions |
| --- | --- |
| Draft | Edit, finalize, cancel or duplicate |
| Finalized | Mark sent, record acceptance or rejection, cancel or revise |
| Sent | Record acceptance or rejection, cancel or revise |
| Accepted | Convert, cancel or revise while valid |
| Rejected or expired | Revise and obtain a new decision |
| Converted | View the linked invoice. A supervisor can revise and withdraw the linked draft before issuance. |
| Cancelled or superseded | Read or duplicate into a distinct opportunity |

Duplication is also available from other states. A revision records the original quotation, its immediate predecessor and the next revision number. It creates a new draft and marks the preceding offer superseded. The operator supplies a reason. Revisions receive their own final number and need their own acceptance. The same numbered version can always be reprinted. A finalized, sent or accepted quotation expires after the end of its validity date in India time. Reads and reports show effective expiry immediately. An operator can record the expiry as a dated audit event, and revising an overdue version records its expiry when needed.

## GST and invoice conversion

Billing calculates authoritative totals in integer paise and quantities in thousandths. The same rules apply for GST-inclusive and exclusive prices, fixed and percentage discounts, local CGST with SGST or UTGST, interstate IGST, mixed supported rates and rounding. See the Billing guide for restrictions on registration, HSN or SAC, combinations of tax classes and place of supply. Quotation values stay outside GST liability, revenue, receivables, payments and inventory reports. [Business billing and GST invoicing](business-billing.md)

An authorized operator converts one whole accepted, unexpired quotation. Under the workspace tenant lock, conversion rechecks the current branch billing profile, active customer, catalog eligibility and tax treatment using the agreed line prices and discounts. A catalog price change alone leaves the agreed price intact. If required billing information, eligibility or tax treatment has changed, the operator receives an error and can create a revision for the customer to accept. Checkout and sales numbering are independent of this operation.

Conversion creates one linked Sales Invoice draft and an audit event in the same transaction. Retrying the same completed conversion opens that draft. It carries the quoted amounts, customer-facing terms and source number. Invoice numbering, recognized sales and any inventory deduction occur on explicit issuance in Billing, using Billing’s existing checks. Billing rechecks the snapshot at issuance. If a supervisor revises after conversion but before issuance, the old invoice draft is retained as withdrawn, with issuance blocked. Issued invoices use the existing Billing correction workflows.

Partial conversion, simultaneous conversion to several invoices, foreign currency and public communication automation are future work. The existing Billing restrictions on supported taxes and invoicing scenarios also apply.

## Permissions and reporting

| Role | Access |
| --- | --- |
| Owner and Business Admin | Manage lifecycle, pricing, revisions, conversion and settings. View all authorized branches. |
| Manager | Manage lifecycle, pricing, revisions and conversion, and view reports in assigned branches. |
| Accountant | Read quotation financial information, documents and reports in assigned branches. The current Billing role does not have invoice draft write access. |
| Cashier and Staff | Quotation access is disabled. |

Transactional actions require the selected active branch. Authorized Owners and Business Admins can read across branches with **All Branches**. Quotation entitlement loss blocks the module and its documents without deleting history. Existing linked invoices remain available to entitled Billing users.

Reports group by customer, branch and salesperson. Use quotation date, effective status, branch and customer code filters. Reports count the latest revision of each opportunity. Pending value includes finalized and sent offers, accepted value includes accepted and unconverted offers, and converted value uses the agreed quote amount. Conversion rate is latest versions converted divided by accepted, converted, rejected and expired versions combined. Drafts, cancelled versions and superseded versions are excluded from this rate. Upcoming expiry lists offers valid today through the next seven days. The CSV exports filtered latest versions with existing formula-injection protection.

## Storage and changed files

`2026_11_27_000004_create_business_quotations_tables.php` adds `quotation_settings`, `quotation_sequences`, `quotations`, `quotation_lines` and `quotation_events`. It adds a tenant/ID key on billing profiles and nullable quotation terms on sales invoices. Composite keys scope quote, catalog, profile, branch, customer, revision and invoice links. Historical Billing rows retain null quotation terms.

- Quotation models and workflow services live in `app/Models/Quotations/` and `app/Services/Quotations/`. The controller is `app/Http/Controllers/Admin/QuotationController.php`, and the route group in `routes/web.php` uses `admin.business.quotations.*`.
- Blade pages live in `resources/views/admin/business/quotations/`. The lookup, dynamic line, tax preview and copy controls are in `resources/js/admin/quotations.js`, loaded from `resources/js/admin.js`.
- Billing integration updates `BillingProfiles`, `BillingNumber`, `BillingDocuments`, `SalesInvoices`, `SalesInvoice`, `SalesInvoiceController` and invoice detail and document views. The shared `CommercialSnapshot` checks conversion and issuance against the quoted inputs.
- Workspace integration updates `AppServiceProvider`, `BusinessWorkspaceController`, `BusinessCustomerController`, their dashboard and customer views, the admin sidebar and `config/business_modules.php`.
- Coverage lives in `tests/Feature/Admin/BusinessQuotationsTest.php`, `tests/Feature/Admin/ModuleEntitlementsTest.php` and `tests/js/quotations.test.js`. Existing Billing and module entitlement guides link to this workflow.

## Local activation

Confirm the intended database and check migration status. These commands assume the preceding migrations have already been applied.

PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
& D:\xampp\php\php.exe artisan migrate:status
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000004_create_business_quotations_tables.php
& D:\xampp\php\php.exe artisan optimize:clear
& D:\xampp\php\php.exe artisan route:list --name=admin.business.quotations
npm.cmd run dev
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate:status
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000004_create_business_quotations_tables.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --name=admin.business.quotations
npm run dev
```

Start Vite in a second terminal if it is not already running. To stage production assets, run `npm.cmd run build -- --outDir storage/app/private/quotation-build-phase8` in PowerShell or `npm run build -- --outDir storage/app/private/quotation-build-phase8` in Git Bash. Deploy the entire generated manifest and assets together in the target release’s `public/build`. The admin entry links the quotation and POS chunks.

## Browser verification with MKM Demo Retail

1. In a verification copy, enable Customers, Billing and Quotations for **MKM Demo Retail**. Switch to **Medinipur Main Branch**. Verify the branch profile, select an existing active customer and add the **USB Keyboard** item. If Inventory is enabled, note warehouse stock before starting.
2. Enter a quantity, price or discount and customer-facing terms. Add a distinctive internal note. Compare the preview against the saved draft. Finalize, download and print its PDF, and copy the summary. Check that neither the customer-facing output nor the clipboard includes the internal note.
3. Record a send reference and customer acceptance. In a second quote, record rejection, or use a same-day validity date and verify effective expiry after the cutoff. Revise the offer and confirm that its prior version remains printable and unavailable for new conversion.
4. Convert the accepted quote twice and verify one linked invoice draft, the agreed amounts, and the original invoice sequence, payment and stock balances. Explicitly issue the invoice with an eligible warehouse and verify a single invoice number and the expected stock deduction.
5. Check quotation reports, customer history, CSV and dashboard under the assigned roles. Remove the entitlement and verify restricted access with history preserved. Include narrow-screen layout and browser printing in the final verification.

Phase 8 database tests use isolated in-memory SQLite. The cumulative register tracks deferred browser, MySQL, security and production checks. [Final QA checklist](final-qa-checklist.md)

## CRM opportunity links

An eligible CRM opportunity can start a quotation draft for the existing customer and one eligible catalog item, or associate an existing quotation family. CRM follows the family across revisions. Quote acceptance, rejection, invoicing and commercial snapshots use the regular quotation workflow. [Business CRM](business-crm.md)
