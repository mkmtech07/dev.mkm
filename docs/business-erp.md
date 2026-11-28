# Business ERP

The initial Phase 13 delivery includes the Enterprise Dashboard, Approval Inbox, Integration Health, Procurement Planning and Purchase Requisitions. Phase 13.1 adds budgets, projects, fixed assets, Enterprise Reports, settings and ERP Reminders.

## Entitlement, roles and ownership

The Platform Super Admin can assign `erp` through **Subscription Plans → Modules** or **Businesses → Business Details → Business modules**. The resolver applies the same term dates, explicit overrides and tenant status rules as for other optional modules. ERP has no activation dependency and starts disabled. Each source section requires its own effective source grant, its existing permission, and eligible tenant and branch scope. Procurement requires Inventory and Purchases. Source-module recovery routes, such as existing storefront orders and settled Payroll obligations, retain their native access rules.

| Membership | Access in this delivery |
| --- | --- |
| Owner and Business Admin | Business-wide and selected-branch reads. Can review eligible HR records and inspect source approvals. Requisition creation and conversion require a selected active branch and Purchase authorization. |
| Manager | Assigned active branch, with source permissions for operational metrics, HR approvals, purchases, and procurement. Billing financial reports, inventory valuation, Accounting figures and Payroll remain limited to the roles authorized by their sources. |
| Accountant | Assigned active branch and existing Billing, Accounting, purchase-finance, inventory valuation and Payroll read privileges when granted. Can read scoped requisitions and authorized expense history. |
| Cashier and Staff | Use their existing source workspaces. ERP project and task access is limited to explicit project membership in their authorized branch. |

The workspace selects the tenant and branch. `RequireSelectedBusiness`, `RequireBusinessModule` and `EnterpriseAccess` guard ERP entry points. Source read permissions govern provider queries and navigation. Writes recheck the scope, current ERP grant, active membership and source permissions inside the existing tenant-locked workspace transaction. Revocation hides ERP records while retaining their data and references for reactivation.

Billing owns invoices, credits and payments. Purchase Management owns supplier orders, receipts and invoices. Inventory owns stock balances, movements and transfers. ERP also reads the existing E-commerce orders and reservations, CRM opportunities and support tickets, Quotations, HR attendance and leave, Payroll statements and events, and Accounting journals. The two ERP tables store purchase intent and the durable link to the Purchase order draft. Purchase Management owns the resulting order and its subsequent confirmation and receipt. HR services own decisions, leave balance changes, attendance changes and audit events.

## Dashboard measures

The default date range is the first day of the current month through today in India time. Enter the starting calendar year to select a financial year. ERP uses the visible Accounting fiscal calendar when available and April otherwise. The bound dates are inclusive. A date range can further restrict a selected year. The workspace branch selector changes scope for both HTML and JSON.

| Section | Calculation and window |
| --- | --- |
| Billing sales and credits | Issued invoices by invoice date and credit notes by credit date. Gross document values include tax. Net issued value excludes tax and subtracts credits' taxable amounts. Each issued invoice counts once even when linked to a POS transaction or storefront order. |
| Payments and receivables | Signed Billing payment events by payment date, including reversals, refunds and applied advances. This is the Billing record of settlement, including advances applied to invoices. Current receivables sum the stored balances of issued invoices irrespective of date selection. |
| Posted Accounting | Net recognized sales revenue is posted sales and contra-sales. Gross profit subtracts recorded cost of goods sold. Net profit uses the existing profit and loss calculation, including operating expenses and other income. Cash and bank use posted closing balances through the end date. Amounts come from initialized Accounting. The section is omitted when the ledger is empty or contains a restricted or unclassified source journal in the reporting scope through that date. This preserves the integrity of complete balances and protects restricted Payroll and other source amounts. |
| Inventory | Current stock from Inventory reports. Low stock is positive on-hand stock at or below the item reorder target in the selected scope. Out of stock has zero on hand. The valuation is the stored stock balance value and requires inventory finance access. |
| Purchases | Open orders are confirmed or partially received. Purchase invoice values include tax and use invoice dates. Current supplier payables use the stored live balances. Both money measures require purchase finance access. |
| Quotations | Unexpired finalized, sent and accepted quotations in range by quotation date. Totals are pending quotation values and include tax. |
| CRM | Current open opportunity count and value. The weighted forecast uses open opportunities with expected close dates in range, multiplying each opportunity value by its stage probability and rounding to paise per opportunity. |
| E-commerce | Orders grouped by current status for orders created within the date range. Order value includes tax and shipping. It is displayed separately from issued-invoice and journal revenue. |
| Support | Current open ticket count and open tickets with at least one overdue first-response or resolution SLA. New ticket count uses date of creation. Support must be enabled in CRM settings. |
| HR and Payroll | Attendance counts use the source attendance reports and their approved-leave overlay. Employer cost uses active finalized payroll statements by payroll period, excluding reversed statements. Current salaries, deductions and employer contributions outstanding use the Payroll settlement reports. |
| Approvals | Current visible items awaiting review. The count uses the same source selection and record filters as the inbox. |

