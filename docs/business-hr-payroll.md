# Business HR and Payroll

Phase 12.1 adds Payroll to existing HR administration, attendance, leave, self-service and reporting. Accounting and commission review reuse their existing module permissions.

## Module access and roles

The Platform Super Admin Module Manager offers separate `hr` and `hr_payroll` grants through subscription plans and business overrides. Payroll requires effective HR access. HR can operate independently. Neither migration nor deployment grants Payroll to any business. Subscription expiry, denial or loss of HR blocks workspace navigation, administration, JSON endpoints, employee self-service, general reports, CSVs and PDF downloads. Owners, Business Admins and branch-authorized Accountants can settle or reconcile existing finalized obligations through the dedicated historical routes. Owners and Business Admins can reverse existing accruals and financial movements. Supplemental approvals, new financing disbursements and new runs require effective Payroll. Restoring a grant restores access to preserved records.

Workspace navigation, routes, the directory JSON endpoint, direct actions, CSV and private downloads require the effective HR grant and the appropriate role or record ownership. Write actions recheck access under the existing tenant write transaction. An expired plan grant or a denying override closes all HR entry points and preserves data. Restoring access returns the same records. Overrides follow the existing resolver's precedence over plan grants.

| Workspace role | HR access |
| --- | --- |
| Owner and Business Admin | Business-wide configuration, directory administration, confidential employee fields, private files, attendance and leave reviews, and reports. A selected branch scopes operational records. Select **All branches** for transfers and consolidated reporting. |
| Manager | Employee directory and core employment changes in the assigned active branch, attendance entry and correction review, leave review and scoped reports. Confidential fields, attachments, membership links and policy settings require an HR administrator. |
| Accountant, Cashier and Staff | **My HR** for an eligible linked employee, when enabled. |
| Platform-only user or storefront customer | Workspace access requires an active business membership. Employee self-service also requires an active employee link in the authorized branch. |

## Employee records and private files

Employee codes are normalized to uppercase and unique within a business. An employee can exist without a login. An Owner or Business Admin may link one active Workspace membership with access to the employee's branch. Each employee and membership can be linked at most once per business. Linking grants no Workspace role. Deleting a login removes its link while preserving the employee and historical actor IDs.

Departments and designations may be business-wide or branch-specific. Retire old options to remove them from new assignments while retaining historical references. Department managers must be active employees of the department. Reporting managers must be in the employee's branch. A reporting cycle is rejected, and direct reports and department management duties must be reassigned before transferring or suspending their manager.

The directory supports permanent, temporary, contractual, part-time and trainee employment. Statuses cover active, inactive, suspended, resigned and terminated. Each assignment, transfer or status change records a reason and an effective date between the previous change and today. A change that would rewrite recorded attendance or pending or approved leave is rejected. Joining dates are retained. Resignation and termination close the employment record.

Personal details, bank details, statutory identifiers, and employee-submitted contact corrections are encrypted at rest with Laravel's application key. Database backups need the corresponding key for authorized recovery. Lists, reports and directory JSON omit those fields. Employee photo and document uploads use the existing private supporting-document storage, with JPEG and PNG for photos and JPEG, PNG or PDF for documents up to 4 MB. Downloads enforce the effective grant, role, tenant, branch and exact employee/document relationship.

## Shifts and attendance

Shift schedules use India Standard Time, the same convention as Billing and CRM. Punches and scheduled timestamps are stored in UTC. Each work date uses the employee's effective employment record, shift assignment and branch holiday calendar.

- Create an effective-dated shift with scheduled start and end time, break, grace and weekly working days. An end earlier than start finishes the following calendar day. The work date is the shift's local start date.
- Assign shifts with inclusive dates and a matching branch. A successor closes the preceding assignment the day before the new start. Retiring a definition restricts future assignments while keeping existing schedules usable. Cancelling an unstarted assignment preserves its history. Enter a replacement to cover any resulting gap.
- Manual attendance records present, absent, half-day, holiday or weekly off where the schedule allows. An unrecorded day stays unrecorded. Authorized punches and manual attendance share one row per employee and start date.
- The employee clock accepts a server-generated check-in from four hours before start up to the scheduled end, and checkout up to four hours after end. Worked minutes are the elapsed whole minutes minus the scheduled break, with a floor of zero. Late arrivals beyond grace show the full minutes after scheduled start. Early departure shows minutes before scheduled end. An authorized operator may record overtime up to the worked minutes outside the schedule.
- A correction proposes a change to an existing attendance row. A separate reviewer can approve or reject it with a reason. Approval checks the original version and retains the previous fields in audit history. An operator must first create the attendance entry when both punches are missing.

The authorized `WorkCalendar`, `Attendance` and `Leave` services are the starting points for later integrations. Any device or external attendance interface needs its own scope and replay controls. The HR stage collects no device, biometric or location data.

