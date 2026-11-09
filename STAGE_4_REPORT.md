# Stage 4 Implementation Report

This report documents the Stage 4 payment, inventory, receipt, and email behavior currently implemented in BlessedStores. It includes the later checkout and email UI changes made after the first Stage 4 implementation.

## 1. Checkout to Paystack

### Customer flow

1. The customer reviews their cart and enters delivery/contact details on `resources/views/store/⚡checkout.blade.php`.
2. Clicking **Place order** calls the Livewire `createOrder()` action.
3. `OrderCreationService` persists one order with status `unpaid`, saves its items grouped under store orders, and creates 30-minute stock reservations. It does not add the displayed Paystack fee estimate to the order total.
4. The checkout action saves the order ID in the session and immediately calls `OrderPaymentInitializationService`; it no longer pauses on the “Your order is ready” summary.
5. The payment initializer rechecks the saved order and reservation snapshots, creates the Paystack split from the existing vendor allocations, saves a local payment attempt and reference, and sends the persisted order amount in minor units to Paystack.
6. The customer is redirected to Paystack's hosted authorization URL.

If initialization fails, the saved order remains available in the session and checkout displays an error with a retry action. It does not ask the customer to re-enter delivery details or create a second order just to retry that same order.

### Fee behavior

The local checkout fee estimate is display-only. The submitted Paystack `amount` is derived from `Order.total_payable`, not the UI estimate or estimated customer total. Paystack applies the actual processing fee using the dashboard's customer fee setting. The persisted order amount and vendor allocation calculations exclude that fee.

The local estimate uses a simple formula and can differ from Paystack's actual charge. It is informational only.

## 2. Payment callback verification

`GET /payment/callback` is handled by `PaymentController::callback()` in `app/Http/Controllers/PaymentController.php`.

The callback:

- Reads the Paystack transaction reference from the callback query string.
- Calls `PaymentConfirmationService::verify()`, which looks up `payments.paystack_reference` and calls Paystack's verify API server-side through `PaystackService`.
- Requires the returned reference to equal the saved reference, transaction status to be `success`, currency to match the attempt, and amount fields to reconcile with the persisted expected order amount.
- Does not trust the callback redirect or browser-supplied amount as proof of payment.
- Redirects to checkout with an error if verification is unconfirmed or the Paystack API cannot be reached.

For customer-paid processing fees, the code compares Paystack's `requested_amount` to the locally expected amount. If `fees` is present, the gross `amount` must equal `requested_amount + fees`; if fee details are omitted but `requested_amount` exists, gross amount must be at least the requested amount. Older responses with no `requested_amount` must have `amount` equal the expected amount. Currency and success status are always required. Paystack describes `amount` in minor currency units and includes `requested_amount` in its response example: [Paystack Verify Payments](https://paystack.com/docs/payments/verify-payments/).

## 3. Webhook confirmation and API outage recovery

Endpoint: `POST /payment/paystack/webhook`

The endpoint is registered in `routes/web.php`. `bootstrap/app.php` excludes this path alone from CSRF verification. Other web routes retain CSRF protection.

`PaymentController::webhook()` reads the exact raw request body, validates the Paystack signature before decoding or changing any business data, ignores irrelevant signed event types, and handles `charge.success` through `PaymentConfirmationService::confirmSignedWebhook()`.

The signed webhook path does **not** call Paystack's API. This is the recovery path when the app cannot reach Paystack's verification endpoint but Paystack can reach the application's public webhook URL. It checks the signed event's transaction status, reference, currency, base amount, and fee details against the local payment attempt before recording success.

### Supported signature formats

`PaystackService::isValidWebhookSignature()` supports:

- Timestamped `Paystack-Signature`, validated against `PAYSTACK_WEBHOOK_SECRET` (`whsec_...`). The signed value is computed from timestamp, a period, and the exact raw body; timestamps outside the five-minute tolerance are rejected. Every supplied `v1` signature is checked with `hash_equals`.
- Legacy `x-paystack-signature`, validated as an HMAC SHA-512 of the exact raw body using `PAYSTACK_SECRET_KEY`, also compared with `hash_equals`.

Configure the signing secret that matches the signature format Paystack sends. The webhook URL must be publicly reachable over HTTPS. Invalid signatures receive HTTP 401. Local processing exceptions receive HTTP 500 so Paystack can retry. Mismatched successful transaction data receives HTTP 400. Unknown references and irrelevant event types are safely acknowledged without mutating orders or inventory.

## 4. Atomic payment and inventory confirmation

Both the callback verification path and the signed webhook path converge on the same order/payment and stock-finalization rules in `PaymentConfirmationService`.