Money is stored and returned in integer paise. Counts and current balances are labelled separately from date-window flows. A drill-down opens the authorized native workspace and applies available filters.

## Approval Inbox

Use the queue selector for pending review or history. Filters scope the list to a permitted branch and workflow. Pending rows show age where the source records submission or review time. Expense rows show the source payment due date. HR history shows decision reasons. Payroll and expense histories link back to the authoritative records.

- Leave and attendance correction decisions accept an approval or rejection and require a reason. The source services enforce independent review, pending state, attendance version, calendar integrity and source audit.
- Expense drafts open the existing Expense review, with manager amount and independence limits applied when listing eligible drafts. Expense posting uses the native period rules.
- Reviewed payroll runs and employee advance or loan requests open the source review screens for Owners and Business Admins. Source calculation, scope, independence and approval checks apply at decision time.
- The supported sources use role-based queues. They have no named approval assignments. Purchase confirmation, Inventory adjustments, POS discount authorization and support escalation retain their existing workflows.

## Procurement and requisitions

Select an active warehouse in the workspace scope. Search tracked products by name or code. Review products at or below target, recommendations after incoming supply, or all active tracked products. Supplier purchase history shows scoped source orders and links to their details.

Quantities are thousandths of the item unit. The existing item reorder level is applied as the planning target for each selected warehouse.

```text
available = on hand - active reservations
open purchase quantity = confirmed or partially received ordered quantity - cumulatively received quantity
projected = available + open purchase quantity + dispatched inbound transfer quantity
suggested quantity = max(0, reorder target - projected)
```

The purchase balance uses the source order line's received quantity, so receiving goods moves the units from incoming to on hand once. A received transfer stops counting as inbound. Draft and cancelled orders and transfers awaiting dispatch contribute no incoming quantity. Active stock encumbrances still reduce available-to-sell after E-commerce expires. Separate on-hand and reservation figures require authorized E-commerce access.

Create a requisition from a selected branch using an active warehouse, an existing supplier, tracked lines, requested quantities and proposed GST-exclusive unit prices. A requested delivery date and notes are optional. Review the requisition and use **Convert to purchase order draft**. The service revalidates active source references and uses Purchase Management's existing price and GST calculation and numbering. The requisition keeps its original target date. An elapsed target is omitted from the new draft.

Exact create retries return the same requisition. Reusing its request key with a different intent is rejected. The conversion writes the Purchase draft and its requisition link in one transaction with a locked requisition and unique conversion key. Both the submitting and converting users are recorded. Confirmation, receipt, stock movements and journal posting remain native Purchase workflows. Outstanding requisitions and draft purchase orders are excluded from incoming supply estimates.

## Integration Health

This page reviews persisted relationships for the current workspace scope. Status counts are current. Each card requires the relevant individual source permissions and grants.

| Card | Basis |
| --- | --- |
| Invoice and stock movements | Existing sale movements are matched to issued invoices and invoice lines by tenant, branch and reference. Differences include missing or inconsistent available references, product or quantity mismatches, and multiple movements for the same invoice line. Also shows issued invoices with a balance. Tracking at historical issue time cannot always be reconstructed for invoices without a movement. |
| POS and Billing | POS transactions and matching issued invoice identity, branch and sale date. Completed POS sales are represented once by Billing. |
| E-commerce fulfillment | Native online order ledger and reservation comparisons, invoice links after dispatch, active reservations and pending payment submissions. |
| Purchase receipts and invoices | Native receipt links using tenant, branch and order identity, receipts awaiting a supplier invoice and purchase invoices with current balances. |
| Accounting source postings | Pending, failed and posted statuses for authorized typed sources and missing or inconsistent journal references. Authorized catch-up and historical acknowledgement remain in Accounting and require explicit operator review. |
| Payroll and Accounting | Scoped Payroll events matched to captured Accounting source postings and journals, plus active salary statements with outstanding amounts. Events without a source can include pre-commencement items and are shown for review. |
| CRM attribution | Persisted opportunity-to-quotation links, related Billing invoices and issued invoice relationships. |

