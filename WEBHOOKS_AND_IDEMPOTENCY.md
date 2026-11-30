# Webhooks and idempotency in BlessedStores

This guide explains two ideas that can sound abstract, then follows what they do in this project’s Paystack checkout.

## The short version

- A **webhook** is a server-to-server message. Paystack sends it to BlessedStores when an event happens, such as a successful payment. The customer does not have to return to the site for the message to arrive.
- **Idempotency** means that processing the same event more than once has the same lasting effect as processing it once. This matters because webhooks and browser requests can be retried or arrive more than once.

Think of a webhook like a courier sending a delivery update to a shop. A careful shop checks that the update is genuine, records the delivery once, and does not ship a second item if the courier repeats the message.

## Where webhooks fit in this checkout

There are two different ways BlessedStores hears about the payment:

1. **The customer callback:** After Paystack checkout, the customer’s browser is redirected to `/payment/callback?reference=...`. This is useful for showing the customer what happened, but depends on their browser and connection returning to the site.
2. **The Paystack webhook:** Paystack sends an HTTP `POST` directly to `/payment/paystack/webhook`. This can reach BlessedStores even if the customer closes the browser or cannot get back to the site.

The callback and webhook are separate deliveries of information about the same Paystack payment. Either can be processed first. The application must therefore tolerate both.

```mermaid
sequenceDiagram
    participant C as Customer browser
    participant P as Paystack
    participant W as BlessedStores webhook
    participant DB as BlessedStores database

    C->>P: Pay for the saved order
    P-->>C: Redirect to payment callback with reference
    C->>DB: Callback asks server to verify with Paystack
    P->>W: charge.success webhook (may retry)
    W->>W: Check signature and event fields
    W->>DB: Record payment and finalize or flag stock
    DB-->>W: Saved result
    W-->>P: HTTP response
    Note over C,DB: Callback and webhook can arrive in either order.
```

### The actual project files

