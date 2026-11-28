# Business E-commerce

Phases 10 and 10.1 deliver a tenant storefront with guest and account checkout, cash on delivery, cash at pickup, manual UPI and bank transfer, linked GST invoices, shared stock reservations, and returns and refunds. The Module Manager exposes the feature as **E-commerce** (`ecommerce`). Only tenants with effective grants for Customer Management, Billing, Inventory and E-commerce can publish and take new orders.

## Storefront and Business Workspace

The public entry point is `/shop/{slug}`, for example `/shop/mkm-demo-retail`. Laravel resolves the store by its globally unique slug and derives the tenant, branch and warehouse from the stored configuration. The shop namespace is registered ahead of the CMS fallback. The resolver is independent of the platform’s selected tenant, CMS domain resolver and Business Workspace session. Domain aliases can use the same store identity in a future release.

| Public route under `/shop/{slug}` | Purpose |
| --- | --- |
| `/`, `/products/{product}` | Catalog and SKU detail, images, variants and related items |
| `/policies/{policy}`, `/sitemap.xml`, `/image/{image}` | Configured policy text, storefront sitemap, and published store media |
| `/cart`, `/account`, `/track` | Cart and checkout, isolated customer account, and guest tracking |
| `/api/catalog`, `/api/products/{product}`, `/api/cart` | Paginated catalog, product detail, and the current cart |
| `/api/cart/line`, `/api/cart/coupon`, `/api/quote` | Quantity edits, coupon selection, and server-priced checkout review |
| `/api/register`, `/api/login`, `/api/logout` | Store-specific session identity |
| `/api/password/forgot`, `/api/password/reset`, `/api/addresses` | Password recovery and saved address management |
| `/api/orders`, `/api/orders/recover`, `/api/track` | Account history, checkout placement and retry recovery, and guest tracking |
| `/api/orders/{number}`, `/api/orders/{number}/invoice`, `/api/orders/{number}/return` | Authorized order details, invoice PDF, and return request |
| `/api/orders/{number}/payment`, `/orders/{number}/payment-evidence/{id}` | Submit a manual payment and separately download owned private evidence |

Open **Business Workspace → E-commerce** at `/admin/business/{tenant}/ecommerce`. The dashboard shows filters, orders, payment summaries, coupon redemptions, top invoiced SKUs, reservations and return totals. Store settings, products, categories, brands, variant groups, shipping methods and coupons are accessible from that page. An order links to its packing slip, invoice PDF, timeline, payment history and eligible actions. CSV exports apply the same scope and filters as the list.

Settings include display name, unique slug, authorized warehouse and its branch, publication, maintenance, reservation window, INR and Asia/Kolkata conventions. Configure a logo, favicon, banner, promotion, colors, store announcement, contact details, socials, footer and policy pages. Text renders escaped. Raster images are stored on the local private disk and served through the tenant-scoped storefront route when referenced by visible store content. Use a shared private disk across app servers.

Store and product pages include titles, canonical URLs, Open Graph data and product structured data based on the actual listing. The sitemap includes visible products and configured policies. Account, carts, tracking and order API responses use noindex controls.

## Catalog, identities and carts

`billing_items` is the authoritative catalog. Online publication, title, slug, descriptions, images, category, brand, variant group, featured flag and optional price override or compare-at price live in the storefront metadata. Inventory tracking, barcode lookup, SKU, unit and GST come from Billing. A variant is a separate existing SKU with its own authoritative stock. Public results expose neither costs nor internal item descriptions. Category parents are tenant-scoped and checked for cycles.

Storefront accounts use hashed passwords and a session key scoped to the store. They have no platform user or business membership. Registration creates a storefront identity. An unlinked account’s first order creates and links a fresh customer master record through the existing customer sequence and entitlement limit. Guest orders create their own customer master record.

Owners and Business Admins can select **Customer links** in the Workspace. Verify control of the storefront account and authority to use the existing customer record independently. Specify the exact active customer code to resolve ambiguous contacts and record the decision. The application rejects a conflicting existing storefront identity link and a stale previous link. Relinking affects future checkouts. Prior orders retain their original customer reference and remain accessible to the identity that placed them.

Shoppers can add, edit and delete saved India addresses from **Account**, with independent billing and delivery defaults. Checkout copies the selected details into its validated address fields and then into the immutable order snapshot. Saved address edits and deletions affect future selection.

### Password recovery

