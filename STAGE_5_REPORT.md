# Stage 5 Report: Order Management

## Scope

Stage 5 adds order review and fulfillment status management for administrators, super administrators, and store owners. It uses the existing order/payment data model and does not change checkout, payment verification, Paystack webhook handling, or database schema.

## Files created

- `resources/views/pages/orders/⚡index.blade.php` — admin and super admin order list, filters, and order details side panel.
- `resources/views/pages/orders/⚡show.blade.php` — admin and super admin standalone order details page.
- `resources/views/pages/orders/⚡store-index.blade.php` — store owner order list and owner-scoped details side panel.
- `resources/views/pages/orders/⚡store-show.blade.php` — store owner standalone, owner-scoped order details page.
- `app/Mail/OrderAdminNotificationEmail.php` — queued paid-order notification for super admins.
- `resources/views/emails/order-admin-notification.blade.php` — super admin notification email, using the existing email styles.

## Files modified

- `routes/web.php` — adds authenticated, role-protected order list and details routes.
- `resources/views/layouts/app.blade.php` — links the dashboard Orders navigation to the correct admin or store owner order list.
- `app/Services/PaymentConfirmationService.php` — queues the customer confirmation and super admin order notification after payment confirmation, with separate duplicate-queue guards in payment metadata.
- `app/Mail/OrderPaymentConfirmationEmail.php` — marks the customer confirmation mailable as queued.

## Admin and super admin order management

The `orders.index` route is protected by the existing `admin-or-super-admin` gate. It shows paid orders 10 per page and supports search by order ID, customer name, email, or phone; fulfillment status; store; and order creation date range. Search and filter changes reset pagination. The Stores column was removed from the main table; participating stores and their items appear in the order details panel.

Selecting **View Info** opens the details panel with customer contact details, delivery address, payment reference, order totals, and each participating store’s item snapshots and subtotal. The panel loads related store orders, items, and successful payment records. Admins can advance the order from `pending` to `processed`, then from `processed` to `delivered`. Each change requires confirmation and is rechecked under a row lock inside a database transaction. Other transitions are rejected.

## Store owner order management

The `store-orders.index` route is protected by the `store` gate. The list is paginated at 10 records and supports search, status, and date filters. Store owners cannot change the overall order status.

Both the list query and the details action scope orders through `store_orders.store_id` values belonging to the authenticated user. The side panel eager-loads only those owned store orders and their items. It shows only the owner’s store subtotals, commission, and vendor share, alongside the customer and delivery details needed to fulfill the owner’s part of an order. It does not show another store’s items or financial breakdown.

## Existing relationships and saved data

The pages use the existing `orders → store_orders → order_items` structure. A multi-store order remains one order: the details panel groups its saved order items under each `store_orders` record. Product names, variant names, SKUs, quantities, unit prices, line subtotals, store subtotals, commissions, and vendor shares come from saved order snapshots and records. Historical values are not recalculated from current product or commission settings.

Customer details are read from the `orders` table. Paystack references are read from the successful related `payments` record’s existing `paystack_reference` field; no reference column was added to `orders`.

## Payment emails

After a payment is confirmed, the customer confirmation email and a super admin notification are queued. The super admin email includes the order ID, customer details, payment reference, item breakdown, and a prompt to review the order. Separate metadata claim/queued timestamps prevent duplicate queueing when Paystack sends duplicate confirmations. Both queued mailables wait until database transactions commit before dispatch.

The configured queue connection defaults to `database`; a working queue worker is needed to deliver queued messages. A successful queue dispatch means the email is queued, not necessarily delivered. Delivery failures should be checked in the queue’s failed jobs and mail provider logs.

## Database and migrations

No migrations or schema changes were required. Existing `orders`, `store_orders`, `order_items`, and `payments` tables support the Stage 5 screens and notification guards. No per-store fulfillment status, packaging timestamp, or preparation workflow was added.

## Manual checks

1. Sign in as an admin and as a super admin. Open Orders, check search, status, store, and date filters, and confirm pagination shows at most 10 rows.
2. Open a multi-store order’s **View Info** panel. Confirm all stores and saved item details are grouped correctly, the customer and delivery details are present, and payment reference is shown.
3. Advance a pending order to processed and a processed order to delivered. Confirm the confirmation prompt, updated badge, and that delivered orders have no further status action.
4. Sign in as a store owner. Confirm only orders containing that owner’s stores appear. Open a multi-store order and confirm the panel shows only that owner’s store rows, items, and store-specific finances.
5. Try opening another store’s order through a modified details URL or Livewire action. It should not be returned.
6. Complete a payment using the normal flow. Confirm the customer email and super admin notification enter the configured queue and are delivered by the queue worker.
7. Replay a payment callback/webhook for an already confirmed payment. Confirm it does not queue duplicate customer or super admin messages.

No test orders, payment attempts, or synthetic accounts were created as part of this work.

## Verification and limitations

- PHP syntax checks passed for the changed payment service and mailables.
- Blade view cache compilation passed.
- The order routes were visible in `php artisan route:list --path=orders`.
- Manual browser, role, payment, and actual queue delivery checks remain for the user to perform.
- The order list intentionally excludes records unless they have both `paid_at` and a successful payment record, and their fulfillment status is `pending`, `processed`, or `delivered`. Payments recorded as successful while stock reconciliation leaves the order status `unpaid` are not presented as fulfillment-ready orders; they remain a Stage 4 reconciliation case.
- The project reports an existing trailing blank line in `routes/web.php` during `git diff --check`; it does not affect route registration.

Stage 5 is implemented. Stage 6 has not been started.
