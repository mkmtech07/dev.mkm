# Business Accounting and Expenses

Online store invoices, collected cash, stock movements, credits and actual cash refunds post through the same operational sources. Order placement and stock reservations do not post revenue, cash, stock value or any journal. Online order and invoice references support reconciliation. [Business E-commerce](business-ecommerce.md)

Accounting is a business-scoped, double-entry ledger. **Accounting** (`accounting`) can be granted by itself. **Expenses** (`expenses`) requires Accounting and adds operating expense and other-income workflows. Grant either explicitly through Module Manager or an entitled subscription plan. Operational modules retain their own entitlements and records.

## Chart, accounts and payment mappings

An Owner or Business Admin prepares the default chart. This is idempotent and leaves the books uninitialized. The chart groups assets, liabilities, equity, income and expenses. Add custom posting accounts or nested groups and optionally restrict them to a branch. Parent groups cannot accept postings. Protected system accounts handle trades, GST, stock and drawer activity. Account changes preserve classifications and scope once referenced. Account deletion is outside this workflow.

Cash, bank and clearing are account subtypes. Create separate accounts for branch cash or additional bank balances. Account names and descriptions identify accounts in the ledger. The application has no fields for bank credentials. Set a default payment-method mapping or branch override. UPI, card, cheques and other methods map to clearing. Cash maps to a cash account and bank transfer can map to bank or clearing, according to the business’s recorded settlement policy. Use a contra voucher to move confirmed settlement to a bank account. Reconciliation records a date and statement reference against a posted liquidity line. It does not post money or connect to a bank.

## Commencement and historical data

1. Open **Accounting settings** and prepare the default chart. Review payment mappings under **Chart of Accounts**. The initial fiscal month comes from the business billing profile when available and defaults to April.
2. Review the current customer, supplier, stock, transit and uninvoiced receipt balances shown in settings. Reconcile these to verified opening schedules. Verify cash and bank balances independently. Reconcile historic POS float and clearing accounts if a shift or settlement is outstanding.
3. Select the scope for your opening voucher. Enter balanced asset, liability and equity amounts and identify parties on customer or supplier control lines. Include the evidence or a fresh-start explanation. Preview the entry and explicitly confirm. Commencement uses the current India business date. Other scopes can receive their own opening voucher on that date before their first posting. If the journals already contain movements in a scope, resolve any opening discrepancy with the established reversal or source correction workflow.
4. Review **Reconciliation**. Historical source records without a captured event are listed by type, ID, branch, date and source amount. Preparing the chart or confirming commencement never generates journals from existing sales, purchases, inventory or POS records. Enter verified openings so the accounting control balances reflect outstanding historical obligations and actual assets.

Fiscal years contain 12 monthly periods. The commencement date and chosen fiscal start month are fixed after confirmation. Open another financial year in settings. Owners and Business Admins can close, lock or reopen periods with an audited reason, or apply the change to all periods in an ended year. Year closing changes posting permissions. Reports carry accumulated earnings forward and authorized accountants can record reviewed appropriations separately. Backdated events retain their actual source date. A required posting into a closed or missing period rejects the operational write and its journal in the same transaction. Reopen the correct period or record a linked reversal or source correction at its genuine accounting date where applicable.

If Accounting entitlement ends after initialization, covered operational writes still save a source event and its posting inputs, with **Pending** status. Journals remain stored. After reinstating the grant, an Owner or Business Admin uses **Post next batch across business**. The queue processes in source order, stops at a failed validation and records its reason. New nonneutral events join the queue until the gap clears. A queued source dated before commencement can be acknowledged with opening reconciliation evidence. This creates no journal. Existing source records and dates are retained throughout.

## Journals, vouchers and corrections

The central posting service uses integer paise, active postable accounts, at least two distinct accounts and equal debit and credit totals. Every entry carries a branch or explicit business-level scope. Creation, posting and reversal identify their actors. Posted reference numbers use a financial-year sequence such as `J/2026/000001`. Source journals have a unique tenant, source type and source ID, and the original source transaction and its journal share the workspace transaction.

