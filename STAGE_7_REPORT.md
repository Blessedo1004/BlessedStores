# BlessedStores Stage 7: Final Hardening Report

**Review date:** 13 November 2026  
**Scope:** Code-level review and fixes from `instructions.md`, Stage 7.  
**Database changes:** None.  
**Automated tests and live payment tests:** Not run, as required.

## 1. Audit summary

Reviewed the checkout, multi-store order, inventory reservation, Paystack, fulfillment, role authorization, order history, guest tracking, account/store/product management, notifications, and scheduler paths. Fixed confirmed order-integrity and authorization issues while preserving `orders → store_orders → order_items`, the existing unpaid/pending/processed/delivered status model, the 3% commission rule, Paystack customer-fee pass-through, and the manual late-payment reconciliation policy.

No schema migration or dependency was added. The fixes below are based on code inspection; they have not been exercised through the application or a payment transaction.

## 2. Confirmed issues fixed

### Payment, inventory, and duplicate checkout

- **Late payment could bypass the stock check.** Stock finalization called `every()` on the still-reserved rows. When cleanup had released all rows, an empty collection returned `true`, so the code could decrement stock without checking whether inventory remained. It now treats stock as reserved only when the still-reserved quantity exactly matches the order quantity and every reservation is unexpired. Otherwise it checks available stock against other active reservations and follows the existing reconciliation path if stock is unavailable. See [PaymentConfirmationService.php](/C:/xampp/htdocs/blessedstore/app/Services/PaymentConfirmationService.php).
- **Concurrent/replayed checkout submissions could create duplicate orders.** The order-creation service now serializes attempts for the same authenticated cart or guest cart token. It reads the cart after acquiring the lock, so a second request sees the cart after the first order removes its lines. See [OrderCreationService.php](/C:/xampp/htdocs/blessedstore/app/Services/OrderCreationService.php).
- **Product quantity edits could undercut active reservations.** Product edits now lock the product and its variants, reject quantities below active reserved stock, and block removal of variants referenced by unpaid orders. See [⚡edit.blade.php](/C:/xampp/htdocs/blessedstore/resources/views/pages/products/⚡edit.blade.php).
- **Deleting products, stores, or store-owner accounts could cascade into reservations for unpaid orders.** Product deletion now checks ownership again under a product row lock and refuses deletion while an unpaid order references its reservations. Store and account deletion similarly refuse while their products/stores participate in an unpaid order. This protects already-created checkout and late-payment records from cascades. See [⚡index.blade.php](/C:/xampp/htdocs/blessedstore/resources/views/pages/products/⚡index.blade.php), [store ⚡index.blade.php](/C:/xampp/htdocs/blessedstore/resources/views/pages/stores/⚡index.blade.php), and [⚡delete-account.blade.php](/C:/xampp/htdocs/blessedstore/resources/views/pages/⚡delete-account.blade.php).

### Reconciliation visibility and customer notices

- **Successfully paid orders needing stock reconciliation were hidden.** They intentionally retain `unpaid` status until inventory is safe, but list/detail queries excluded them. Customer and admin order lists, modals, and details now show the existing metadata-flagged state, with an explicit warning. They remain `unpaid`; no automatic stock deduction or refund was introduced. Guest tracking now distinguishes “paid, reconciliation required” from “payment not confirmed.”
- **The detail-page fulfillment action omitted customer notifications.** It now sends the same customer in-app notification and queued email as the order-list action after a valid status change. Duplicate status changes remain rejected by the transition check.
- The paid-order in-app notice and super-admin email now describe reconciliation when stock could not be confirmed, instead of implying ordinary fulfillment.

### Role and privacy boundaries

- **Store owners could delete another store owner's product by submitting its slug directly.** Product deletion now scopes the lookup to the authenticated owner, matching the product detail and list paths.
- Store-owner order pages exposed customer name, email, phone, delivery address, and the overall Paystack reference, although BlessedStores support coordinates customer contact and delivery in the stated workflow. Those details are no longer rendered, and store-order search is limited to order ID. Store owners continue to see only their own store items and their store-level amounts.

### Reservation scheduler cadence

- Changed the stock-reservation cleanup schedule from every five minutes to every minute in [console.php](/C:/xampp/htdocs/blessedstore/routes/console.php), matching the requested cadence. The host must still run Laravel's `schedule:run` every minute; this code change does not install or verify a Windows Task Scheduler job.

## 3. Areas reviewed with no obvious code-level issue found