Configure `SHOP_PASSWORD_RESET_MAILER` as an authorized deliverable Laravel mailer such as `smtp`, with its sender and transport settings. Set `APP_URL` to the intended storefront origin and use a queued connection such as `database` with a supervised `php artisan queue:work` process. Recovery uses an encrypted queued job, a generic response and rate limits. Log and fallback transports are excluded from reset delivery. Tests use fake mail and isolated configuration.

Each recovery link contains a random 30-minute token in the URL fragment. The server stores only its hash and validates the token within the originating store. Successful reset consumes the token and invalidates existing sessions for that storefront identity. The customer can then sign in with the new password.

Authenticated carts persist in the database for the account. Guest carts use a random session secret and store-scoped hash. Sign-in transfers available quantities up to the supported cart and stock limits. Remaining quantities and the guest coupon stay with the guest cart. Order access requires the matching account or an authorized guest session. Guests can restore access with their order reference and private tracking code, including when the store stops accepting orders.

## Pricing, shipping and checkout

1. The visitor selects a delivery or pickup option and enters domestic billing and delivery details. Local delivery requires configured PIN codes. Standard delivery can restrict states and PINs. Pickup uses the fulfillment branch’s location. A method can be free, charge a flat amount, or waive the fee above a merchandise subtotal.
2. Laravel checks every published SKU, quantity, price and available stock. It applies at most one coupon and uses the shared Billing GST calculations. Fixed and percentage coupons can restrict the SKU or category and have a minimum, cap, validity period or global use limit. Successful order placement counts as a redemption even if the order later expires or is cancelled.
3. Checkout shows the authoritative tax, shipping, discount and grand total. A signed review key covers the commercial terms and checkout details. The customer must review again if the terms change. A paid shipping method uses an active Billing service SKU with the configured GST treatment. The fee is included in the linked invoice and journal.
4. Checkout locks the tenant, rechecks the quote and commits the order, immutable snapshot, customer, cart changes, reservations and event together. A per-cart UUID and request hash prevent duplicate orders. A replay returns the same confirmation. A browser can recover a committed result after a lost response using the same cart and saved checkout key.

Online checkout supports domestic B2C orders under the existing Billing profile and GST grouping rules. Delivery uses the submitted delivery state for place of supply. Pickup uses the seller’s state. Billing’s supported document-type rules apply to the products and shipping service together. The configured shipping service determines its own tax rate and inclusive or exclusive treatment. The checkout flow does not determine which tax classifications or registrations apply to a particular business.

## Inventory reservations

Available to sell equals warehouse on-hand stock less active online reservations. The same tenant row lock serializes online checkout, invoice issuance, POS and other inventory writers. The shared Stock Ledger prevents negative movements that would consume held stock. POS catalog and quote availability use the same calculation. Public product pages display availability without exposing the on-hand balance.

Cart edits have no stock or financial effect. Checkout holds tracked quantities to three decimal places. Untracked products can be sold without a hold or physical movement. An unconfirmed order expires after its configured window. It continues holding stock until the expiration command atomically marks it expired and releases the hold. Confirmed orders retain their holds until issue or cancellation. Archival status, release, and consumption remain auditable. An open online order blocks deactivation of its fulfillment location.

The scheduler registers `ecommerce:expire-reservations` every minute with overlap prevention. In the target deployment, run `php artisan schedule:run` every minute from the Laravel directory with the target environment and an atomic-lock cache store. On Linux use cron. On Windows use Task Scheduler with the PHP executable and repository as its working directory. For an isolated local verification database, `php artisan schedule:work` can run in a separate terminal.

## Orders, payment confirmation and accounting

