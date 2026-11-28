# Business CRM

CRM uses the existing Workspace, branches, customers, quotations, invoices, orders, and storefront identities in the shared MKM Suite database. Phase 11.1 adds ticketing, storefront support, SLA monitoring, and CRM transaction reports.

## Access and activation

- A platform administrator grants `crm` and its required `customers` dependency through an eligible plan or direct business override. Existing tenants receive CRM only through a grant. A branch must be available for sales or activity writes.
- Owners and Business Admins manage CRM configuration, consent, campaigns, and targets, and can review records across their available branches. Selecting a branch scopes branch-based lists, reports, and actions to it.
- Managers work in their assigned active branch. They can assign eligible CRM users, manage branch sales and activities, and read scoped performance and targets. Owners and Business Admins reopen closed deals. Staff, Cashiers, Accountants, and platform-only users have no general CRM access by default.
- CRM writes recheck the grant, membership, and branch inside the existing business transaction. On expiry, eligible users with scoped history can review sales, activities, targets, and their existing inbox. Configuration, new writes, recipient preview and export, and reminder generation require an active grant.
- Billing, Quotations, POS, E-commerce, Accounting, and Expenses are optional. Each linked panel and action checks the source module’s entitlement and role. Campaign budgets stay in CRM. Record actual expense documents in Expenses.

## Leads, pipelines, and quotations

1. Select a branch and initialize CRM Settings as an Owner or Business Admin. This sets up the standard sources and sales stages once. Administrators can add sources, pipelines, and open stages, set their order and probabilities, and retire eligible configuration. The standard stages are New Opportunity, Qualification, Requirement Analysis, Proposal or Quotation, Negotiation, Won, and Lost.
2. Create a lead with contact details, source, priority, assigned user, estimated value, interests, tags, and next follow-up. Lists support search, filters, paging and CSV export. Matching normalized contact information within the accessible scope requires explicit confirmation. Review the matches before proceeding.
3. Progress the lead through the permitted states. A qualified lead can create a customer through `CustomerRecords` or link to an explicitly selected active customer. Optionally select a pipeline to create an opportunity in the same transaction. The lead retains its contact snapshot, reference, activity history and responsible operator. Conversion uses the tenant write lock and a stored request UUID. Replaying the same request returns the original result and another key cannot convert the same lead again. The customer record has no effect on storefront logins or Workspace membership.
4. Add an opportunity directly for an eligible customer or lead. The pipeline board supports drag-and-drop and a stage selector with keyboard operation. The server validates stage ownership, current version, branch permissions and the requested transition. Losing and reopening a deal require a reason. An active opportunity blocks retirement of its stage or pipeline. The stage audit preserves who moved it and why.
5. When authorized for Quotations, use the opportunity to start a standard customer quotation draft or link an eligible existing quotation. The draft can prefill the current customer and one eligible catalog item; add any other lines in Quotations. A durable association follows the original quotation and its revisions. CRM displays linked quote statuses and invoices through the existing permissions. Finalization, acceptance, rejection, draft conversion and issuance use the normal quotation and Billing workflows. Lead conversion, pipeline moves and marking a deal won do not post financial or inventory entries.

## Tasks, calendar, and customer profile

Activities can record calls, meetings, emails, inquiries, follow-ups, demonstrations, visits, notes, general tasks, and support conversations. Record the related lead, opportunity or customer, assignee, schedule, due time, priority and optional communication direction. The activity timeline shows assignment, rescheduling, cancellation and completion history. The weekly calendar and lists use IST, with activity timestamps persisted in UTC.

The existing customer detail page is the customer profile. Its existing contact, notes, Billing and quotation panels use their source permissions. CRM adds converted leads, opportunities, activities, follow-ups, tags, and communication preferences. It links to eligible POS sales and E-commerce orders, and to the Accounting statement where authorized. Activity attachments use the existing validated supporting-document rules and private local storage. Downloads resolve business and branch access before streaming.

### Scheduler and queue