Inside a database transaction, the service locks the payment and order rows. It then locks the order's reservations and the corresponding product/variant inventory rows. It uses persisted `order_items` and reservation rows as the inventory source of truth, including items from all participating stores.

When stock can be finalized:

- The payment becomes `success`; its `paid_at` and `verified_at` are recorded.
- The order's `paid_at` is set and its status changes from `unpaid` to fulfillment status `pending`.
- The reserved quantities are deducted from the correct product or variant inventory and reservations are marked `consumed`.

When reservations expired, their original quantities are reconciled against persisted order items. The service rechecks current inventory and competing active reservations under locks. If enough stock remains, it safely recovers the reservation and consumes stock. If stock is no longer available, the successful payment is still recorded and the order receives `paid_at`, but the order is not moved to `pending`; payment metadata receives `reconciliation_required` and a reason. No automated refund is started.

### Duplicate/concurrent handling

Payment and order row locks serialize competing callback/webhook requests. A successful payment attempt is recognized as already processed, so a repeated event does not transition the order or deduct stock again. Inventory and payment updates are in the same local transaction, so a failed database operation rolls them back together.

## 5. Customer receipt page

After a verified callback, `PaymentController::callback()` redirects to the named `payment.successful` route with the Paystack payment reference. The route is registered as a Livewire full-page route in `routes/web.php` and renders `resources/views/store/⚡payment-successful.blade.php`.

The receipt component's `mount()` method looks up a successful payment by reference and loads its associated order, store orders, and order items. It does not accept order details from the URL. The page displays a success/reconciliation message, order number, payment reference, order status, line items, order total, and a **Continue shopping** link to the home page.

The component uses `#[Layout('components.page-layout')]` and `#[Title('Payment Successful')]`. The shared page layout includes Vite's `resources/css/app.css`; receipt-specific styles are in that stylesheet. The receipt is not returned as a plain controller `view()`, which would bypass the Livewire page layout.

## 6. Confirmation email and email presentation

`PaymentConfirmationService::sendConfirmationEmail()` sends `App\Mail\OrderPaymentConfirmationEmail` to the email saved on the order. The template `resources/views/emails/order-payment-confirmation.blade.php` includes order line items, order total, and Paystack reference and says the order will be processed shortly.

Email delivery is attempted after local payment confirmation. Payment confirmation is not rolled back when mail transport fails. Email sent/claimed timestamps are stored in payment provider metadata to avoid routine duplicate sends. A later callback or webhook duplicate can retry delivery when the previous send did not record `sent_at` and there is no active claim.

The shared email styling lives in `resources/views/emails/partials/styles.blade.php`. All other templates in `resources/views/emails/` include it, including registration, password, store status/rejection/application, and verification emails. Their email-specific content and variables were preserved while aligning the background, card, header, typography, spacing, and footer with the order confirmation email.

### SMTP configuration

The local configuration uses Gmail SMTP on port 465. `config/mail.php` now maps legacy `MAIL_ENCRYPTION=ssl` to Laravel's `smtps` scheme when `MAIL_SCHEME` is empty, because port 465 expects implicit TLS. The order email was received in spam during manual use; inbox placement is controlled by the receiving mail provider and is not guaranteed by the application.

## 7. Reservation expiration scheduler

`app/Console/Commands/ReleaseExpiredStockReservations.php` defines `stock-reservations:release-expired`. It locks and marks expired reservations as `released` for unpaid orders, leaving paid orders untouched.

`routes/console.php` schedules that command every five minutes with `withoutOverlapping()`. Laravel's scheduler itself must be invoked every minute by the host. For this Windows/XAMPP workspace, `scheduler/BlessedStores-Laravel-Scheduler.xml` defines a Windows Task Scheduler task that calls `C:\xampp\php\php.exe artisan schedule:run` from the project directory. `README.md` explains how to import and configure it. The XML file is a definition; it is not automatically registered in Windows Task Scheduler.

## 8. Configuration and dashboard checklist