ERP Health is read-only. Links open the native reports and review tools, where their own permissions still apply.

## Tables, routes and activation

The additive migration is `2026_11_28_000002_create_erp_purchase_requisitions.php`. It creates `erp_purchase_requisitions` and `erp_purchase_requisition_lines`. Composite foreign keys constrain warehouse, item, supplier and converted Purchase order references to the correct tenant and location. Unique constraints protect request keys and conversion links.

All routes are under `/admin/business/{tenant}/erp`.

| Method and suffix | Workspace |
| --- | --- |
| GET `/`, GET `/api/dashboard` | Dashboard and JSON, with `from`, `to` and `year` |
| GET `/approvals`, POST `/approvals/{kind}/{record}` | Pending/history and HR decisions |
| GET `/health` | Integration Health and JSON via `Accept: application/json` |
| GET `/procurement` | Warehouse plan and supplier order history, also available as JSON |
| GET or POST `/requisitions` | Scoped list and requisition creation |
| GET `/requisitions/{record}` | Requisition detail |
| POST `/requisitions/{record}/convert` | Authorized conversion to a native Purchase order draft |

Run these commands in an approved release or an isolated verification copy after the earlier phases' migrations have been applied. Enable ERP through the Platform Module Manager afterward. Select the business and branch in the workspace.

PowerShell

```powershell
Set-Location D:/xampp/htdocs/billsoft
php artisan migrate --path=database/migrations/2026_11_28_000002_create_erp_purchase_requisitions.php
php artisan optimize:clear
php artisan route:list --path=erp
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
php artisan migrate --path=database/migrations/2026_11_28_000002_create_erp_purchase_requisitions.php
php artisan optimize:clear
php artisan route:list --path=erp
```

The initial ERP delivery uses the existing Bootstrap and Blade assets and the Inventory line editor. The Phase 13.1 release and scheduler commands appear below.

## MKM Demo Retail browser verification

1. Use an isolated copy with two businesses. Grant ERP alone for **MKM Demo Retail**, then add Billing, Inventory and Purchases. Inspect the sidebar, dashboard JSON, direct routes and the other business. Switch between the Main branch and All branches. Repeat with a branch-limited Manager, an Accountant and a Cashier.
2. Complete a POS sale and an online dispatch that issues a Billing invoice. Check one invoice per sale, separate online order values, posted Accounting totals, an out-of-range invoice, and current balances. Repeat with Payroll and Accounting grants removed and restored.
3. Submit leave and an attendance correction. Review under another authorized membership. Check same-user denial, duplicate and stale decisions, preserved source audit and unassigned-branch denial. Open the native Expense and Payroll review actions with authorized roles.
4. Review a partial purchase delivery, a held storefront quantity and an in-transit transfer in Procurement Planning. Receive the transfer and verify the projected quantity. Convert a reviewed requisition twice and inspect the single Purchase draft. Review supported Integration Health cards and source links.
5. Remove ERP, verify the independent source modules, then restore ERP and reopen an existing requisition. Repeat with a short subscription term. Exercise keyboard use, responsive layouts, and unauthorized JSON requests on the verification copy. Record outcomes in the final QA register.

## Phase 13.1 workspaces

### Budgets and cost centers

Create a branch cost center in the selected branch. Owners and Business Admins can create a business-wide center in **All branches**. Codes are business-unique. A parent must share its center's scope. A responsible operator must be an active Workspace membership with access to that branch, or have business-wide access for a business center. Deactivate centers to retain referenced records and their audit history.

Prepare a draft revision for a center and annual financial year. The visible Accounting fiscal month takes precedence over the ERP fallback. The plan stores its dates, so later fiscal calendar changes preserve historic windows. Enter annual, quarterly or monthly amounts in integer paise. Annual and quarterly amounts are divided over the 12 or 3 applicable months, assigning one extra paise to each earliest month until the remainder is exhausted. A category can map to a posting account or a more specific Expense category. Assigned actuals match the specific Expense category first, then an account-only category. Any remaining assigned lines appear as **Unmapped posted costs**.