- **Placed → Confirmed → Completed** is the main order lifecycle. Before invoice issuance an authorized cancellation records a reason and releases active holds. Orders awaiting confirmation can expire. Packing, dispatch, delivery and handover advance a separate fulfillment status.
- Dispatch issues the invoice for a delivery order. Handover issues it for a pickup order. Billing recalculates the original inputs against the current profile and rejects changed tax treatment, catalog details or recipient identity. The authorized operator can restore compatible settings or cancel and re-order under updated terms before issue. Invoice linking, reservation consumption, physical stock deduction, numbering and accounting source posting commit together.
- Both cash methods remain pending until an authorized user records actual collection after delivery or pickup. Collection uses the shared Billing payment ledger and the configured Accounting cash mapping. Accounting recognizes the supply on the issued invoice and settles receivables on collection. Checkout and reservations have no revenue posting.
- Enable Manual UPI or Manual bank transfer in Store settings and enter the authorized merchant instructions. Placed orders show the corresponding snapshotted instructions only to their authorized shopper. A shopper can report a reference and amount with an optional PDF, JPEG or PNG up to 4 MB. The pending submission has no ledger effect. Rejection permits a replacement submission and retains the earlier review and evidence. Authorized reviewers can download evidence as a private attachment. Order JSON excludes evidence paths and contents.
- An authorized reviewer confirms the received amount, receipt date and reference with a review note. Confirmed references and retries are scoped to the business. Confirmation is an operator attestation. The application has no independent bank settlement feed. Partial and full advances are supported. An active manual-payment order needs a confirmed receipt before fulfillment confirmation. A timely first advance holds the order’s reservation. An already closed order stays closed when an earlier pending receipt is confirmed and the unapplied amount can be refunded.
- After Accounting commencement, invoice, stock, payments, credit and refund events use existing operational posting services. Accounting entitlement lapse queues the immutable source payload for catch-up. Locked periods reject online payment and refund postings and roll back the related changes. When E-commerce access ends, authorized operators can still review existing payments and handle fulfillment, cancellations and refunds. Store history and evidence retain their existing identity and authorization boundaries.

Owners and Business Admins manage configuration, catalog pricing, fulfillment and finances. Managers can update online listings for the assigned fulfillment branch within the existing price terms, process branch orders and review physical returns. Accountants can read assigned-branch orders and record eligible collections, credits and refunds. Cashiers and Staff have no E-commerce Workspace administration in this stage. Online invoices are available to authorized Billing readers and to the authorized customer. The linked order owns payment and correction actions.

### Advances and payment adapters

| Event | Debit | Credit |
| --- | --- | --- |
| Confirm pre-invoice receipt | Mapped cash, bank or clearing account for its method | Customer Advances |
| Issue sales invoice | Accounts Receivable | Sales Revenue and applicable Output GST |
| Apply confirmed advance to invoice | Customer Advances | Accounts Receivable |
| Confirm remaining balance after invoice | Mapped cash, bank or clearing account | Accounts Receivable |
| Confirm actual refund of unapplied advance | Customer Advances | Original receipt’s settlement account |

The advance is recorded against the order before issuance. At issuance the application writes one Billing payment for each applied advance. Its accounting source debits the liability without receiving the funds again. The order, invoice, stock movement and applicable financial records commit together. Remaining balances can be settled digitally or recorded as cash after delivery or handover. Settle or refund open pre-existing advances before commencing Accounting if they were received before it was initialized.

Manual advance checkout uses the existing domestic B2C goods workflow. Orders containing a taxable service line, including a taxable shipping charge, require an eligible cash checkout or a different fulfillment option. GST on taxable service advances is outside the implemented accounting treatment.

`RetailPaymentProvider` defines initiation, verification of the specific payment, provider references, refund initiation and verification. `ManualPaymentProvider` supplies the tenant’s instructions and requires explicit operator confirmation. The application validates the amount, order, selected payment and request key under the tenant lock and persists review and refund history.

A future live adapter must bind events to the correct tenant merchant, verify signed webhooks, validate amount and currency, reject replays, use durable event idempotency, protect credentials and reconcile settlement. Razorpay, Cashfree and other external gateways remain future integrations.

## Returns and refunds

Completed orders can have multiple return requests for remaining product quantities. A request records the reason and has no physical or financial effect. A manager or administrator approves or rejects it, records receipt and separately restocks eligible goods. Both the order and the shared Inventory return service cap quantities against original sold quantities. Inventory uses the original stock valuation.

An owner, Business Admin or Accountant issues one eligible credit per return. Each actual refund can settle part or all of that credit using an original cash, UPI or bank payment. The refund checks the remaining credit, original payment balance and invoice-level paid credit in the same transaction. An operator records the actual outgoing transfer reference for UPI or bank. Digital refunds are manually attested. Shipping service charges are excluded from product returns. A received return with zero credit due can close without refund.

The order timeline and refund history preserve the authorization, amounts, dates, original payment reference and operator. Accounting records one sales credit and one journal per actual refund. Password recovery sends its dedicated reset email. Other external order notifications remain future work.

## Reports and reconciliation