Run Laravel `schedule:run` every minute in the target environment using cron or Windows Task Scheduler. `crm:reminders` runs every 15 minutes and writes to the CRM inbox. It covers lead and opportunity assignment, follow-ups within 24 hours, overdue tasks, expected closing dates within three calendar days, and support SLA thresholds. Assignment reminders are recorded with the assignment. The scheduled pass checks the current grant, branch, assignee membership, and a unique key for each subject, assignee, kind and occurrence. The inbox is scoped to the signed-in user. On an isolated database, run `php artisan crm:reminders` twice to verify that eligible reminders appear once. CRM in-app delivery needs the scheduler and no queue worker. Keep existing queues and schedules for the other modules in service.

## Segments, consent, and campaigns

- Create manual tags such as Retail and Wholesale, then assign them on the customer profile. The customer master retains its Individual and Business types. Dynamic segment rules use customer age, inactive status, tag, state, type, converted lead source, open opportunities, or open follow-ups. Sales-derived rules also require Billing history permission. Repeat identifies two or more issued invoices in scope. High value compares an INR threshold to issued taxable invoice value less linked credit note taxable value. These rules use eligible source rows at query time.
- Owners and Business Admins record each marketing channel permission and its source. The audit captures the operator, timestamp and resulting state, including withdrawals. Do-not-contact clears all marketing permissions. An order or customer import supplies no consent. Operational order notifications use their existing transactional workflows.
- Draft a campaign with a channel, segment, assigned team member, schedule, budget and notes. Move through allowed draft, scheduled, active, completed and cancelled states. Link leads or opportunities and review the actual current won deals attributed to the campaign. A deal is counted once per campaign. The recipient preview and CSV reapply the segment and require explicit channel consent, an active contactable customer, and a nonempty channel address. CSV fields are protected against spreadsheet formula evaluation. These are planning records and exports; campaign delivery, delivery-rate reporting and unsubscribe automation are future work.

## Sales targets and reports

Owners and Business Admins set monthly or calendar-quarter targets for a selected branch and salesperson. Monetary amounts use integer paise. Saving the same salesperson and period in the same branch updates that target. Count targets can track leads and opportunities created inside the IST period. Monetary achievement uses current won opportunities whose closing timestamp is inside the same period, attributed to their current assignee. Reopened opportunities leave the won total. Review monthly and quarterly rows independently because calendar periods overlap.

CRM reports filter current records by authorized branch, assignee, and date. Opportunity views also filter by pipeline. The report date filter uses lead/opportunity creation date and activity scheduled date. Lead conversion rate is converted leads divided by all leads in that cohort. The forecast sums each open opportunity’s value multiplied by its stage probability and rounded to paise. Reports show lead source, status and assignment, stage totals, won and lost deals, the top loss reasons, salesperson results, completed and overdue activities, and upcoming follow-ups. Lead, opportunity and activity records have scoped CSV exports. Target achievement and campaign attribution are available on their dedicated pages. Quotations and issued invoice revenue remain separately reported in their source modules.

The CRM dashboard shows monthly and quarterly target achievement separately, using the period containing today or the selected through date in IST. Each row combines matching branch and salesperson targets and their won deals closed by that date, with the last day of the period shown. A pipeline filter narrows the opportunity numerator. Targets cover the entire period for the selected users and branches. Customer Support tiles show open and unassigned tickets, overdue first responses and resolutions, and resolutions recorded in the last seven days. Branch, assigned user, and ticket creation dates scope those tiles.

### Attribution and retention