The preparer submits a draft. A different Owner, Business Admin or Accountant approves or rejects it with a reason. A finance operator activates an approved version. Activation supersedes the previous active version in one transaction and retains both histories. Withdraw an unused draft or approved revision before preparing its replacement. Budget actions post zero journals.

Actual expenditure uses signed **posted Accounting expense lines** by journal date. The **Posted cost allocations** report lists the visible line IDs and assignments. An authorized finance operator can assign a whole line to one center in the same branch scope. Unassigned lines, including a reversal awaiting assignment, appear as **Unallocated**. Expense documents and their payments contribute through the applicable posted cost lines. Totals reflect the visible ledger when individual source modules are restricted.

Open Purchase commitments use explicitly assigned, confirmed or partially received Purchase order lines. ERP multiplies the GST-exclusive line total by the unreceived quantity divided by ordered quantity, using the native half-up ratio in paise. The window uses the order date and open quantities reflect current source state. Drafts, cancelled orders and received quantities contribute zero. ERP reports planned, posted actual, open commitments, remaining after actual, and remaining after commitments separately. Planned less actual gives favorable or unfavorable variance. Utilization is actual divided by plan, with an unavailable percentage for a zero plan. Warnings use the configured utilization threshold. Hard enforcement inside authoritative source transactions remains deferred.

### Projects and tasks

Create a project in the branch where the team works. Select an active Workspace manager and add eligible members of that branch. A project can reference a permitted existing customer, cost center and approved budget revision for that center. **Assigned projects**, **My tasks**, and the project **List** and **Board** share the same membership scope. Both task views provide keyboard-operable status and progress controls. Project managers can add milestones, reassign work and maintain the team. Reassign open work before removing a member.

A project can move from Planned to In Progress or Cancelled, and from In Progress to On Hold, Completed or Cancelled. On Hold projects can resume or be cancelled. Tasks normally move from To Do to In Progress, then to Blocked, To Do, Done or Cancelled. Blocked tasks may resume or be cancelled. Every prerequisite must be Done before a dependent task finishes. Project and milestone progress use the rounded mean of non-cancelled task percentages. An empty set shows 0%, and a completed task contributes 100%. The ERP completion setting can require all tasks to be Done or Cancelled.

Project teams can comment and upload PDF, JPEG and PNG documents up to 4 MB. The download checks the effective ERP grant, tenant, branch and visibility of the project and task. Private storage uses random directory keys and hashed names. Authorized operators can link one existing same-branch CRM activity to one project task and open it in native CRM. CRM remains the owner of its activity record.

An issued invoice is attributed to at most one project. Credits follow that invoice and may also be linked explicitly to the same project. Authorized finance users can link quotations, expenses, purchases and journals. Explicit posted cost lines are the only source of recognized project cost, and each line can contribute to one project. The same line can have a cost-center attribution as a separate reporting dimension. Project summaries distinguish quotation value, taxable issued and credited amounts, visible posted revenue and credit lines, tracked costs, approved budget and current receivables. Contribution after attributed costs describes the tracked subset. Authoritative profitability remains unavailable without full attribution. Completing a task or project leaves source financial documents unchanged.

### Assets and depreciation

Create a category, then register an asset in its branch. Employee, supplier, purchase and acquisition journal references require the appropriate native grant, permission and branch scope. Use asset lifecycle actions to record maintenance, warranty, condition, status, assignment and branch or location transfers. Cross-branch transfers require business-wide access and clear the employee assignment. Transfer, maintenance and disposal events preserve acquisition data. Disposed assets remain in the register.

Depreciation uses straight-line completed months. A first-of-month commencement includes that month. A later start waits until the following month. Exclude the disposal month. Divide acquisition cost less residual value by useful life in months. Assign one extra paise to the earliest periods until the remainder is exhausted. Total depreciation is capped at the depreciable amount and book value stays at or above residual value. Review records preserve the branch at period end. A transfer or disposal date must follow the end of the latest reviewed month.