- **Journal** records a controlled manual adjustment to eligible accounts.
- **Receipt** debits liquidity and credits an eligible account, such as owner capital or a borrowing.
- **Payment** credits liquidity and debits an eligible account.
- **Contra** transfers between eligible cash, bank and clearing accounts and leaves earnings unchanged.
- **Opening** records confirmed balance-sheet amounts, with customer or supplier IDs required on their control accounts.

Draft vouchers can be edited and can carry a private supporting PDF, JPEG or PNG. Posted journals retain their original lines and attachment. Authorized manual correction uses a linked reversing journal, then a new entry if needed. Source corrections use the original Billing, Purchase, Inventory, POS or operating-document workflow. Client or supplier control accounts, inventory, GST and POS drawer accounts cannot be written through an ordinary voucher.

## Expenses and other income

Prepare an expense from a category linked to a general-ledger operating expense account. Enter the payee or existing supplier ID, pre-tax amount, documented tax components, date, optional due date and reference. Use draft, then approve and post. A settled expense credits the mapped cash, bank or clearing account; an unpaid expense credits **Operating Expenses Payable**. Record later payments separately. A supplied vendor reference must be unique against active expense obligations and purchase invoices for the same supplier.

An Owner or Business Admin sets the assigned-branch Manager approval limit. Managers can prepare their own drafts and approve another preparer’s expense within the limit. Owners, Business Admins and Accountants can approve and post permitted operating documents. Sensitive reversals require Owner or Business Admin approval and confirmation that the underlying settlement or obligation was voided or reversed. A payment can be reversed individually. Reversing an expense reverses its remaining original and payment journals without erasing history.

Record non-sales receipts in **Other income**, using a mapped cash, bank or clearing account and an other-income category. Use a receipt voucher for equity contributions and loans. Expenses and income accept PDF, JPEG and PNG supporting files up to 4 MB through private, authorized downloads. GST amounts on expenses are recorded input tax for review; the application does not determine eligibility.

## Operational account mappings

Storefront advance receipts debit the mapped cash, bank or clearing account and credit **Customer Advances** for the linked customer. Issuing a sales invoice posts the usual receivable, revenue and output GST. Applying the advance creates its Billing settlement entry and debits Customer Advances against the receivable. Refunds of unapplied advances debit the liability against the original settlement account. Refunds after invoicing follow the existing sales-credit workflow. The E-commerce report reconciles receipts, advance applications, refunds and Accounting sources by branch and order cohort. [Business E-commerce](business-ecommerce.md)

Source dates are reused. COGS and inventory value use the date and cost on the authoritative stock movement. This can differ from the invoice’s commercial date. Zero-valued movements are captured as financially neutral. A transfer uses Inventory in Transit to preserve the movement cost between dispatch and receipt.