- **Quotation and invoice attribution** requires authorized CRM, Billing reports, and Quotations reports. The date filter selects opportunities by creation. Open pipeline value uses current open deals, and weighted value applies stage probabilities. Won opportunity value comes from current won deals. Quoted value including GST uses the latest numbered revision in each linked family. Draft invoices have a separate count. Each issued invoice contributes once through an unambiguous quotation link. Issued revenue in this report is invoice taxable value, and net issued value deducts taxable credits from those same invoices. The separate unattributed pool uses invoice dates and branch scope and includes issued invoices lacking an unambiguous quotation relationship. Assignee and pipeline filters apply to opportunities. Accounting remains the source for ledgers and posting dates.
- **Customer retention** requires authorized CRM and Billing reports. The current period is the selected inclusive IST range, defaulting to the last 30 days, and the prior period is the immediately preceding equally long range. The cohort comprises customers with at least one issued invoice in branch scope by the current end date. Billing, POS and storefront purchases count through the same invoice ID. Drafts are excluded. Subsequent credits are separate documents and leave historical purchase events counted. Active customers purchased in the current period. Inactive customers in the cohort did not. First-time customers made their first scoped purchase in the current period. Repeat customers purchased both before and during it. Returned customers purchased in the current period and before the prior period, with no prior-period purchases. Repeat rate divides repeat customers by current active customers. Retention divides customers active in both windows by prior-period active customers. A zero denominator displays an empty rate. Customer rows show the first and last purchase and each window’s purchase count. Both reports have authorized formula-safe CSV exports.

## Customer support

Owners and Business Admins initialize the nine configurable categories and four priority SLA defaults in **Support categories and SLA settings**. Enable Workspace support and, separately, storefront ticket creation. Choose a default assignee and escalation recipient. The default is applied only when that user can operate in the ticket branch. Otherwise the new ticket is unassigned. Categories can be retired while preserving their historical references. Changes to settings apply to new tickets.

Owners and Business Admins manage tickets across branches in their Workspace scope. Managers handle tickets in their assigned active branch. Staff, Cashiers and Accountants have no general support access through their default roles. New Workspace tickets require a selected active branch and an existing customer. Authorized staff can link an eligible order or invoice from the same branch and customer. Source screens continue to authorize return requests, invoices, payments, credits, and refunds. Ticket writes only affect the support domain and CRM inbox.

1. A ticket begins Open or Assigned. Assign or reassign an eligible user, start work, record a customer-facing response or internal note, and move to Waiting for Customer or Resolved as appropriate. A customer reply in Waiting for Customer puts the ticket In Progress. Staff close a resolved ticket or reopen a resolved or closed ticket with a reason. Status and routing changes use optimistic versions and auditable events. Creation requests use a durable tenant-scoped UUID and payload fingerprint under the business lock.
2. Ticket conversations persist a separate kind for the opening message, customer reply, public staff reply or internal note. Storefront pages query only customer-visible messages. The actor is derived from the signed-in agent or storefront identity. Messages render as escaped text. Up to 4 MB per PDF, JPEG or PNG attachment is validated and stored on the private local disk. The download checks the ticket and message scope before streaming with an opaque safe filename. Storefront writes are rate-limited by IP and store identity.
3. Storefront customers use **Account → My Support**. They can select an order from their own current storefront account or open a ticket without an order, including a customer whose identity has no master customer link. The ticket uses the existing verified link when present. Tenant, identity and order ownership are checked independently of contact information. Guest tracking credentials grant no ticket access. The customer sees ticket status and public messages and can reply to open obligations.
4. Losing CRM, disabling support, or disabling storefront intake stops new tickets as applicable. Authorized Workspace users retain existing ticket history, assignment and active conversation, plus progress, resolution and closure of existing obligations. Reopening, priority changes, new escalation and support SLA scheduling require active CRM and support. Existing assigned storefront identities can still read or reply on their own open tickets while the tenant remains publicly available, including through an E-commerce entitlement lapse. Completed tickets preserve their conversation and attachments. Existing CRM rules continue to govern unrelated operations.

### SLA and support reports

First response and resolution deadlines are elapsed calendar minutes from creation, stored in UTC and displayed in IST. There are no pauses during Waiting for Customer. A reopened ticket retains both original deadlines and its original first response. The previous resolution and its SLA outcome stay in the event history. The next resolution is timed from original creation. Only the first customer-facing staff reply satisfies first response. Changing a priority leaves existing deadlines intact.

