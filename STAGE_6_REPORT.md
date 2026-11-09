# Stage 6 Report: Guest Order Tracking

## Implemented

Guest order tracking is available at `/track-order`. The page is the existing Livewire file `resources/views/store/⚡track-order.blade.php`, rendered with the storefront `components.page-layout` and titled “Track Your Order”. It has an order ID form, loading feedback, validation and generic not-found errors, and a responsive status and item summary after a match.

## Lookup and data displayed

The tracker validates the existing `BS-YYYYMMDD-XXXXXXXX` order ID format and performs an exact lookup against the unique `orders.order_id` field. It does not ask for an email address, phone number, or account. It displays order ID, order date, payment state, fulfillment state, order total, and saved item names, variants, quantities, prices, and store grouping from the existing `orders → store_orders → order_items` relationships. The current status is queried again on Livewire renders, so the page reflects the latest database status.

The displayed information deliberately omits customer contact and delivery details, Paystack reference, numeric order ID, payment configuration, and internal administrative data. No tracking identifier or table was added, and checkout, payment confirmation, and fulfillment behavior were not changed.

## Security and rate limiting

- The public `/track-order` route has no login requirement.
- Order IDs are validated before lookup; only exact matches are queried.
- Tracking lookups are limited to 10 valid-format attempts per IP address per 60 seconds.
- Guests can only read the tracking summary. There are no order mutation actions.
- A generic not-found message is returned for unknown order IDs.
- Eager loading retrieves store orders, items, and the latest payment status without per-row queries.

## Files

- Modified `resources/views/store/⚡track-order.blade.php` to implement the page.
- Modified `routes/web.php` to register the public `track-order` route.
- Created `STAGE_6_REPORT.md`.

No migration or checkout change was needed.

## Verification and manual checks

- PHP syntax validation passed for the Livewire page.
- The `track-order` route appears in `php artisan route:list --path=track-order`.
- Blade view cache compilation passed.
- No test orders, customers, products, or payments were created.

Manual checks:

1. Open `/track-order` while logged out and submit a valid paid order ID; confirm current payment and fulfillment statuses, order date, total, and grouped item quantities display.
2. Submit a valid-format ID that does not exist; confirm the generic not-found message.
3. Submit malformed IDs; confirm validation feedback appears without a lookup.
4. Confirm customer email, phone, delivery address, numeric order key, and Paystack reference are not displayed.
5. Make more than 10 valid-format lookup attempts from one IP inside 60 seconds; confirm further requests are rate limited.
6. Check an unpaid order and confirm its payment and fulfillment states are represented accurately.

Manual browser checks remain for the user. Stage 6 guest tracking is implemented; no later stage was started.