A finance operator reviews a positive charge. A second authorized Accounting operator posts it to an expense account and an active **Accumulated depreciation** asset account. The balanced native journal uses the original month-end date and the durable source erp_depreciation with the review ID. Repeating the request returns the existing journal. Closed, locked, missing and pre-commencement periods reject posting. For catch-up, use the original period after an authorized Accounting administrator opens it. The schedule and operational reviews remain available with ERP alone. Statutory and tax depreciation are outside the scope of this calculation.

Registration preserves acquisition accounting. For disposal, ERP retains date, proceeds, reason and calculated book value. An authorized Accounting operator reviews acquisition recognition, agrees operational depreciation with the ledger, and posts the supported manual disposal journal with the period and source references. Automated disposal posting and automatic reconciliation repairs remain deferred.

### Enterprise Reports and CSV

Dates and financial year narrow the selected workspace. Use the report-specific branch, warehouse, department, project, category and status filters. Timestamp reports use India business date boundaries. Pagination, JSON and streamed CSV share the same source queries and permissions. CSV text uses existing formula protection. Money is in paise.

| Report | Calculation |
| --- | --- |
| Branch performance, sales trends and customer purchasing | Issued Billing invoice amount excluding tax less dated credits. POS and E-commerce contribute through the same Billing invoices. |
| Product profitability | Issued product lines less credits and recorded invoice-line stock costs. Physical returns restore cost by movement date, independently of Billing credit dates. Missing sale movements leave margin unavailable. A warehouse filter uses original sale movements for attribution. |
| Inventory turnover and slow movement | Net recorded stock sale cost divided by the average of opening and closing stock value from Inventory movements. A nonpositive denominator leaves the ratio unavailable. Slow-moving stock is positive now with no sale movement in the window. |
| Procurement and suppliers | Orders in the window by order date and current status. Supplier metrics count orders with targets, completed orders and completion by target. |
| Receivables and payables | Current outstanding invoices dated in the window. Customer aging uses due date or invoice date, and supplier aging uses invoice date. Historical balance reconstruction is outside scope. |
| Expenses, budgets and cost centers | Visible posted signed cost lines, active budget comparisons and unallocated expenditure. Budget windows use the whole monthly plan for any selected partial month. |
| Project financial and progress | Financial events by source date with current receivables. Project progress filters by target date and task progress uses task due date. |
| Assets, maintenance and depreciation | Acquisition date, maintenance event date, calculated charge by month-end and calculated book value at the window end. |
| Payroll, CRM and E-commerce | Active finalized employer costs by Payroll period, CRM win rate over closed won and lost opportunities, and current online fulfillment for orders created in the window. |

### Approvals, Integration Health and reminders

ERP adds budget decisions and eligible POS approvals. POS uses its native service to verify the quote's open shift and counter, and ERP rejects self-review and repeat decisions. The Inbox links to Purchase requisition conversion, native order drafts and reviewed depreciation posting. Inventory adjustments remain source actions and project state transitions are recorded in ERP. Existing Expense, HR and Payroll permissions, approval limits and source audits still apply.

Integration Health reads requisition orders, project link identities, allocated and unallocated posted costs, asset acquisition references and reviewed depreciation alongside the existing source checks. Operators follow the review links to Accounting or ERP. ERP records mismatches for review and leaves history intact.

**ERP Reminders** reuses in-app notifications with a tenant, branch, membership and occurrence ledger. The command checks effective grants and active Workspace scope under the tenant lock. The inbox rechecks current permissions when displaying or marking alerts. The platform-wide notification feed excludes these records. Previews contain generic labels without financial amounts or names. ERP schedules pending review, budget threshold, procurement, project, task, maintenance, warranty, depreciation and reconciliation reminders. Approval and reconciliation alerts can recur on a later day while unresolved. Date-based reminders use the recorded occurrence.

Run Laravel's scheduler once per minute. erp:reminders runs at minute 15 of every hour with a 60-minute overlap lock. Use one scheduler instance or shared cache for multi-host locks. The command runs synchronously and requires no queue workers or external delivery. Expect runtime to grow with active eligible tenants, memberships and branches. Check runtime against the hourly interval on representative data in release rehearsal.

### Settings and schema

Owners and Business Admins configure the dashboard window, budget fiscal start fallback and warning percentage, procurement view, project and asset prefixes, task completion requirement, asset useful life and reminders. Settings are validated and audited per business. Platform grants and source permissions are applied independently.

The additive migration 2026_11_28_000003_create_erp_operations.php adds these tables.

