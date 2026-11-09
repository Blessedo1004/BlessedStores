# Stage 6: Guest Order Tracking — BlessedStores

Implement the remaining part of Stage 6 of my existing Laravel multi-vendor e-commerce application, BlessedStores.

**Important:** Customer order history and authenticated customer order details have already been implemented. Do not recreate, modify, or duplicate those features unless a small integration change is absolutely necessary.

Your task is exclusively to implement guest order tracking.

## 1. Inspect the existing implementation first

Before making changes, inspect:

- The existing `orders` table and Order model.
- The existing `order_id` field and how it is generated.
- Existing order creation and guest checkout logic.
- Existing order status and payment status fields.
- Existing customer order details implementation.
- Existing routes, authentication, middleware, and authorization.
- Existing Livewire 4 page patterns.
- The existing `pages/orders` folder and its organization.
- Existing dashboard layouts and frontend styling.

Inspect previous pages for reference. Follow the existing naming conventions, Livewire implementation patterns, layouts, navigation, and styling.

Reuse existing functionality wherever possible.

## 2. Guest order tracking

Create a guest order tracking page that allows customers who checked out without registering or logging in to check their order status.

### Tracking process

1. During guest checkout, the customer receives an order confirmation containing their existing `order_id`.
2. The customer visits the Guest Order Tracking page.
3. They enter their `order_id`.
4. The application searches for the matching order.
5. If an order is found, display its current status and relevant order information.
6. If no matching order exists, display an appropriate error message.

**Use the existing `order_id` field.**

Do not introduce another tracking reference or generate a separate public order identifier.

Do not require the guest to provide their email address, phone number, or create an account to track an order.

## 3. Tracking page interface

Create a clean, responsive page consistent with the existing BlessedStores design.

The page should include:

- A heading explaining guest order tracking.
- A short instruction telling customers to enter the `order_id` received after checkout.
- An input field for the order ID.
- A Track Order button.
- Appropriate loading feedback.
- Validation and error messages.
- An order-not-found state.

When a matching order is found, display:

- Order ID.
- Order date.
- Payment status.
- Overall order fulfillment status.
- Order total.
- Relevant product and quantity information.
- Relevant store information where appropriate.

Use the existing order relationships:

`orders → store_orders → order_items`

Do not introduce redundant relationships or database structures.

## 4. Order status display

Use the existing order statuses:

- `unpaid`: Payment has not been successfully confirmed.
- `pending`: Payment has been confirmed and the order is awaiting fulfillment.
- `processed`: The order has been prepared by participating stores and pickup/delivery has been arranged.
- `delivered`: The order has been delivered to the customer.

Display the current status clearly, preferably with a simple visual progress indicator.

The tracking page must always reflect the latest status stored in the database.

Do not allow guests to modify order information, payment information, or order status.

## 5. Security and performance

- Validate the submitted `order_id`.
- Ensure the lookup uses the existing unique `order_id` field.
- Apply rate limiting to prevent automated order-reference guessing.
- Avoid exposing the numeric database ID as the tracking identifier.
- Do not expose sensitive customer information, private payment data, or internal administrative information.
- Do not expose Paystack secret keys or transaction configuration.
- Only retrieve the information necessary for displaying the order.
- Use appropriate eager loading to avoid N+1 queries.
- Return a generic order-not-found message when no matching order exists.
- Ensure unauthorized users cannot use the tracking page to modify orders.

Anyone possessing a valid `order_id` will be able to view the permitted tracking information. Keep the displayed information appropriate for this access model.

## 6. Page location and implementation conventions

- Create the new page inside the existing `store/track-order` filw.
- Inspect that folder before creating files.
- Follow the existing Livewire 4 implementation patterns.
- Inspect previous pages for reference.
- Reuse existing layouts and components.
- Maintain the existing BlessedStores theme.
- Ensure the page works on mobile and desktop.
- Avoid unnecessary JavaScript, Alpine.js, or additional dependencies.

## 7. Explicit exclusions

Do not implement or recreate:

- Authenticated customer order history.
- Authenticated customer order details.
- Customer account registration or login.
- A separate guest tracking reference.
- Email or phone verification for tracking.
- New order tables or tracking tables.
- New order status fields.
- Delivery or courier tracking.
- Payment initialization or verification.
- Paystack webhook processing.
- Refund processing.
- Changes to the existing checkout workflow unless absolutely necessary to make the existing `order_id` available to guests.

## 8. Final report and manual testing

I will perform testing myself.

Do not create test customers, orders, products, or payment records.

After implementation, provide a concise report covering:

1. Files created or modified.
2. How guest order lookup works.
3. How the existing `order_id` is used.
4. How order information and relationships are retrieved.
5. Security and rate-limiting measures.
6. Manual testing steps.
7. Any unresolved issues or limitations.

Implement guest order tracking only. Preserve the existing customer order history, customer order details, checkout, payment, and fulfillment functionality.