| Event | Debit example | Credit example |
| --- | --- | --- |
| Issued product or service invoice | Accounts Receivable, gross payable | Product Sales or Service Revenue, Output GST and signed rounding |
| Customer payment | Mapped cash, bank or clearing account | Accounts Receivable |
| Customer payment reversal | Accounts Receivable | Original mapped account where captured |
| Credit note | Sales Returns and Allowances and output GST adjustment | Remaining receivable first, then Customer Credits for paid amounts |
| Actual POS refund | Customer Credits | Drawer or the original method’s current settlement mapping |
| Goods receipt | Inventory at recorded pre-tax cost | Goods Received Not Invoiced |
| Receipt-based purchase invoice | GRNI for net taxable amount and recorded Input GST | Accounts Payable |
| Standalone untracked purchase invoice | Purchase Expenses and recorded Input GST | Accounts Payable |
| Supplier payment | Accounts Payable | Mapped cash, bank or clearing |
| Purchase return stock movement | Purchase Return Clearing at outbound weighted-average cost | Inventory |
| Purchase return before invoice | GRNI at original pre-tax return value | Return Clearing, with any cost variance booked separately |
| Purchase return after invoice | Payables up to applied amount and Unapplied Supplier Credits for the remainder | Recorded Input GST and Return Clearing, with cost variance recorded separately |
| Inventory opening | Inventory | Opening Balance Equity |
| Tracked item sale | Cost of Goods Sold at weighted-average cost | Inventory |
| Physical sales return | Inventory at the original movement cost | Cost of Goods Sold |
| Stock gain | Inventory | Inventory Adjustment Gain |
| Stock loss | Inventory Loss | Inventory |
| Transfer dispatch or receipt | Inventory in Transit at dispatch, destination Inventory at receipt | Origin Inventory at dispatch, Inventory in Transit at receipt |
| POS cash sale or cash refund | Shared Billing payment or refund journal uses the drawer account | The same invoice, payment and refund records drive the posting |
| POS opening float and cash-in | POS Drawers | Branch mapped cash |
| POS cash-out and counted cash at closing | Branch mapped cash | POS Drawers |
| Approved drawer shortage | Cash Drawer Variance | POS Drawers |
| Approved drawer overage | POS Drawers | Cash Drawer Variance |
| Unpaid operating expense | Expense and recorded Input GST | Operating Expenses Payable |
| Expense payment | Operating Expenses Payable | Mapped cash, bank or clearing |
| Other income receipt | Mapped cash, bank or clearing | Other Income |

Purchase credits use original receipt tax and purchase amounts. Physical inventory return value uses the stock ledger. The difference is booked to **Purchase Return Cost Variance**. Returns before invoicing reduce the receipt accrual and reduce the subsequent invoice journal by the existing credit amounts. Supplier refunds and applying unapplied supplier credits to other invoices are outside the existing Purchase module. Accounting does not invent these events.

POS checkout uses the shared invoice and payment journals. Cash posts to the drawer, with UPI and card in clearing. Held carts, quotations, draft sales invoices and purchase orders are financially neutral. POS cash-in and cash-out represent internal drawer transfers to or from branch mapped cash. At closing, counted cash moves to the mapped account. The variance stays on the drawer until an Owner or Business Admin records an evidenced adjustment. Starting or closing a shift does not itself create earnings or expenses.

## Financial reports and reconciliation

- **Trial Balance** shows opening balances immediately before the selected start date, period debits and credits, and split closing balances. Opening journals dated within the selection appear as period movements.
- **Profit and Loss** shows sales and service revenue, returns and allowances, net sales, COGS, gross profit, expenses and net profit, including other income.
- **Balance Sheet** is business-wide. Select **All Branches**. It presents current and fixed assets, current and long-term liabilities, posted equity, prior unclosed earnings and selected-period profit. Posted retained earnings are part of equity. Prior and current unclosed earnings are included once. Branch reports exclude shared business-level entries and are not presented as a branch Balance Sheet.
- **General Ledger**, **Cash Book**, **Bank Book** and **Settlement Clearing** show posted lines, references and running balances. Use the reconcile control to record individual clearances and view outstanding lines.
- **Customer and Supplier Ledgers** show opening and posted party movements plus original invoice outstanding amounts. Aging is current as of today for the selected source invoice dates. Customers use the due date where supplied. Supplier aging uses the invoice date because Purchase invoices do not store a due date. The statement and CSV preserve the selected scope.
- **GST Summary** shows recorded input components separately from output liabilities. Review the transactions behind each balance with the appropriate tax records. Eligibility certification, tax filing, portal submission, e-invoicing and e-way bills are outside this module.
- **Reconciliation** compares posted customer, supplier, stock and GRNI controls with source balances and lists queued or failed events, historical coverage, invalid journals and open drawer variances. These are controls for investigation and do not change balances. Inter-branch transit offsets reconcile across the business. CSV output applies the existing spreadsheet formula protection.