## Holidays and leave

Business-wide and branch holidays exclude their dates from leave calculations. A request must fall within active employment, the employee's branch schedule and a range of up to 366 dates. The inclusive period excludes weekly offs and holidays. Each working day contributes two integer units, or one unit for a single-date half-day request.

Owners and Business Admins configure paid and unpaid types. Paid leave uses a calendar-year ledger of opening balances, one annual allocation, manually reviewed monthly accruals, carry-forward and signed adjustments. A carry-forward credits the lower of the prior year's positive balance and the configured limit. It can be recorded once after the prior year ends. Subsequent prior-year adjustments or approvals must preserve the carried amount. Unpaid leave has no paid balance requirement.

Overlapping requests are rejected while either request is pending or approved. Pending requests leave the ledger unchanged. Approval rechecks the paid balance and the configured overdraw policy. A separate authorized reviewer must enter a decision. Approval of full-day leave with conflicting worked attendance requires resolving the attendance first. Approved leave appears once per employee and work date in the attendance report. Full-day leave replaces an absence in the report, and half-day leave appears alongside any recorded attendance. Employees can cancel their own pending requests. An authorized independent reviewer can cancel approved leave, which returns the original units to their original years in new ledger events.

## Employee self-service and reporting

Turn on **My HR** in HR Settings and link an active Workspace member. There is a separate clock toggle. The portal uses the existing authentication and tenancy, with the employee identity derived from the selected business membership. It shows contact information, assigned shifts, upcoming holidays, attendance and corrections, leave requests and balances. Employees can submit corrections to contact details for administrator review. Approval updates the employee record only, with the proposed details encrypted and the employee version checked.

The dashboard queries active headcount by branch and department, recorded attendance today, employees with approved leave today, pending corrections and leave requests, and upcoming holidays. HR reports include the directory, department and branch summary, date-filtered attendance, late arrivals and early departures, approved overtime, leave utilization, and annual paid balances. Use date, employee, branch, department and status filters where applicable. Export authorized rows as CSV with the existing formula-injection protection. Historical attendance uses its recorded branch and effective department. Leave balances follow an employee on transfer. Branch managers can read the details of ledger events recorded in their scope.

## Schema and routes

| Additive migration | Tables |
| --- | --- |
| `2026_11_27_000010_create_business_hr_directory_tables.php` | `hr_settings`, `hr_departments`, `hr_designations`, `hr_employees`, `hr_employee_memberships`, `hr_department_managers`, `hr_employment_history`, `hr_employee_documents`, `hr_audit_events` |
| `2026_11_27_000011_create_business_hr_time_and_leave_tables.php` | `hr_shifts`, `hr_shift_assignments`, `hr_holidays`, `hr_attendance`, `hr_attendance_corrections`, `hr_leave_types`, `hr_leave_requests`, `hr_leave_days`, `hr_leave_balance_events`, `hr_profile_corrections` |

Business ownership and linked record keys use the shared database and tenant-scoped foreign keys. The migrations add tables without backfills. The 41 routes registered by `routes/business_hr.php` use the `/admin/business/{tenant}/hr` prefix and `admin.business.hr.*` route names.

| Workspace section | Paths under `/hr` |
| --- | --- |
| HR dashboard and directory | `/`, `/employees`, `/employees/export`, `/api/employees`, and nested employee form, write and file routes |
| Configuration | `/directory/departments`, `/directory/designations`, `/settings`, `/settings/leave-types`, `/settings/profile-corrections` |
| Attendance and calendars | `/shifts`, `/shifts/assignments`, `/attendance`, `/attendance-corrections`, `/holidays` |
| Leave and reporting | `/leave`, `/leave-balances`, `/reports/{report?}` with `format=csv` for an export |
| Employee portal | `/me` with nested clock, attendance correction, leave and profile correction actions |

HR writes run synchronously and need no new scheduled task or queue worker. Leave allocations, monthly accrual events and carry-forward are recorded by an authorized operator. Continue the existing E-commerce and CRM schedules and existing application queues.

## Local activation and frontend

Verify the database target before migration. For local verification, use a disposable copy that has received the prerequisite phases. Apply the HR migrations only if they have yet to be applied. Use the Module Manager to grant **HR** and **Payroll** for the chosen business after migration, then open Payroll Settings from the Workspace.

### PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000010_create_business_hr_directory_tables.php
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000011_create_business_hr_time_and_leave_tables.php
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_28_000001_create_business_payroll_tables.php
& D:\xampp\php\php.exe artisan optimize:clear
& D:\xampp\php\php.exe artisan route:list --name=admin.business.hr
& D:\xampp\php\php.exe artisan route:list --name=admin.business.payroll
& D:\xampp\php\php.exe artisan schedule:list
```

### Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000010_create_business_hr_directory_tables.php
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000011_create_business_hr_time_and_leave_tables.php
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_28_000001_create_business_payroll_tables.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --name=admin.business.hr
/d/xampp/php/php.exe artisan route:list --name=admin.business.payroll
/d/xampp/php/php.exe artisan schedule:list
```