The Workspace reports orders by placement date and status in IST, recognized sales before GST net of credit, invoice totals, shipping charges, coupon redemptions, product sales and customer order history using the customer filter. It shows claimed and confirmed amounts, payment method and actual tender breakdowns, advance receipts, applications and refunds, remaining customer balances, cancellation and return rates, partial and full order refund totals, and stock and invoice differences. The accounting source table shows posted, pending and other applicable source status and journal counts.

Date, status, payment method, branch, warehouse, customer and item filters apply to the same branch-scoped order cohort. CSV returns one row per order, including reconciliation amounts and quantities, with existing formula-injection protection. Order value and invoice revenue remain separate. Billing and Accounting remain the financial ledgers.

## Database and release activation

The additive migration `2026_11_27_000006_create_business_ecommerce_tables.php` creates:

| Area | Tables |
| --- | --- |
| Store and catalog | `online_stores`, `online_products`, `online_categories`, `online_brands`, `online_groups` |
| Identity and cart | `online_identities`, `online_carts`, `online_cart_lines` |
| Checkout | `online_shipping_methods`, `online_coupons`, `online_orders`, `online_order_lines`, `online_order_events`, `online_stock_reservations` |
| Returns | `online_return_requests` |

The original migration remains in place. `2026_11_27_000007_extend_business_ecommerce_workflows.php` adds `online_password_resets`, `online_addresses`, `online_customer_link_events`, `online_payment_submissions` and `online_payment_refunds`. It adds session versioning, replaces the one-return-per-order index with scoped keys, and carries existing refund references into the new history. The migration keeps the original columns and rows. Restore a pre-upgrade backup to roll back the schema after the upgrade.

The migrations reference existing tenants, branches, warehouses, Billing items, customers, invoices, inventory returns, credit notes and payments. Coupon redemptions are linked successful orders. Issued invoices and their authoritative sales payments and credit notes remain the financial records.

Run local activation commands only after the checkout points to the intended disposable verification database and Phases 1–9 have been migrated there.

PowerShell

```powershell
Set-Location D:\xampp\htdocs\billsoft
& D:\xampp\php\php.exe artisan migrate:status
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000006_create_business_ecommerce_tables.php
& D:\xampp\php\php.exe artisan migrate --path=database/migrations/2026_11_27_000007_extend_business_ecommerce_workflows.php
& D:\xampp\php\php.exe artisan optimize:clear
& D:\xampp\php\php.exe artisan route:list --name=shop
& D:\xampp\php\php.exe artisan route:list --name=admin.business.ecommerce
& D:\xampp\php\php.exe artisan schedule:list
npm.cmd run build -- --outDir storage/app/private/ecommerce-build-phase10-1
npm.cmd run dev
```

Git Bash

```bash
cd /d/xampp/htdocs/billsoft
/d/xampp/php/php.exe artisan migrate:status
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000006_create_business_ecommerce_tables.php
/d/xampp/php/php.exe artisan migrate --path=database/migrations/2026_11_27_000007_extend_business_ecommerce_workflows.php
/d/xampp/php/php.exe artisan optimize:clear
/d/xampp/php/php.exe artisan route:list --name=shop
/d/xampp/php/php.exe artisan route:list --name=admin.business.ecommerce
/d/xampp/php/php.exe artisan schedule:list
npm run build -- --outDir storage/app/private/ecommerce-build-phase10-1
npm run dev
```

Use the Vite dev server for local browser verification. For an approved deployment, deploy the complete staged manifest and assets together into the target release’s `public/build`. The staged release contains the main, admin, CMS and shop entries and their shared and dynamic chunks, including POS and Quotations. Apply the additive schema before switching the app to the release. Configure a server-backed session driver and atomic-lock cache, then start the target scheduler.

## MKM Demo Retail browser workflow

