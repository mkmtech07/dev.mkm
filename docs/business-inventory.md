# Inventory and purchase management

Inventory uses the business-wide `billing_items` catalog. Enable **Track inventory** on a product to start tracking it and enter a reorder level in its unit of measurement. Services stay outside the physical ledger. Phase 6 adds tracking with a default of off. Existing items start with zero recorded stock, and previously issued sales invoices keep their original snapshots and numbers. Use opening adjustments to record actual counts.

## Entitlements and access

**Inventory** works independently of Billing and Customer Management. **Purchase Management** requires Inventory. A platform administrator can grant access through a subscription plan or business override in Module Manager. Existing grants, dependency checks and subscription dates determine effective access. Enable Billing and Customer Management separately for sales invoices.

| Role | Default access |
| --- | --- |
| Owner and Business Admin | Full inventory and purchase access, warehouse and supplier administration, financial reports and posting |
| Manager | Assigned-branch item management, adjustments, transfers, purchase orders and their prices, receiving, physical purchase and sales returns |
| Accountant | Assigned-branch stock and stock history, supplier directory, purchase documents, purchase invoices, payments, valuation and financial reports |
| Cashier | Assigned-branch stock availability and the catalog without costs. Billing permissions can also allow issuing an invoice that deducts stock. |
| Staff | Inventory and purchase access are disabled |

Suppliers and catalog items belong to the business. Warehouses, balances, purchase documents and physical postings use an active branch. Select a concrete branch before creating or posting transactional documents. **All Branches** aggregates active locations for Owners and Business Admins. A transfer uses the selected source branch for creation and dispatch. The receiving operator switches to the destination branch. A manager creating or dispatching a transfer needs access to both endpoints. An authorized destination operator can receive the shipment without access to the source branch.

## Database and posting

| Migration | Tables and columns |
| --- | --- |
| `2026_11_27_000001_create_business_inventory_tables.php` | Adds `billing_items.track_inventory` and `billing_items.reorder_milli`. Creates `inventory_warehouses`, `inventory_sequences`, `inventory_balances`, `inventory_movements`, `inventory_adjustments`, `inventory_transfers`, `inventory_transfer_lines`, `inventory_sales_returns`, and `inventory_sales_return_lines`. |
| `2026_11_27_000002_create_business_purchase_tables.php` | Creates `purchase_suppliers`, `purchase_orders`, `purchase_order_lines`, `purchase_receipts`, `purchase_receipt_lines`, `purchase_invoices`, `purchase_invoice_lines`, `purchase_payments`, `purchase_returns`, and `purchase_return_lines`. |

Scoped foreign keys tie warehouse documents to the correct business and branch. Balances are unique per warehouse and item. Each posting records its document and line, warehouse, actor, date, signed quantity and valuation change, and the previous and resulting quantity. The ledger uses the India business date at posting. Stock transitions lock the business and relevant balance or document rows in a database transaction. Unique references prevent repeated ledger posting. Document counters and request keys are scoped to the business. Failed posts roll back balances, ledger rows, documents and counter advances together.

Stock movements are append-only in application workflows. Use documented adjustments for physical corrections. A correction can link to a prior movement ID for the same item and warehouse. Opening stock requires a positive quantity and explicit unit cost, including zero when appropriate, and is available before the item has movement history in that warehouse. Damaged and lost stock use decreases. Once a product is referenced by an order, transfer or movement, its stock tracking, item type and unit remain fixed.

## Warehouses and transfers

Create warehouses under **Inventory → Warehouses** in the selected branch. Each code is unique within the business. Mark one warehouse as default for each branch where tracked items are sold. Changing the default takes effect for future postings. A warehouse or branch can be deactivated after clearing stock, pending transfers and orders, and unpaid invoices.

Create a draft transfer from an active warehouse to another eligible warehouse. Dispatch deducts the source quantities and records their exact inventory value in transit. Receipt delivers those quantities and that value to the destination balance. Drafts can be cancelled. Once dispatched, finish receiving the shipment. An authorized operator can then post a new transfer to send stock back.

## Purchases