| Work area | Tables |
| --- | --- |
| Budgets | erp_cost_centers, erp_budgets, erp_budget_revisions, erp_budget_allocations, erp_cost_allocations, erp_commitment_allocations |
| Projects | erp_projects, erp_project_members, erp_milestones, erp_tasks, erp_task_dependencies, erp_project_links, erp_project_comments |
| Assets | erp_asset_categories, erp_assets, erp_asset_events, erp_depreciation_periods |
| Shared | erp_attachments, erp_audit_events, erp_settings, erp_reminders |

| Routes under /admin/business/{tenant}/erp | Workspace |
| --- | --- |
| GET /budgets and /budgets/{record}. POST /budgets, /budgets/{record}/revisions and /budgets/{record}/transition/{action}. | Plans and revisions |
| POST /cost-centers/{record?} and /cost-centers/{record}/allocate. | Cost centers and assignments |
| GET or POST /projects. GET /projects/{record}. POST /projects/{record}/{action} and /projects/{record}/tasks/{task}/{action}. | Projects, tasks and teams |
| GET or POST /assets. GET /assets/{record}. POST /assets/categories and /assets/{record}/{action}. | Asset register and events |
| GET /depreciation/{record}. POST /depreciation/{record}/post. | Reviewed depreciation and Accounting |
| GET /attachments/{record}. | Authorized private download |
| GET /reports and /reports/export. | Paginated HTML, JSON and CSV |
| GET or POST /settings. GET /reminders. POST /reminders/{record}/read. | Settings and in-app reminders |

### Phase 13.1 release and verification

Run the following for an approved release after the earlier business migrations. Grant ERP through **Subscription Plans → Modules** or **Businesses → Business Details → Business modules**. Select the business and branch in Workspace. Grant each relevant source module independently.

PowerShell

```powershell
Set-Location D:/xampp/htdocs/billsoft
& D:/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_28_000002_create_erp_purchase_requisitions.php
& D:/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_28_000003_create_erp_operations.php
& D:/xampp/php/php.exe artisan optimize:clear
& D:/xampp/php/php.exe artisan route:list --path=erp
& D:/xampp/php/php.exe artisan schedule:list
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_28_000002_create_erp_purchase_requisitions.php
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_28_000003_create_erp_operations.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --path=erp
/d/xampp/php/php.exe artisan schedule:list
```

The complete frontend build is staged at `storage/app/private/erp-build-phase13-1`. Its 15 manifest keys and 18 referenced files include CMS, admin, POS, Quotations, CRM and E-commerce. Deploy the manifest and assets together. The active build manifest was unchanged during staging. To reproduce the build, run `npm.cmd run build -- --outDir storage/app/private/erp-build-phase13-1` in PowerShell or `npm run build -- --outDir storage/app/private/erp-build-phase13-1` in Git Bash.

For verification from this workspace, use `powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/Support/verify-erp.ps1 -Check focused`. The runner also accepts `erp`, `routes`, `schedule`, `command` and `contact`. It selects in-memory SQLite, a fresh configuration-cache path and a private compiled Blade directory. It verifies the effective configuration before loading application providers. Child processes inherit these settings. The repository's test-directory ignore rule keeps the runner and test sources local.

### MKM Demo Retail Phase 13.1 browser verification

1. Repeat the initial module, business and branch checks with a second isolated tenant. Try owner, Business Admin, manager, accountant, staff and cashier. Check direct report, export and attachment URLs across entitlement loss and reactivation.
2. Prepare and activate two revisions with different operators. Allocate an expense and a partially received purchase line. Reconcile exact paise, unallocated costs, reversal lines and variance with the native records.
3. Assign project members and establish milestones and task dependencies. Use keyboard controls in list and board views. Exercise private files, branch scope and the linked CRM activity. Inspect project costs and revenue against Accounting.
4. Register and transfer an asset, change maintenance and warranty dates, review depreciation and post as a different operator. Test locked periods, authorized catch-up and the manual disposal workflow.
5. Reconcile reports against native data. Review approval actions, reminder deduplication, confidential-data isolation, CSV, responsive layout and accessibility.

MySQL migration, simultaneous transactions, performance, representative financial reconciliation and browser acceptance remain in the final QA register. Shared database scalability remains Phase 15. Comprehensive manual QA remains Phase 16.