The scheduler adds an upcoming reminder within one hour and an overdue reminder after the deadline when a milestone is still open. It notifies eligible assignees or falls back to the configured escalation recipient. On the first overdue pass with an eligible escalation recipient, it records the escalation once per ticket and milestone. There is no external messaging. Manual escalation reasons and actor are audited.

Support reports group the ticket creation cohort by status, category, priority, branch, or assignee. Queue filters include overdue response, overdue resolution, escalated, reopened, owned and unassigned tickets. Average durations include only observed first responses or current resolutions. SLA denominators include observed outcomes and missed deadlines, plus tickets resolved without a public reply for first-response performance. Open tickets with time remaining and no outcome are pending. Historical outcomes are retained on the ticket timeline. Filtered CSV rows contain first response and resolution timestamps and deadlines without private messages or paths. The customer profile includes linked support history.

## Database and routes

The additive migration is `database/migrations/2026_11_27_000008_create_business_crm_tables.php`. Business ownership, branch scope and membership references use composite keys where applicable. Indexed filters support record lists, assignment, activity due dates, target periods, and idempotent reminders. There is no data backfill or automatic CRM grant.

| Area | Tables |
| --- | --- |
| Directories | `crm_lead_sources`, `crm_pipelines`, `crm_stages` |
| Sales | `crm_leads`, `crm_lead_events`, `crm_opportunities`, `crm_opportunity_events`, `crm_opportunity_quotes` |
| Activities and inbox | `crm_activities`, `crm_activity_events`, `crm_reminders` |
| Customer relationships | `crm_customer_tags`, `crm_tag_assignments`, `crm_customer_segments`, `crm_communication_preferences`, `crm_consent_events` |
| Campaigns and targets | `crm_campaigns`, `crm_campaign_links`, `crm_campaign_events`, `crm_sales_targets` |
| Phase 11.1 support | `crm_support_settings`, `crm_support_slas`, `crm_support_categories`, `crm_support_tickets`, `crm_support_messages`, `crm_support_events` |

The additive Phase 11.1 migration is `database/migrations/2026_11_27_000009_create_crm_support_tables.php`. It creates the support tables and a nullable scoped `ticket_id` on `crm_reminders`. The Phase 11 migration remains the prerequisite.

The Workspace prefix is `/admin/business/{tenant}/crm` and route names use `admin.business.crm.*`. `routes/business_crm.php` registers the dashboard, `/reports`, `/leads`, `/opportunities`, `/pipeline`, `/activities`, `/calendar`, `/reminders`, `/segments`, `/campaigns`, `/targets`, and `/settings`, with nested record, export and action routes. The Workspace sidebar shows eligible links. Campaigns and settings require active CRM configuration access. The existing customer and quotation URLs host the profile and handoff.

`/support` includes the queue and dashboard, reports, export, creation, settings and categories, conversation, authorized downloads, and ticket actions. `/reports/attribution` and `/reports/retention` accept `format=csv`. The storefront registers ticket list, create, detail, reply and attachment routes under `/shop/{slug}/support`.

Implementation files are grouped in `app/Services/Crm`, `app/Http/Controllers/Admin/Crm`, `resources/views/admin/business/crm`, `resources/js/admin/crm`, and `routes/business_crm.php`. Shared changes are in the Workspace routes and scheduler, module registry, admin navigation and asset loader, and existing customer and quotation controller and view files. The focused additions are `tests/Feature/Admin/BusinessCrmTest.php` and `tests/js/crm-pipeline.test.js`.

## Local activation and frontend assets

Run these commands after configuring a disposable local database that has already received Phases 1–10.1. Skip the Phase 11 base migration command if it has already been applied. Use `npm run dev` in a separate terminal for local development. The staged production build contains the entrypoint manifest and its complete asset graph. Deploy the manifest and assets together to the approved release’s `public/build` during a release rehearsal.

### PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000008_create_business_crm_tables.php
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000009_create_crm_support_tables.php
& D:\xampp\php\php.exe artisan optimize:clear
& D:\xampp\php\php.exe artisan route:list --name=admin.business.crm
& D:\xampp\php\php.exe artisan route:list --name=shop.support
& D:\xampp\php\php.exe artisan schedule:list
npm.cmd run build -- --outDir storage/app/private/crm-build-phase11-1
```

### Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000008_create_business_crm_tables.php
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000009_create_crm_support_tables.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --name=admin.business.crm
/d/xampp/php/php.exe artisan route:list --name=shop.support
/d/xampp/php/php.exe artisan schedule:list
npm run build -- --outDir storage/app/private/crm-build-phase11-1
```

## MKM Demo Retail browser workflow

1. Grant Customers and CRM to the disposable Demo Retail business. Sign in with an Owner or Business Admin account, select Demo Retail and its retail branch, then initialize defaults in CRM Settings.
2. Enter two similar leads to review the duplicate warning. Progress one to Qualified, convert it to a new or existing customer with an opportunity, then retry the same request and verify that only one conversion exists.
3. Move the opportunity on the board using drag-and-drop and the keyboard-accessible selector. Record a loss reason, reopen the deal, and mark it won. Compare its totals with CRM Reports and confirm unchanged Billing and Inventory counts.
4. Grant Quotations and Billing to exercise the optional handoff. Create and separately link eligible quotations. Follow a revision, accepted offer and linked draft in the existing Quotations and Billing routes. Verify the workflow when the source entitlement is removed.
5. Schedule and complete a follow-up, review the calendar and private attachment, and run the reminder command twice. Switch to a Manager in a different branch and to an Accountant to verify record, export, attachment and financial-panel permissions.
6. Assign a tag, create a segment, record and withdraw marketing consent, and compare the campaign preview and CSV after each change. Compare monthly and quarterly targets against the won deals and lead counts for the selected salesperson. Use test contacts and a non-delivering mail setup.
7. Enable Workspace and storefront support. Open a ticket with an order as a test customer. Assign the ticket, upload a staff-only note and a customer-facing reply, and check conversation and file visibility from two accounts and branches. Record closure and reopening. Compare SLA timestamps and run `crm:reminders` twice after a due threshold.
8. Compare the attribution report with a revised quote, invoice draft, issued invoice and credit. Compare retention counts across two equal windows using issued Billing, POS and storefront purchases.

## ERP project tasks

Authorized operators can link one existing same-branch CRM activity to an ERP project task. ERP shows the link only with current CRM entitlement and native workspace access. Manage the activity's dates, status and history in CRM. [Business ERP](business-erp.md)

## Payroll commission review

Owners and Business Admins with Payroll, CRM, Billing, Quotations and Accounting access can review commission candidates from a won opportunity, linked quotation family and issued invoice. The assigned salesperson must link to an employee through an active business membership. Payroll uses taxable invoice sales less credit notes as the eligible amount. Opportunity and quotation values are estimates. A review records the explicit amount, operator, reason, source links and applicable credits. Each invoice supports one active claim. Source changes before finalization require claim withdrawal and new review. A finalized claim remains part of the original approval history. [Business HR and Payroll](business-hr-payroll.md)

## Known limitations and deferred verification

- Support uses elapsed-time SLA and one configured escalation recipient that must qualify for the ticket’s branch. The current Workspace role model grants support operations to Owners, Business Admins and assigned-branch Managers. Customer support notifications are in-app for Workspace users, and customers see replies in My Support.
- The attribution report leaves invoices with no unique quotation relationship unattributed. Retention uses the scoped customer master ID on the issued invoice. Targets share tenant membership user IDs for future HR linkage.
- Campaign setup has one assignee and one segment per campaign. Recipient downloads evaluate current consent. External bulk delivery, unsubscribe automation, SMS, and WhatsApp integrations remain future enhancements. Browser and production-volume verification, MySQL migrations and concurrency, and deployment rehearsals are in the deferred register. [Deferred final QA checklist](final-qa-checklist.md)