1. Create an active supplier under **Purchases → Suppliers**. The system generates its supplier code. The supplier detail page shows purchase documents within the selected branch scope.
2. Create a draft purchase order selecting the active supplier, warehouse, receiving state and tracked products. Enter purchase prices, optional discounts, and whether each price includes GST. Rates come from the item catalog. Confirm the order before receiving.
3. Post a goods receipt with any portion of the outstanding quantities. The receipt increases stock and moves the order to **Partially received** or **Received**. Cancelling a partially received order closes the outstanding quantities and preserves its posted receipts.
4. Under **Purchase invoices**, choose a posted goods receipt and enter the supplier invoice reference and date. The invoice uses the receipt's quantities, prices, discounts and taxes and remains a financial record. For services or untracked goods, use the separate standalone invoice form. Use **Print purchase invoice** to print the internal record.
5. Record payments from the purchase invoice, up to its outstanding balance. The supplier payment ledger is separate from sales receipts and platform subscription payments.
6. Open a goods receipt and post a purchase return. It is limited by the remaining received quantity and physical stock in the receipt warehouse. Stock leaves at the warehouse's weighted-average cost. The return's separate financial amount uses the original receipt's components and reduces its linked invoice up to the unpaid balance. A return before invoicing applies when the receipt is invoiced. A return greater than the unpaid amount records the remainder as unapplied supplier credit on the return.

## Costing and reports

Quantities use integer thousandths of the catalog unit. Values and document amounts use integer paise. Each warehouse balance keeps on-hand quantity and total inventory value. The moving weighted average is the total value divided by the current quantity. Each outbound value is calculated proportionally and rounded half-up to the nearest paise. The last outbound quantity takes the remaining value. The displayed movement unit cost rounds to two decimal places. Calculations use the underlying total value.

Receipts add discounted, pre-GST value. Partial receipts and returns use differences between rounded cumulative original components so the portions reconcile to the full original amount. Opening stock adds the entered cost times quantity. An adjustment increase with a blank unit cost uses the current average, with zero cost for an empty warehouse. Transfers carry their recorded outbound value to the destination, where it joins the weighted average. A physical sales return reintroduces its share of the original sale movement's cost, using cumulative rounding across returns.

Use **Stock overview** for current quantities by item, branch or warehouse, and for low and out-of-stock views. Low stock means positive stock at or below the reorder level within the selected scope. Tracked products with inactive status remain in the report while they hold stock. **Inventory reports** adds valuation for financial roles and stock in transit. **Stock movements** provides history, including document and line IDs. Purchase reports show invoice, tax, payment and outstanding amounts for the chosen invoices. The outstanding report groups today's balances by supplier. Its dates filter invoice dates. Filter by item to find documents containing that item. Purchase report totals use the full matched documents. Open the supplier detail page for individual history. CSV exports use the same report scope and protect spreadsheet formula-capable text. Dashboard quantities are grouped by catalog unit.

## Sales and stock

Online checkout creates holds only for tracked SKUs at its warehouse. An active hold reduces available-to-sell stock. The shared ledger rejects outflows into held quantities, and dispatch or pickup consumes the hold with the invoice stock movement. [Business E-commerce](business-ecommerce.md)

With Inventory enabled, a draft containing tracked products offers a branch warehouse selector when issuing. The branch default is preselected if configured. A tracked sale requires sufficient stock for all its lines, including duplicate lines for the same product. Issuance, numbering and stock deduction commit together. Reissuing an issued invoice returns the existing document. Sales drafts leave stock untouched.

Payments, payment reversals and financial credit notes leave stock untouched. For a physical sales return, open the issued invoice and use **Physical sales returns**. Choose an active restock warehouse in the original branch and enter quantities against lines that previously deducted stock. Returned quantities cannot exceed the original recorded deduction. Previous issued invoices without stock movements have no eligible restock quantities. Billing continues to issue without stock when Inventory is disabled.

POS checkout uses the counter’s configured warehouse. Adding a cart line or holding a bill leaves inventory untouched. Process physical returns of POS sales from the original POS transaction. An eligible restock uses its original warehouse and links to the shared physical return. An open POS shift prevents deactivation of its branch or warehouse. [Retail point of sale](business-pos.md)

After Accounting commencement, the financial stock value comes from the signed movement ledger. Receipt accruals clear at supplier invoicing, with prior returns applied as recorded. COGS and stock returns use posted costs. Transfers use a transit account with no earnings effect. [Business Accounting and Expenses](business-accounting.md)

## Local activation

Run these commands against the intended local application database after checking the database connection and taking a backup. The migrations add tables and catalog columns. The Phase 6 UI uses the existing compiled assets.

PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
php artisan migrate:status
php artisan migrate
php artisan optimize:clear
php artisan route:list --path=admin/business
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate:status
/d/xampp/php/php.exe artisan migrate
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --path=admin/business
```

## Manual browser verification

1. Sign in as a platform administrator. In Module Manager or the business overrides for **MKM Demo Retail**, grant **Inventory** and **Purchase Management**. Keep **Customer Management** and **Billing and GST Invoicing** enabled for the sales portion. Give any verification users the correct membership and branch assignment.
2. Switch to **MKM Demo Retail** and select **Medinipur Main Branch**. As an Owner or Business Admin, create an active default warehouse with code `MED-MAIN` and a second active warehouse with code `MED-BACK`. Choose unique codes if those names are already taken.
3. In **Inventory → Items**, create a tracked product with unit `NOS`, selling price ₹100, reorder level 3 and Non-GST tax classification. Under **Stock adjustments**, post an opening increase of 10 at ₹60 in `MED-MAIN`, with a reason. Confirm 10 on hand, ₹600 valuation, and an opening movement from 0 to 10.
4. Create an active supplier in India. Draft and confirm a purchase order for 8 units at ₹80 to `MED-MAIN`, selecting West Bengal as the receiving state. Receive 3 units, check **Partially received**, then receive 5 and check **Received**. Confirm 18 units and ₹1,240 valuation. Try submitting a receipt above the remaining quantity before posting the final receipt and verify the balance stays unchanged.
5. In **Purchase invoices**, record an invoice from the first receipt and print it. Verify ₹240 total and 18 units still on hand. Record a ₹50 payment, then return 1 unit against that receipt. Verify ₹110 supplier outstanding and 17 units on hand.
6. In **Billing**, create a draft for 2 units of the product. If the branch needs a profile, use the existing billing setup for the demo business. Confirm that the draft leaves 17 units on hand. Issue it from `MED-MAIN` and verify the stock falls to 15. Record a financial credit for one unit on a supported sales document and confirm stock remains at 15. Post an explicit physical return of 1 unit and confirm stock rises to 16. Try returning more than the remaining eligible quantity and verify the rejection.
7. Create a transfer for 4 units from `MED-MAIN` to `MED-BACK` and dispatch it. Verify 12 at the source, 4 in transit and zero at the destination. Receive it and verify 4 at the destination and zero in transit. A cross-branch repeat requires switching to the destination branch to receive.
8. Check **Stock movements**, the inventory and purchase report filters, CSV downloads, and dashboard summaries. Sign in as a cashier assigned to Medinipur Main Branch and verify stock availability is visible and purchase costs, valuations and supplier balances are absent. As a manager assigned only to that branch, verify you cannot create a transfer to an unassigned branch. Switch an Owner to **All Branches** and verify aggregate reads and disabled posting controls.

## Supported scope and limitations

The optional ERP workspace includes warehouse reorder planning and scoped supplier order history. Reviewed ERP purchase requisitions can create a Purchase order draft through the existing Purchase service. Confirmation and goods receipt remain separate native actions. [Business ERP](business-erp.md)

Authorized ERP finance operators can assign an open Purchase order line to a cost center. Procurement commitments use the line's GST-exclusive amount and exclude units already received. ERP product margin uses recorded invoice-line stock costs and separate physical return movements. [Business ERP reporting rules](business-erp.md#enterprise-reports-and-csv)

Purchasing applies the existing domestic forward-charge GST calculation conventions. Taxable lines use a registered supplier's state and a catalog HSN or SAC. The selected receiving state serves as the supported place of supply, with local CGST plus SGST or UTGST, or interstate IGST. Registration checks are structural. Imports, exports, SEZ supplies, reverse charge, cess, GST filing, input tax credit determination, and special place-of-supply scenarios are outside this workflow. Inventory valuation uses the stated pre-GST convention.

Each stock purchase invoice covers one complete posted receipt and uses the receipt's terms. Consolidating multiple receipts into one supplier invoice, revaluing receipts for price variances or landed costs, applying unapplied supplier credits to other invoices, supplier refunds or payment reversals, and lot or serial tracking are outside this implementation. Stock is recorded at the warehouse level.

Automated verification runs on isolated in-memory SQLite. Apply and verify the migrations against a separate MySQL test database, then exercise concurrent writers there before production rollout. The manual browser sequence above is for local verification.