Payroll uses the existing Blade and Bootstrap assets. The approved release at `storage/app/private/crm-build-phase11-1` contains CMS, admin, POS, Quotations, CRM and storefront assets. If a release rebuild is needed, stage the full build with `npm run build -- --outDir storage/app/private/hr-payroll-build-phase12-1`. Deploy the complete manifest and assets together.

## MKM Demo Retail browser verification

1. On a verification copy, grant HR for **MKM Demo Retail** and leave a second business ungranted. Select **Medinipur Main Branch**. Add a department, a designation and two employees. Link one to an existing Staff membership, assign a reporting manager and attach a test photo. Compare Owner, Manager and Staff file, directory and CSV access.
2. Create a weekday overnight shift and assign it to the linked employee. Enable **My HR** and its clock. Use a controlled test clock to check in before midnight and out the next morning. Review UTC storage, IST display, work date, break, grace, early departure, duplicate rejection and correction approval by another user.
3. Add a branch holiday and paid and unpaid leave types. Allocate a paid balance. Submit leave spanning a weekend and holiday. Approve and cancel it as a different authorized user. Compare the balance ledger, dashboard and CSV before approval, after approval and after cancellation.
4. Transfer an employee from **All branches** and inspect retained history. Check the original branch's historical attendance and the destination branch's current employee scope. Revoke and restore the module grant, and repeat using a lapsed subscription and another independently configured business.
5. Grant Payroll for MKM Demo Retail only. Configure salary components, a template, dated employee assignments and reviewed statutory eligibility. Add a pending attendance correction, verify it blocks review, resolve it, and calculate again.
6. Calculate and review a completed month. Switch to a different authorized approver and finalize. Verify the register, statutory and employer reports, Accounting journal, employee salary history and private A4 payslip. Attempt access as a different employee and from a different branch.
7. Record a partial salary payment and the remainder. Approve an advance request as another operator, record a completed disbursement and compare installment, recovery and repayment history. Review a won opportunity tied to an issued invoice with a credit note. Compare estimates to eligible net sales, then approve a reviewed commission.
8. Revoke Payroll and test the dedicated existing-obligation screens, forbidden private documents, direct JSON and CSV access. Restore the grant and verify continuity. Confirm period-lock rollback and Accounting catch-up on a test copy. [Final QA checklist](final-qa-checklist.md)

## Salary calculation and statutory review

Owners and Business Admins configure ordered components, effective-dated immutable template revisions and employee assignments. Retired templates and components remain available to historical assignments. Basic salary uses a fixed monthly amount. Other recurring lines use a fixed amount, a percentage of Basic, or, for eligible deductions and employer contributions, a percentage of gross earnings allocated over applicable assignment segments. Basis points express percentage rates, so 1,250 means 12.5%. Enter bonuses per run. A manually reviewed deduction replaces any recurring amount for the same component in that run. Commission requires its own approval and approved overtime uses a template's hourly rate. The fixed calculation bases prevent circular dependencies.

Amounts use integer paise and round half up per component and assignment segment. Gross earnings reflect joining, termination, assignment changes, overtime and reviewed additions. Unpaid leave and confirmed absence are shown as employee deductions, using the difference between each proration before and after unpaid units. Net salary is gross less employee deductions. Employer contributions are separate. Employer cost is gross less unpaid proration plus employer contributions.

Calendar-day proration divides by all days in the month and counts employed days, including weekly offs and holidays. Working-day proration uses effective HR shifts, weekly offs and holidays. For dates outside active employment, the first or last applicable shift and branch calendar project the monthly divisor. A day before joining or on or after the effective end of employment contributes zero payable units. A half day contributes one unpaid half-day unit. Approved paid leave covers the corresponding absence units. Unpaid leave contributes its own units and offsets overlapping recorded absence so it is deducted once. Missing attendance is left payable and flagged for review. Open clock records, pending attendance corrections, pending leave or conflicting approved leave block review. A working-day policy also requires an effective shift on applicable days. Only HR-approved overtime minutes are used.

Configure employee and employer EPF and ESI separately, and Professional Tax, salary TDS or other statutory components as applicable. Each configured statutory component requires effective-dated employee eligibility for the applicable work dates. Eligible amounts, including reviewed zero amounts, require an operator-entered basis, supporting reference, review date and reviewer. Unresolved eligibility or amounts block review and finalization. Reviewers determine the applicable rules for their establishment, employee, state and financial year. Statutory rates, thresholds and eligibility decisions are manual. Filing, challans, Form 16 and government integrations remain future work.