## Access

| Role | Access |
| --- | --- |
| Owner and Business Admin | Configure accounts and mappings, initialize, open or close periods, manage entries and operating documents, reverse, reconcile and view business-wide financial reports |
| Accountant | Scoped journals and vouchers, posting, operating-document approval, reconciliation and financial reports |
| Manager | Assigned-branch expense drafts and review, with approval of another user’s draft within the configured limit |
| Cashier and Staff | Existing operational permissions govern applicable source writes. Accounting configuration and financial reports are unavailable. |

## Storage and changed files

`2026_11_27_000005_create_business_accounting_tables.php` adds settings, accounts, mappings, years, periods and period events, sequences, journals and lines, captured sources, operating categories and documents, expense payments and statement reconciliations. It references tenant-owned branches, customers and suppliers. The migration does not rewrite existing operational tables.

- Accounting services live in `app/Services/Accounting/`. Accounting, financial reports and operating documents use `AccountingController.php`, `FinancialReportController.php` and `OperatingDocumentController.php`.
- Routes use `admin.business.accounting.*` and `admin.business.expenses.*`. The workspace sidebar uses `resources/views/admin/business/accounting/`. Pages use the existing Blade and Bootstrap assets.
- Source hooks update `SalesInvoices.php`, `SalesAdjustments.php`, `StockLedger.php`, `PurchaseAccounts.php`, `PosCheckout.php` and `Registers.php`. Existing shared entitlement and layout integration uses `config/business_modules.php`, `AppServiceProvider.php`, `routes/web.php` and the admin layout.
- Automated coverage lives in `BusinessAccountingTest.php` and the business regression suites. The deferred QA register carries production and MySQL checks. [Deferred final QA checklist](final-qa-checklist.md)

## Local activation

Confirm the target local database and that the preceding migrations have already been applied.

PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
& D:\xampp\php\php.exe artisan migrate:status
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000005_create_business_accounting_tables.php
& D:\xampp\php\php.exe artisan optimize:clear
& D:\xampp\php\php.exe artisan route:list --name=admin.business.accounting
& D:\xampp\php\php.exe artisan route:list --name=admin.business.expenses
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate:status
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000005_create_business_accounting_tables.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --name=admin.business.accounting
/d/xampp/php/php.exe artisan route:list --name=admin.business.expenses
```

Phase 9 uses the existing admin assets. Deploy the latest approved frontend release for the prior POS and Quotation modules if needed.

## Phase 12.1 Payroll posting

HR records supply inputs to approved Payroll runs. Finalized Payroll and recorded payroll movements post through the existing journal and source services with the immutable `payroll_event` source key and event ID. Journal dates, branches and original operator attribution survive catch-up. Payroll has a separate reconciliation report for operational events, source states and journal references.

| Operational event | Debits | Credits |
| --- | --- | --- |
| Finalized payroll | Salaries and employer contribution expense | Salary payable, statutory and authorized deduction liabilities, employee receivables for recovery, and unpaid salary proration against salary expense |
| Salary payment | Salary payable | Authorized cash or bank |
| Statutory or deduction settlement | Applicable liability | Authorized cash or bank |
| Advance or loan disbursement | Employee advance or loan receivable | Authorized cash or bank |
| Manual repayment | Authorized cash or bank | Employee advance or loan receivable |
| Authorized reversal | Inverse of original credits | Inverse of original debits |

Payroll uses the chart's Salaries account and protected Payroll accounts for salary payable, employer expense, unpaid salary proration, EPF, ESI, Professional Tax, TDS and other liabilities. Advances and loans have separate receivables. A recovery from another branch uses Interbranch Payroll Clearing so the receivable is credited in the branch that disbursed it. The clearing movements balance across the business. Liquidity defaults come from the branch or business cash and bank transfer mappings. Manually confirmed UPI uses an eligible bank account. Salary payment settles the payable and does not repeat salary expense. Payroll costs use their journal sources without creating Expense Management records.

Use Accounting Settings to prepare the chart and commence Accounting. Payroll preserves its operational events while Accounting is uninitialized or lacks an effective grant. The Accounting owner uses Reconciliation Catch-up after commencement or reactivation. Catch-up processes the durable sources in order and skips already captured or posted sources. For positions originating before commencement, reconcile reviewed liabilities and receivables with supported opening entries and acknowledge the dated historical sources. Resolve the oldest blocking item before rerunning catch-up. Source dates stay intact. Closed or locked periods reject financial movements, and posting failures roll back the live operation. Historical Payroll reconciliation remains available to authorized Accounting users after Payroll access lapses.

Record statutory and authorized deduction settlements against individual outstanding Payroll lines. Confirm bank movements against the statement in Accounting. Operator-recorded payments and independently reconciled clearing status serve different purposes. [Business HR and Payroll](business-hr-payroll.md)

## MKM Demo Retail browser verification

1. In a verification copy, grant Accounting and Expenses to **MKM Demo Retail**. Select **Medinipur Main Branch**. Reconcile sample historical customer, supplier, stock, clearing and cash balances against existing records. Prepare the chart, preview a balanced opening voucher and confirm.
2. Create an unpaid rent expense, approve it, record a partial payment, then reverse the payment with an approved reason. Add a separate non-sales income receipt and a cash-to-bank contra. Verify the expense and income reports, bank book, and outstanding items.
3. Receive the existing **USB Keyboard** at a known cost, invoice the receipt, pay part of the supplier balance, then issue a sale and record customer payment. Check GRNI, supplier and customer controls, GST, stock and COGS. Perform a supported supplier return and an explicit physical sales return and reconcile the journals.
4. Verify a POS sale with cash and card, a linked refund and a counted shift variance. Hold a bill and finalize a quotation to confirm the ledger is unchanged for both. Compare consolidated Trial Balance, Profit and Loss and Balance Sheet.
5. Close one test period and attempt an operational posting into it. Verify the entire write rolls back, then reopen with a reason. Revoke Accounting, create a covered operational entry, reinstate the grant and explicitly process the queue. Repeat posting and test assigned-branch, Cashier and Accountant permissions.

## ERP budgets, project attribution and depreciation

ERP uses independently authorized posted expense lines as the source of recognized costs. Expense documents provide category references. Their balances and payments stay in the native workflows. An approved or activated ERP budget leaves the ledger unchanged.

For reviewed depreciation, create an active posting account with classification **Asset** and subtype **Accumulated depreciation**. The chart assigns it a credit-normal balance. The Balance Sheet includes its signed closing balance under fixed assets. Choose an eligible depreciation expense account and this accumulated depreciation account when a different authorized operator posts the reviewed period. Each entry uses the original month-end and the durable ERP review ID. Reopen its original period through Accounting when appropriate for catch-up. Use ERP Integration Health to identify missing or inconsistent links and inspect the native journal.

Asset registration retains purchase and journal references without repeating acquisition accounting. For disposal, reconcile acquisition, accumulated depreciation and operational book value against the native ledger. The authorized Accounting operator records proceeds and retirement with a manual journal in the appropriate period and preserves the asset and disposal references. [Business ERP](business-erp.md)

## Known limits

Commencement is an explicit current-day cutover. Opening schedules and statement clearance are operator-reviewed. Outstanding invoice aging reflects current balances, filtered by invoice date. Business-wide Balance Sheets include carried earnings. Year closing locks posting periods without an automatic earnings transfer. Operating payments use the configured liquidity mappings. Purchase invoices use the existing receipt and tax cost conventions. Independently verify external settlement and input tax eligibility. Automated bank feeds, statutory reports and branch Balance Sheets are outside this phase. Run comprehensive browser, concurrency, upgrade, recovery and financial acceptance verification in the environments recorded in the deferred QA checklist.
