# Business data context and customer ownership

Each customer belongs to one business through `tenant_customers.tenant_id`. The directory is shared across that business's branches so a repeat customer can use the same record at different locations. The customer row has no branch ID. Agency client projects, leads, and public CMS contact messages use their existing data models.

## Resolving the workspace

Business module routes use `RequireSelectedBusiness` to match the URL tenant to the active, explicitly selected membership. `BusinessWorkspace::dataContext()` reuses the existing branch selector and requires an eligible active branch for restricted memberships. A missing or stale selection can fall back to another eligible branch. With no eligible branch, restricted users cannot enter a data module. Owners and Business Admins can use business-wide records with All Branches selected or with zero configured branches.

## Scoping records and writes

- For business-wide models such as `TenantCustomer`, start list, detail, and write queries with `BusinessDataContext::businessRecords()`. Create through the returned tenant relationship so the server sets `tenant_id`.
- For a future model that stores both `tenant_id` and `branch_id`, use `branchRecords()` for reads. It limits the query to the selected active branch or to the business's active branches in All Branches. Use `requireBranch()` to obtain a concrete branch for writes and copy its ID from the validated context. Constrain future `(tenant_id, branch_id)` references to the matching tenant and branch in the database.
- Use `BusinessWorkspace::writeData()` for writes that must serialize with workspace access changes. It locks the selected tenant and membership and resolves a fresh context. Reapply the module policy before accessing or modifying a record inside the transaction.
- Future invoices, POS sales, payments, and other branch-specific records can reference the business-wide customer using `(tenant_id, customer_id)`. The unique `(tenant_id, id)` key on `tenant_customers` supports same-business foreign keys.

## Customer permissions

| Role | Read and search | Create | Edit | Change status |
|---|---|---|---|---|
| Owner or Business Admin | Full | Yes | Yes | Yes |
| Manager | Full | Yes | Yes | |
| Accountant | Full | | | |
| Cashier | Contact view | Contact fields | | |
| Staff | | | | |

The cashier view includes the customer code, name, type, company, mobile, email, and status. It excludes tax IDs, secondary contact fields, addresses, and notes from query results. Cashier search uses name, code, mobile, and email. The full customer search also uses alternate phone and GSTIN.

Customer codes use a per-business sequence. Allocation and creation occur in one transaction, backed by a unique `(tenant_id, code)` key. Customer details are excluded from generic platform activity logs.

PAN and GSTIN are optional. The module checks their structure and compares a supplied PAN with the PAN segment of a PAN-based GSTIN. Structure checks do not establish that an identifier was issued or remains active. [Income Tax Department PAN reference](https://incometaxindia.gov.in/Documents/MOP_Volume_II.pdf) · [CBIC GST registration rules](https://cbic-gst.gov.in/pdf/15102020_CGST-Rules-2017-Part-A-Rules.pdf)
