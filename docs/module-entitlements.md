# Module entitlements and subscription access

Platform administrators assign modules to existing subscription plans or grant them directly in **Businesses → Business Details → Business modules**. Customers and Branches use server-side entitlements. Website CMS can be recorded as a commercial grant, and its routes and public sites continue to use the existing CMS rules.

## Effective access

1. The module must be implemented and the business must be active. Workspace routes also require an active membership, a valid branch for restricted members, and the operation’s role permission.
2. An explicit business grant or denial takes precedence over the subscription plan. A direct grant stays in effect until removed or disabled. A grant replaces the plan’s limit. A blank limit on a direct grant gives unlimited use.
3. Without an override, an eligible subscription grants the modules configured on its plan. Saving an empty module list makes that plan grant no modules.
4. Without managed subscription history, legacy workspace grants can supply the two previously working modules. An existing business may have a historical billing-only subscription alongside legacy access. Legacy CMS flags remain planning metadata.
5. Dependencies must also resolve as enabled. The plan editor checks the configured dependencies as a set, and the business editor checks the combined grants. Runtime checks cover later plan, date, or registry changes.

The supported limit is total customer records, including inactive customers. Creation checks the cap inside the same transaction that allocates the customer code. Editing, deactivation, and reads remain available when a business reaches its cap. The existing CMS page, storage, and lead limits remain planning fields.

## Subscription terms

The resolver uses the latest started subscription by start date and then ID. An undated historical term sorts before dated terms. A future renewal does not replace a current term until its start date. An explicitly expired, cancelled, or soft-deleted current term does not revive older grants.

- Active, due, and trial terms can grant access through their end date, inclusive, in the application timezone. A due balance within the term retains access. Pending and overdue terms, paused subscriptions, and inactive or archived plans grant no plan access.
- Monthly and annual entitlements without an explicit end date receive the configured plan duration or 30 and 365 days when saved. Previously stored recurring terms without an end date require an edit before they can grant access. Trial access ends at the earlier of the trial end and subscription end dates and requires at least one of those dates.
- A one-time purchase uses a lifetime plan or lifetime access type. Lifetime, complimentary, and contract terms can be open-ended or have an explicit end date. For a trial or contract without a plan, assign the needed modules as explicit business overrides. Use an assigned plan when the modules should automatically expire with the term.
- Renewal creates a new subscription term using the selected plan and carries forward the suspension flag. Recording a payment updates the existing billing totals. Access expiry is checked on each request. The existing payment, receipt, and subscription invoice records stay in the platform billing area.

## Compatibility

The migration grants Customers and Branches to businesses that already have a membership, branch, or customer record. New businesses start with essential workspace access and receive optional modules through a plan or manual grant. Once a started subscription has an explicit access type or a configured module plan, the legacy grants stop applying even if the term expires or a later term has no configured module plan. The Default Tenant uses its existing CMS access.

The dashboard, business settings, members, branch assignments, branch selector, and My Plan stay outside optional module gates. Disabling Branches prevents access to the branch directory and branch management actions. Assigned active branches can still provide context for other modules.

**Inventory** (`inventory`) is available independently of Billing and Customer Management. **Purchase Management** (`purchases`) depends on Inventory. Grant these through a plan or a business override for the selected business. Billing can operate independently and posts stock only when Inventory is effectively enabled and a tracked product is sold. [Inventory and purchase management](business-inventory.md)

**POS** (`pos`) requires Customer Management, Billing and GST Invoicing, and Inventory. It is available through an explicit grant or a subscription plan. If any grant expires or is disabled, POS posting stops and authorized users can still reconcile an open shift. Historical invoice, payment and inventory records are preserved. [Retail point of sale](business-pos.md)

**Quotations** (`quotations`) requires Customer Management and Billing and GST Invoicing. Grant it through an eligible subscription plan or an explicit business override. Inventory and POS are optional. Losing the grant blocks quotation access and writes, with stored quotation and invoice links retained. [Quotations and estimates](business-quotations.md)

**E-commerce** (`ecommerce`) requires Customer Management, Billing and Inventory. Grant it explicitly through a plan or business override. Public catalog and checkout resolve the effective grants by the store’s tenant identity. Losing access stops new orders and configuration changes. Authorized operators can continue handling scoped existing orders and obligations. [Business E-commerce](business-ecommerce.md)

**Accounting** (`accounting`) has no retail module dependency. **Expenses** (`expenses`) requires Accounting. Both use plan grants or direct business overrides. Journals begin only after an Owner or Business Admin confirms commencement. An initialized business losing Accounting access keeps its journals and captures covered operational events for authorized catch-up. [Business Accounting and Expenses](business-accounting.md)

**CRM** (`crm`) requires Customer Management and an explicit plan or business grant. Owners and Business Admins configure it, and Managers use it within their assigned branch. Billing, Quotations, POS, E-commerce and Accounting links retain their module-specific checks. Losing the grant stops writes, campaign recipient access and reminder generation. Authorized members with scoped records can still review CRM history. [Business CRM](business-crm.md)

**ERP** (`erp`) requires an explicit plan or business grant and has no activation dependencies. Each dashboard, approval, procurement or integration view checks its own source grants and permissions. Procurement requires Inventory and Purchases. Disabling ERP preserves requisitions and keeps independently granted source modules accessible. [Business ERP](business-erp.md)

## Adding a module

1. Register a stable identifier, name, description, category, and dependencies in `config/business_modules.php`. Set `available` and `workspace` when the business routes are ready.
2. Put the routes under `RequireSelectedBusiness` and `RequireBusinessModule:<identifier>`. Apply the relevant action policy and use `BusinessDataContext` for record scoping. Require a concrete branch for branch-specific operations where needed.
3. Check the same entitlement and role for navigation and dashboard data. Recheck access within writes when it can change concurrently. Add a usage limit only when the module enforces it transactionally.
4. Test direct route access, expiry, dependencies, and cross-business isolation. Platform subscription invoices remain separate from future business sales invoices.