- Set `PAYSTACK_SECRET_KEY` on the server. It is never sent to frontend code.
- Set `PAYSTACK_WEBHOOK_SECRET` if Paystack sends the timestamped `Paystack-Signature` format. Legacy `x-paystack-signature` uses the API secret.
- Configure Paystack's webhook URL as `https://your-domain/payment/paystack/webhook` and enable `charge.success` delivery.
- Ensure the app is publicly reachable over HTTPS so Paystack can deliver webhooks.
- Configure the host to invoke `php artisan schedule:run` every minute for reservation cleanup.
- Configure mail using `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, and a compatible `MAIL_SCHEME` or `MAIL_ENCRYPTION`. For Gmail on port 465 with `MAIL_ENCRYPTION=ssl`, the app now resolves the scheme to `smtps`.
- No Stage 4 migration was added. Existing payment/order/reservation schema fields are reused.
- No split group, subaccount, commission rule, or Paystack allocation policy is created or recalculated by webhook processing.

## 9. Files changed or added for Stage 4 and follow-up UI work

- `app/Http/Controllers/PaymentController.php` — callback and webhook HTTP handling.
- `app/Services/PaymentConfirmationService.php` — provider response/event checks, atomic confirmation, stock finalization, and email handling.
- `app/Services/PaystackService.php` — provider API requests and webhook signature validation.
- `app/Services/OrderPaymentInitializationService.php` — existing Stage 3 initializer used by checkout; sends only the persisted order amount.
- `app/Services/OrderCreationService.php` — existing Stage 2 order and reservation creation used by checkout.
- `app/Models/Order.php`, `Payment.php`, `OrderItem.php`, `StoreOrder.php`, `StockReservation.php`, `Product.php`, `ProductVariant.php` — existing models/relationships used by the flow; no new Stage 4 tables.
- `routes/web.php` — callback, Livewire receipt, and webhook routes.
- `bootstrap/app.php` — webhook-only CSRF exclusion.
- `app/Console/Commands/ReleaseExpiredStockReservations.php` and `routes/console.php` — reservation cleanup command and schedule.
- `scheduler/BlessedStores-Laravel-Scheduler.xml` and `README.md` — Windows scheduler task definition and import guidance.
- `resources/views/store/⚡checkout.blade.php` — immediate redirect to payment after Place order; retry handling for an existing unpaid order.
- `resources/views/store/⚡payment-successful.blade.php` — Livewire receipt page.
- `resources/css/app.css` — receipt page styling.
- `app/Mail/OrderPaymentConfirmationEmail.php` and `resources/views/emails/order-payment-confirmation.blade.php` — payment confirmation email.
- `resources/views/emails/partials/styles.blade.php` and the other Blade files in `resources/views/emails/` — shared email theme.
- `config/services.php`, `.env.example` — optional Paystack webhook signing secret.
- `config/mail.php` — SMTP scheme compatibility for `MAIL_ENCRYPTION`.

## 10. Manual test plan

Use Paystack test mode and non-production test records. Do not test by charging a real card.

1. Submit Place order and confirm the order is created as `unpaid`, stock reservations are created, and the browser goes directly to Paystack without an intermediate order-summary screen.
2. Confirm Paystack receives the saved order amount only; the UI fee estimate is not part of the initialized amount. Confirm Paystack adds its actual customer fee in hosted checkout.
3. Complete a successful payment and check payment status, order `paid_at`, order status `pending`, inventory decrement, and consumed reservations.
4. Confirm redirect to `/payment/successful?reference=...`, displayed persisted order data, page title/layout/CSS, and home button.
5. Confirm one email reaches the order's saved customer address; inspect spam if it is not in inbox. Confirm the email includes line items, total, and payment reference.
6. Revisit the callback and replay the same successful webhook; confirm no second stock deduction, order transition, or duplicate email after `sent_at` is stored.
7. Send pending, failed, abandoned, invalid-signature, irrelevant-event, unknown-reference, and mismatched reference/amount/currency cases; none should mark an order paid or alter stock.
8. Test callback API outage with a successful signed `charge.success` webhook; the webhook should confirm locally without a Paystack API request, provided Paystack can reach the configured URL and the matching signature secret is configured.
9. Test webhook with each signature format actually enabled for the Paystack account. Confirm invalid and expired timestamp signatures are rejected.
10. Test concurrent callback/webhook deliveries and verify payment and stock effects occur once.
11. Test expired reservation with available stock and with unavailable stock; verify safe recovery in the first case and payment reconciliation metadata in the second.
12. Run the cleanup command or scheduler and confirm only expired reservations for unpaid orders are released.
13. Force email transport failure and confirm the payment remains recorded, the failure is logged, and a later callback/webhook can retry email.

## 11. Verification performed and remaining limitations

PHP syntax checks, Laravel route listing, Blade view compilation, and whitespace checks were run during implementation. Automated test suites and payment transactions were not run. The manual scenarios above remain for the project owner to perform.

The previously observed API connectivity failure requires a working, publicly reachable webhook endpoint for webhook recovery. The local database was not available to this coding session for repairing the specific already-paid order. The logged SMTP configuration was corrected, but email deliverability still depends on Gmail transport, recipient spam filtering, and sender reputation. The Windows scheduler task definition must still be imported on the host. Reconciliation is stored in payment metadata; there is no Stage 4 admin UI or refund automation.