1. In the verification copy, grant Customers, Billing, Inventory and E-commerce to **MKM Demo Retail**. Check the branch Billing profile and open an active warehouse with known stock. Choose that warehouse under **Business Workspace → E-commerce → Store settings** and save the slug `mkm-demo-retail` as unpublished.
2. Add a free pickup option and a local delivery option. For paid shipping, select a configured Billing service and an eligible test PIN. Publish existing catalog SKUs and optionally add two to the same variant group. Set a test coupon and publish.
3. Browse `/shop/mkm-demo-retail` in a clean session on desktop and mobile. Check filters, the product gallery, guest cart persistence, stock and pricing. Review an eligible address and reject an ineligible PIN. Place a guest order, save its tracking code and check that a fresh session needs that code. Repeat with a storefront account and check that its order history contains its own orders.
4. In the Workspace, check that the order has a hold and no invoice or payment yet. Attempt a POS or Billing sale exceeding the unreserved amount. Confirm and pack the online order, dispatch it or hand it over, and confirm one invoice and one physical deduction. Record delivery and actual cash collection, then complete.
5. Request a partial product return. Approve it, record receipt and eligible restocking, issue the credit, and record the actual refund. Compare the order, inventory ledger, invoice, payment and Accounting journals. Let a second unconfirmed order expire in the verification environment and confirm release.
6. In the verification environment configure manual payment instructions, a test mail transport, and Accounting. Verify password recovery, customer linking and separate saved billing and delivery addresses. Submit and reject a test payment with private evidence, then confirm a replacement partial receipt. Issue the invoice and check the advance application and remaining collection. Exercise an additional return and multiple refunds.
7. Remove the E-commerce grant and confirm that the shop stops taking orders. Review an existing manual payment, cancel an order with an unapplied advance, and record the actual refund in the verification environment. Check reconciliation and Accounting catch-up. Verify the CMS, installer, platform sign-in and existing business modules separately.

## Future enhancements

- Live external gateways and settlement feeds, custom domains, courier APIs and advanced multi-warehouse or partial fulfillment.
- General profile editing, post-dispatch cancellation before completion, shipping-service refunds, customer-facing freeform order notes and external order notifications.
- Backorders, weight-based pricing, product dimensions and SEO overrides, and dedicated contact pages. Contact details render in the storefront footer. Product search uses the published title, SKU and barcode.

## Implementation files

| Area | Added or changed |
| --- | --- |
| E-commerce domain | `app/Services/Ecommerce/` including `OnlinePayments`, `RetailPaymentProvider`, `ManualPaymentProvider`, `OnlineOrderReports` and the extended order and returns services |
| HTTP and navigation | `app/Http/Controllers/Frontend/{ShopController,StoreIdentityController}.php`, E-commerce admin order, payment, customer linking and settings controllers, and `routes/{shop,business_ecommerce,web,console}.php` |
| Recovery | `app/Jobs/SendStorefrontPasswordReset.php`, `app/Mail/StorefrontPasswordResetMail.php`, `config/mail.php` |
| Shared services | `app/Services/CustomerRecords.php`, `app/Services/Billing/{BillingAccess,BillingProfiles,SalesInvoices,SalesAdjustments}.php`, `app/Services/Inventory/{StockLedger,SalesStock}.php`, `app/Services/Pos/PosCatalog.php` |
| Linked invoice controls | `app/Http/Controllers/Admin/Billing/{SalesInvoiceController,SalesLedgerController}.php`, `app/Http/Controllers/Admin/Inventory/StockController.php`, `resources/views/admin/business/billing/invoices/show.blade.php` |
| Views and assets | `resources/views/shop/`, `resources/views/admin/business/ecommerce/`, `resources/js/shop/`, `vite.config.js` |
| Tests | `tests/Feature/Admin/BusinessEcommerceTest.php`, `tests/Feature/Admin/ModuleEntitlementsTest.php`, `tests/js/shop-checkout.test.js` |
| Documentation | `docs/business-ecommerce.md`, the Billing, Inventory, POS, Accounting and module entitlement guides, and the cumulative QA register |

Automated evidence and deferred release checks are in the cumulative QA register. [Final QA checklist](final-qa-checklist.md)

## Storefront support

When the business enables CRM support and storefront intake, a signed-in customer can open **Account → My Support**, pick a category, and select one of their own orders or submit a general ticket. A customer can open a ticket without a linked customer master record. The storefront identity is the ownership check. An existing verified customer link provides Workspace context. Guest order tracking and matching contact details grant no ticket access.

Customers can read their own ticket history, status, public replies and eligible attachments, and reply to open tickets. Supported attachments are JPEG, PNG and PDF up to 4 MB. They use private storage and a download route that checks store, identity, ticket and message visibility. Internal notes and staff-only attachments remain in the Workspace. If new intake becomes unavailable, authenticated customers can continue existing obligations while the tenant remains publicly available.

`/shop/{slug}/support` has separate list, create, detail, reply and download routes. Ticket operations use the existing storefront session and rate-limited CSRF-protected forms. Support and order returns have separate workflows. Order fulfillment, returned stock, credits, payments and refunds are handled through their original authorized screens. The Phase 11.1 release adds the support migration and the staged storefront assets. [CRM configuration and activation](business-crm.md#local-activation-and-frontend-assets)