## Processing, payroll correction and settlement

The run moves from Draft to Calculated, Reviewed, Approved and Finalized. An Accountant can prepare and review assigned-branch payroll. Owners and Business Admins approve and finalize. Independent approval defaults to enabled and requires a different approver from the creator, calculator, reviewer and input or commission approvers. A linked employee cannot approve, finalize or settle their own salary. Recalculation invalidates prior approval. HR, salary, financing or reviewed-input changes require fresh calculation, review and approval. A business-wide run handles a mid-month branch transfer, and the final-period key prevents duplicate regular payroll across overlapping runs. After a run is finalized, the same scope may run the month for eligible employees who still lack regular payroll. Multi-branch snapshots require business-wide administrative access.

Finalization records immutable employee identity, period, attendance, salary inputs, reviewed statutory amounts, component and financial snapshots. The approval state remains separate from salary payment state. An operator records actual cash, bank transfer or enabled manually confirmed UPI payments with date, account and unique reference. Salary supports partial settlement, outstanding balances and payment reversals. The payment history records the operator's confirmation. Independent bank reconciliation remains in Accounting.

Reverse recorded settlements before reversing an accrual. Reversals use compensating sources and restore any eligible loan recoveries in the original transaction. An active supplement must be reconciled before reversing its original. For additional pay or a reviewed replacement after full reversal, propose a positive-gross supplement with original statement, reason and reviewed components. It requires approval and creates its own snapshot and obligation. Partial clawbacks of paid salary, negative-net adjustments, and reversing a disbursement with active collections are unsupported. Transaction dates must preserve the movement order of the obligation. Accounting period controls apply to posted financial movements.

## Employee self-service, advances and loans

Enable HR self-service and link an active employee to an active Workspace membership. My HR Payroll shows only that employee's finalized statements, private A4 PDFs, payments, outstanding salary, advances, loans, recoveries and repayments. Statement identity and salary figures come from the finalized snapshot. Current payment history and reversal flags are shown alongside it. PDF rendering uses the existing private Dompdf response. Documents omit bank numbers and statutory identifiers. Managers, regular staff and cashiers have no administrative payroll access by default, and storefront customer sessions cannot use My HR.

An employee or operator may request an interest-free advance or loan. A different authorized reviewer approves or rejects it. Disbursement is recorded separately after money has moved. Installments split principal deterministically, allocating remainder paise to the earliest periods. Finalized payroll collects the scheduled amount up to remaining principal. A reviewed lower or zero recovery partially collects or defers an installment. Arrears roll forward. Manual repayments and their reversals update the same movement history. An undisbursed request may be cancelled. To cancel a disbursement with collections, first reconcile the collections. Interest-bearing loans and live payments remain future enhancements.

## Reconciliation, commission and reporting

The dashboard reads payroll-period totals, run and approval status, outstanding salaries, financing and statutory balances from the database. Payroll Reports provides the register, salary histories, branch and department summaries, component breakdowns, payments, liabilities, advances and loans, recoveries, statutory and employer contributions, statutory settlements, commissions and linked Accounting sources. Apply date, employee, branch, department and status filters. CSVs use integer paise and escape spreadsheet formulas. Review journal and catch-up conventions in the Accounting guide. [Business Accounting](business-accounting.md)

Commission Review requires Payroll, CRM, Billing, Quotations and Accounting permissions. It uses active employee membership attribution, a won opportunity, its quotation family and a single issued invoice. Credit notes reduce recognized taxable sales. A reviewer selects and approves one claim per invoice. Source changes before finalization require withdrawal and a new review. Authorized commission reviewers can inspect approval history and source references. [Business CRM](business-crm.md)

The additive `2026_11_28_000001_create_business_payroll_tables.php` migration creates `payroll_settings`, `payroll_components`, `payroll_structures`, `payroll_structure_lines`, `payroll_assignments`, `payroll_statutory_rules`, `payroll_runs`, `payroll_financing`, `payroll_installments`, `payroll_recovery_reviews`, `payroll_commissions`, `payroll_inputs`, `payroll_statements`, `payroll_finalized_periods`, `payroll_lines`, `payroll_events` and `payroll_audit`. Workspace routes are grouped under `admin.business.payroll.*` in `routes/business_payroll.php`.

Payroll calculation, approval, recording, PDF rendering and authorized Accounting catch-up run synchronously. The release adds no Payroll scheduler or queue worker requirement. Existing CRM and E-commerce scheduler and queue requirements continue to apply.

Browser acceptance, target scheduler/queue operation, production-like migration and concurrency checks on disposable MySQL, and comprehensive manual QA remain deferred. Phase 15 covers hybrid tenancy and scaling. Phase 16 covers final QA, security and production readiness.