- Checkout derives totals and prices from current server-side product and variant records; browser fee estimates are not used as order amounts.
- Cart lines are regrouped into one parent order and store-specific child records, with historical product and price snapshots.
- Checkout checks product visibility, store/payment eligibility, variant selection, and available stock while locking product and store rows.
- Payment initialization uses an existing unpaid order, saves a unique Paystack reference in the `payments` record, submits the order amount in minor units, and does not add the UI fee estimate. The subaccount split is created and passed as a `split_code`; current Paystack documentation describes this pattern. [Multi-split payments](https://paystack.com/docs/payments/multi-split-payments/)
- Payment confirmation checks the saved reference, currency, requested base amount, and Paystack charge/fee fields before updating payment and order records. The verification response documents `amount`, `fees`, and `requested_amount`. [Verify payments](https://paystack.com/docs/payments/verify-payments/)
- Webhook handling validates the raw request body using constant-time HMAC comparison and rejects malformed or unsigned events. Paystack documents the timestamped `Paystack-Signature` and legacy `x-paystack-signature` formats. [Webhooks](https://paystack.com/docs/payments/webhooks/)
- Payment/order/inventory changes use transactions and row locks; duplicate successful confirmation avoids a second stock deduction.
- Customer order queries scope by authenticated user. Store-owner order queries and detail actions scope child store orders to stores owned by the authenticated user. Fulfillment updates are server-authorized for admins and super admins and enforce the pending → processed → delivered sequence.
- Guest tracking uses the existing order ID, returns a limited data set, and applies an IP-based attempt limit. Notification and order-list pagination is set to 10 records.
- No migration is required for the changes in this stage.

## 4. Issues identified but not fully resolved

- **Reconciliation requires a human operational decision.** The order is now visible and clearly flagged, but the admin UI has no action to safely restore/confirm inventory and move it to pending. This report leaves the existing manual reconciliation policy intact; staff must review stock and resolve these cases through the established operational process. No automatic refund was added.
- **Windows scheduler installation is outside the repository change.** The Laravel task is scheduled each minute, but the Windows Task Scheduler entry that invokes `php artisan schedule:run` every minute still needs to exist on the host.
- **Queue delivery depends on deployment configuration.** Email mailables are queued; the queue worker and failed-job handling were inspected only at code/config level and were not run. A stopped or misconfigured worker can delay email delivery.
- **Deployment database behavior was not exercised.** JSON filtering for reconciliation uses Laravel's JSON query support; verify it against the actual configured database engine during manual checks.

## 5. Areas requiring manual verification

No database records were inserted, changed, or deleted. No actual Paystack transaction was attempted. The following behavior cannot be confirmed by static inspection alone:

- Database-specific lock behavior and simultaneous checkout requests.
- Paystack dashboard fee pass-through and actual multi-store settlement values.
- Paystack verification/webhook payloads and retry behavior against the configured account.
- Queue worker processing and inbox delivery.
- Scheduled cleanup execution from the Windows host.
- Actual Blade rendering, Livewire browser interactions, and role-specific responses.

## 6. Prioritized manual end-to-end checklist

1. **Checkout integrity:** Place a guest and authenticated order, including items from multiple stores. Confirm one order, correct store grouping and snapshots, server-calculated base total, and no duplicate order from a repeated/double submission.
2. **Paystack amount and allocation:** In the appropriate non-live environment, confirm Paystack receives the base order amount (not the displayed fee estimate), applies the dashboard customer fee once, and assigns each store's expected share. Do not use live credentials for this check.
3. **Payment confirmation:** Check success, failed, abandoned, and delayed callback paths. Confirm a valid webhook can reconcile the payment if the callback cannot reach Paystack; confirm invalid signatures and mismatched reference/amount/currency are rejected.
4. **Stock reservation and late payment:** Confirm reservation expiry at 30 minutes and cleanup cadence. Check a successful payment after expiry when stock remains and when it is no longer available; the latter must be flagged without reducing stock below zero.
5. **Reconciliation visibility:** Confirm a flagged paid order appears in customer tracking/history and the admin order list/detail with a clear warning, while store owners do not see it as fulfillable.
6. **Notifications and queue:** Confirm payment notices reach the customer (when authenticated), admins, and super admins; confirm queued customer/admin emails run. Update an order through both the list modal and the direct details page and confirm customer email and in-app notices are delivered once per status.
7. **Authorization/privacy:** Try customer access to another customer's order, store-owner access to another store's order, and direct Livewire requests for another owner's product deletion. Confirm denial. Confirm store-owner pages no longer show customer contact/address or global Paystack reference.
8. **Inventory and deletion guards:** Attempt to lower stock below active reservations, remove a variant referenced by an unpaid order, and delete a product/store/account participating in an unpaid order. Confirm the operation is rejected without changing records.
9. **Guest tracking and pagination:** Check valid/invalid order IDs, rate limiting, displayed payment/reconciliation information, filters, and 10-record pagination.
10. **Host scheduler:** Confirm Windows Task Scheduler runs `php artisan schedule:run` each minute and that expired reservations are released by the scheduled command.

## 7. Static checks performed

- PHP syntax lint passed for all modified PHP and Livewire component source files.
- `git diff --check` reported no whitespace errors. Git emitted only line-ending normalization warnings for existing CRLF files.
- The automated test suite, database commands, and live payment tests were not run.