- [Payment initialization](app/Services/OrderPaymentInitializationService.php#L23) creates a payment attempt for an existing unpaid order and stores its Paystack reference. It sends the base order amount to Paystack; the UI fee estimate is not part of that amount.
- [PaymentController::callback](app/Http/Controllers/PaymentController.php#L19) receives the customer’s redirect, asks the server to verify the reference with Paystack, then redirects to the success page only when the saved payment is confirmed (or already confirmed).
- [PaymentController::webhook](app/Http/Controllers/PaymentController.php#L46) receives Paystack’s server request. It checks the signature before interpreting the event, accepts `charge.success`, and passes its reference and data to the confirmation service.
- [Paystack webhook route](routes/web.php#L57) exposes the webhook URL. [CSRF configuration](bootstrap/app.php#L16) exempts this endpoint from Laravel’s browser-form CSRF check because Paystack is a separate server; the Paystack signature is the request authenticity check.
- [PaymentConfirmationService::verify](app/Services/PaymentConfirmationService.php#L27) handles callback verification by calling Paystack’s verify API.
- [PaymentConfirmationService::confirmSignedWebhook](app/Services/PaymentConfirmationService.php#L159) handles a signed success webhook directly, without needing another Paystack API request. This is useful when Paystack’s API cannot be reached but its signed event has reached the site.
- [Payment success page](resources/views/store/⚡payment-successful.blade.php) displays a payment already recorded as successful. Loading the page itself does not prove or mark payment as successful.

## How a webhook is checked

The webhook URL is public so Paystack can call it. That also means a stranger could try to send a fake request. BlessedStores therefore:

1. Reads the **raw request body** and signature headers.
2. Uses `PaystackService::isValidWebhookSignature` to validate Paystack’s HMAC signature. The comparison uses `hash_equals`, which avoids leaking whether a signature is partly correct. The timestamped signature also has a short time window; the legacy signature format is supported during Paystack’s transition.
3. Parses the JSON only after the signature check succeeds.
4. Ignores events other than `charge.success`.
5. Checks that the payment reference exists and that the payment status, reference, amount, currency, and fee/requested-amount data match the saved payment attempt.

A valid signature means “this body was signed by someone with the Paystack webhook secret.” It does not by itself mean “this is the right order or amount.” The reference and transaction fields are checked separately.

## Idempotency, in plain language

An idempotent operation can be repeated safely. For example, setting a payment’s status to `success` is naturally repeatable; deducting stock, sending an email, and creating a notification are side effects that need extra protection.

Why can repeats happen?

- Paystack may retry a webhook if it did not receive a successful HTTP response.
- The callback and webhook may both report the same payment.
- A browser may refresh or repeat a request.
- A request may succeed on the server, but its response may be lost on the way back.

The server cannot safely assume “I only received this once.” Instead it records enough state to recognize repeat work.

## Idempotency protections in this project

### 1. Payment state is checked under a database lock

Both payment-confirmation paths lock the saved payment and order in a database transaction, then check whether the payment is already successful. If another request completed it first, the later request returns `duplicate` without finalizing inventory again. The payment status and `paid_at` date are saved with the order status in that same transaction.

### 2. Stock reservations are consumed once

`finalizeStock()` checks the order’s reservation records. If reservations are already marked `consumed`, it verifies that their quantities match the order items and does not subtract the stock again. If a reservation expired and stock is no longer available, the payment is still recorded and flagged for administrative reconciliation; it does not oversell or automatically refund.

### 3. Email and in-app notifications have their own guards

The confirmation email, payment notifications, and super-admin email each use claim/queued/sent markers in `payments.provider_metadata`. In-app notifications also check for an existing notification for that order and event. These protections prevent the ordinary duplicate webhook/callback path from repeatedly queuing the same notices.

Email is queued separately from payment recording. Idempotency prevents duplicate queueing in the normal repeat path; the queue worker is still required to deliver queued mail.

There is an important practical limit: a database update and an external queue cannot be committed as one indivisible operation. The claim markers reduce duplicate sends, and ordinary exceptions release a claim, but an abrupt process failure at just the wrong moment may still need investigation. The core payment state and stock finalization are protected transactionally; external side effects such as email are best-effort and asynchronous.

### 4. Repeated checkout submissions are serialized

`OrderCreationService::create()` takes a cache lock for the current customer cart or guest cart token. A second simultaneous submission waits, then reads the cart again. After the first request creates the order and removes those cart lines, the second request sees an empty cart instead of creating another order from the same lines.

## What idempotency does not mean

- It does not mean Paystack sends each webhook exactly once. It means BlessedStores is built to handle repeats safely.
- It does not mean every failure is automatically repaired. A network outage may delay confirmation until a callback retry, webhook retry, or manual review.
- It does not replace signature, amount, currency, and reference checks.
- It does not guarantee that email is delivered. The queued job still needs a functioning worker and mail provider.

## Example: callback and webhook arrive together

Suppose the webhook locks the payment first. It validates the signed event, changes the payment to `success`, records `paid_at`, finalizes or flags stock, and commits. A moment later the browser callback verifies the same reference. It sees that the payment is already successful, returns `duplicate`, and redirects the customer to the success page. Stock is not deducted twice.

If the callback wins the race instead, the webhook later follows the same already-confirmed path. The order ends in the same state either way.

## Helpful distinction: callback vs webhook vs queue

| Term | Who sends it? | What it is for here |
|---|---|---|
| Callback | Paystack redirects the customer’s browser | Show the customer the result of server-side verification |
| Webhook | Paystack server calls BlessedStores | Notify the application of a payment event even when the customer does not return |
| Queue job | BlessedStores worker processes queued work | Send order emails asynchronously after payment/order changes |

The callback and webhook report payment events. The queue is an internal work system used for slower tasks such as sending email.

## Useful source links

- [Webhook signature and retries in PaymentController](app/Http/Controllers/PaymentController.php)
- [Signature generation and comparison in PaystackService](app/Services/PaystackService.php)
- [Payment confirmation, stock finalization, and notification guards](app/Services/PaymentConfirmationService.php)
- [Payment reference and Paystack initialization](app/Services/OrderPaymentInitializationService.php)
- [Official Paystack webhook documentation](https://paystack.com/docs/payments/webhooks/)
- [Official Paystack payment verification documentation](https://paystack.com/docs/payments/verify-payments/)
