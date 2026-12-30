# Payments and billing

Mira includes a production-oriented billing layer for SaaS plans. Customers choose a plan,
billing cycle and payment gateway under **Usage & billing**; Mira creates a hosted checkout,
verifies the result server-to-server, records webhooks idempotently, issues invoices and
activates plan entitlements. Refunds are issued from the admin payment record.

Supported gateways: **Stripe, PayPal, Razorpay, Paystack, SSLCommerz, bKash and Nagad**.

## 1. Plans and billing model

Three plans ship enabled in both the terminal seeder and the bundled clean database:

| Slug | Name | Monthly | Yearly | Currency | Daily delivery units |
| --- | --- | --- | --- | --- | --- |
| `free` | Free | 0 | 0 | USD | 1,000 |
| `growth` | Growth | 19.00 | 190.00 | USD | 50,000 |
| `scale` | Scale | 99.00 | 990.00 | USD | 500,000 |

- Prices are entered in major units in the admin form and stored as integer **minor units**
  (cents, paise, kobo, poisha) against the plan's own currency.
- Every plan can carry its own currency. The default fallback plan must be free, must stay
  active and is applied automatically when a subscription lapses or a payment is fully
  refunded. Promote another free plan before changing the default.
- A plan with payment or subscription history cannot be deleted; disable it instead.
- Each plan has **Landing page** and **Pricing page** visibility checkboxes under
  **Admin -> Billing -> Plans**. Only active plans are eligible; the landing page and the
  public pricing page render enabled plans dynamically from these flags, with centered
  pricing cards. The bundled pricing page uses the `pricing` template and does not need
  hand-written price HTML.
- Paid plans are one-time purchases for the selected cycle (monthly or yearly). They do not
  auto-renew. Paying again while the same plan is active extends the expiry from the current
  expiry date. Paying for a different plan starts from the payment date.
- Billing settings live under **Admin → Settings → Billing**:

| Setting | Purpose |
| --- | --- |
| `billing.currency` | Default currency suggested when creating a plan (`USD`). |
| `billing.invoice_prefix` | Invoice number prefix (`INV`), producing `INV-YYYY-000123`. |
| `billing.notes` | Internal note shown on the payment gateways admin page. |

> The configuration JSON backup contains settings, pages, menus, redirects and email
> templates. It does **not** contain plans, gateways, payments, subscriptions, refunds or
> invoices. Use a **database backup** for those. Gateway credentials are additionally
> encrypted with `APP_KEY`, so a database restored on a different installation also requires
> the matching `APP_KEY`.

## 2. Configuring a gateway

1. Open **Admin → Billing → Payment gateways**.
2. Edit a gateway and choose **Sandbox (test)** or **Live** mode.
3. Pick a charge currency supported by that gateway and set the **exchange rate**
   (`1 <plan currency> = ? <gateway currency>`). Use `1` when plan and gateway currencies are
   identical. Mira converts the plan price with this rate and rounds to the gateway's minor
   units when creating the payment; the original plan amount, currency and rate are stored on
   the payment record.
4. Enter the provider credentials. Secret fields are write-only: leave a secret blank to
   keep the stored value, or type a new value to rotate it. Node / RSA keys can be pasted as
   multi-line PEM text.
5. Save. Credentials are validated before saving, and a gateway cannot be enabled until all
   required credentials are present. Enable it from the gateway list or with the **Enabled**
   checkbox.

Stripe credentials are also shape-checked before saving: the secret key must start with
`sk_test_`/`sk_live_` (or restricted `rk_test_`/`rk_live_`), test keys must be used in
Sandbox mode and live keys in Live mode, and the webhook signing secret must start with
`whsec_`. Pasting a webhook URL into the signing-secret field is rejected, and the gateway
edit page shows a warning when existing stored credentials look invalid without revealing
the secret values.

Credentials are stored encrypted in `payment_gateways.credentials` (`encrypted:array`).
Never commit the database or `.env` to version control; changing `APP_KEY` makes stored
gateway credentials unreadable and they must be entered again.

### Provider reference

| Gateway | Code | Charge currencies | Required fields | Webhook |
| --- | --- | --- | --- | --- |
| Stripe | `stripe` | USD, EUR, GBP, CAD, AUD, NZD, SGD, HKD, JPY, INR, MYR, THB, BRL, MXN, SEK, NOK, DKK, CHF, PLN, CZK, AED, SAR, ZAR | `secret_key`, `webhook_secret` (`publishable_key` optional) | Yes |
| PayPal | `paypal` | USD, EUR, GBP, CAD, AUD, JPY, SGD, HKD, NZD, MYR, PHP, THB, BRL, MXN, PLN, SEK, NOK, DKK, CHF | `client_id`, `client_secret`, `webhook_id` | Yes |
| Razorpay | `razorpay` | INR | `key_id`, `key_secret`, `webhook_secret` | Yes |
| Paystack | `paystack` | NGN, GHS, ZAR, KES, USD | `secret_key` (`public_key` optional) | Yes |
| SSLCommerz | `sslcommerz` | BDT, USD, EUR, GBP, INR, PKR | `store_id`, `store_password` | Yes (IPN) |
| bKash | `bkash` | BDT | `app_key`, `app_secret`, `username`, `password` | No — server verification only |
| Nagad | `nagad` | BDT | `merchant_id`, `merchant_number`, `public_key`, `private_key` (`ip` optional) | No — server verification only |

Notes on each provider:

- **Stripe** uses hosted Checkout Sessions. Use test keys (`sk_test_…`) in sandbox mode and
  live keys (`sk_live_…`) in live mode. The webhook signing secret starts with `whsec_` and
  comes from the Stripe webhook endpoint (or `stripe listen` output); it is a secret string,
  never the endpoint URL such as `https://example.com/payments/webhook/stripe`.
- **PayPal** uses REST Orders v2 with an approve link. Sandbox uses
  `https://api-m.sandbox.paypal.com`; live uses `https://api-m.paypal.com`. The payment is
  captured on return when the order is approved.
- **Razorpay** uses Payment Links. The return signature is verified with `key_secret` and
  the payment is confirmed by fetching the captured payment. Use test keys (`rzp_test_…`) in
  sandbox mode.
- **Paystack** uses transaction initialize/verify. Webhooks are signed with HMAC-SHA512 using
  `secret_key`. Use `sk_test_…` in sandbox mode and `sk_live_…` in live mode.
- **SSLCommerz** creates a checkout session with `gwprocess/v4/api.php` and validates every
  return/IPN through `validationserverAPI.php`. Sandbox uses
  `https://sandbox.sslcommerz.com`; live uses `https://securepay.sslcommerz.com`.
- **bKash** uses Tokenized Checkout. The token is granted with `app_key`/`app_secret` and the
  merchant `username`/`password`. Sandbox uses
  `https://tokenized.sandbox.bka.sh/v2/tokenized-checkout`; live uses
  `https://tokenized.pay.bka.sh/v2/tokenized-checkout`. There are no signed webhooks;
  Mira executes/queries the payment on return and reconciles pending payments with the
  billing task.
- **Nagad** requires PEM-encoded RSA keys. The merchant public/private key pair must match
  the Nagad merchant account; the Nagad exchange public key is supplied by Nagad. Sandbox
  uses `http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs`; live uses
  `https://api.mynagad.com/api/dfs`. If your account is IP-restricted, enter the whitelisted
  IP so it is sent as `X-KM-IP-V4`. There are no signed webhooks; Mira verifies the return
  with Nagad and reconciles pending payments with the billing task.

## 3. Webhook and return URLs

Mira builds both URLs from `APP_URL`. If Mira is installed in a subfolder, include it in
`APP_URL` (for example `https://example.com/mira`). Webhooks must reach the **public host**,
not the admin host, and the site must be publicly reachable over HTTPS in live mode.

Return URL pattern (sent to the gateway automatically, no provider setup needed):

```text
https://example.com/payments/return/{gateway}?payment={reference}
```

Webhook URL pattern (configure in the provider dashboard):

| Gateway | Webhook URL | Recommended events |
| --- | --- | --- |
| Stripe | `https://example.com/payments/webhook/stripe` | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `payment_intent.succeeded`, `payment_intent.payment_failed`, `charge.refunded`, `refund.created`, `refund.updated`, `refund.failed`, `charge.refund.updated` |
| PayPal | `https://example.com/payments/webhook/paypal` | `CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.PENDING`, `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.DECLINED`, `PAYMENT.CAPTURE.FAILED`, `PAYMENT.CAPTURE.REFUNDED`, `PAYMENT.CAPTURE.REVERSED` |
| Razorpay | `https://example.com/payments/webhook/razorpay` | `payment_link.paid`, `payment_link.partially_paid`, `payment.captured`, `payment.failed`, `refund.created`, `refund.processed`, `refund.failed` |
| Paystack | `https://example.com/payments/webhook/paystack` | `charge.success`, `refund.processed`, `refund.pending`, `refund.failed` |
| SSLCommerz | `https://example.com/payments/webhook/sslcommerz` | IPN: enable the IPN URL in the SSLCommerz merchant panel (success/fail/cancel IPN posts include `tran_id` and `val_id`). |
| bKash | — | No webhook endpoint; the endpoint rejects callbacks. |
| Nagad | — | No webhook endpoint; the endpoint rejects callbacks. |

The exact URL is shown with a copy button when editing each gateway. Webhook processing:

- The CSRF middleware is excluded for `/payments/webhook/*`; signatures are verified inside
  each driver instead.
- Every verified delivery is stored in `payment_events` and deduplicated by
  `(gateway_code, event_id)`. Replays return `200` with `duplicate: true`.
- Invalid signatures/payloads return `400`; unknown or disabled gateways return `404`.
- Events for unknown payments are recorded as `ignored` and acknowledged with `200` so the
  provider does not retry forever.
- Amount and currency are checked against the payment before activation. A mismatch fails
  the verification instead of granting the plan.
- A verified paid event can promote a payment that was previously cancelled or marked
  failed. An already-paid payment is never downgraded by a late failure event.
- Refund events settle matching pending refunds, update `payments.refunded_amount`, and
  create a synthetic completed refund when a refund was issued outside Mira (for example in
  the provider dashboard). Stripe sends `refund.created`, `charge.refunded` and
  `refund.updated` for the same refund; Mira deduplicates them by refund ID/UUID and treats
  `charge.refunded`'s `amount_refunded` as a cumulative total so each refund is booked once.

## 4. Checkout and entitlement flow

1. A signed-in customer opens **/app/usage**, picks one of their projects, a paid active
   plan, a monthly or yearly cycle, and an enabled gateway.
2. `PaymentService::createCheckout()` validates ownership, plan activity, gateway status,
   credentials, currency and exchange rate, then creates a pending `Payment` with a unique
   reference and an idempotency key. A repeat submission with the same key inside 30 minutes
   returns the existing pending payment instead of creating a second charge.
3. The customer is redirected to the hosted checkout (or a redirect page for
   POST-redirect handoffs).
4. Returning to `/payments/return/{code}?payment={reference}` triggers server-to-server
   verification. Pending payments are updated only from the verified provider result, never
   from query parameters alone. A verified paid webhook arriving later can still complete a
   cancelled/failed payment; paid payments are never downgraded.
5. On the first verified paid state, inside a database transaction, Mira:
   - updates the project's `plan`, `plan_id`, `daily_limit`, `plan_expires_at` and
     `subscription_status`;
   - marks previous active subscriptions for that project as `superseded` and creates a new
     active `Subscription` ending after 1 month or 12 months (extending from the current
     expiry if the same plan is still active);
   - creates a paid `Invoice` with sequential numbering (`billing.invoice_prefix` +
     year + zero-padded id);
   - sends the `payment-receipt` and `invoice-ready` email templates.
6. A full refund cancels the active subscription, downgrades the project to the default free
   plan and sends `subscription-cancelled`. A partial refund records the amount without
   removing the plan.

Copies of invoices are available to the customer in **Usage & billing** and to
administrators on the payment detail page.

### Local and demo checkouts with Stripe test mode

Mira never simulates a successful payment and there is no local mock checkout page.
Local and demo installs use the same real gateway drivers as production. To test the
complete checkout flow locally with Stripe's sandbox:

1. Create a Stripe test-mode secret key and publishable key in the Stripe Dashboard
   (keys start with `sk_test_` and `pk_test_`). Stripe cannot reach a private LAN address
   such as `http://192.168.1.100:8000`; for local webhook testing run Stripe CLI on a
   machine that can reach Mira and forward to localhost:

   ```bash
   stripe listen --api-key sk_test_... \
     --forward-to http://localhost:8000/payments/webhook/stripe \
     --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired,payment_intent.succeeded,payment_intent.payment_failed,charge.refunded,refund.created,refund.updated,refund.failed,charge.refund.updated
   ```

   Keep the process running and copy the `whsec_...` signing secret printed by that
   listening session into the Stripe **Webhook signing secret** field. Do not paste the
   webhook URL there, and note that restarting `stripe listen` prints a new secret. For a
   public HTTPS install, register `https://example.com/payments/webhook/stripe` in the
   Stripe Dashboard and copy the endpoint's signing secret instead.
2. Put the test keys in `.env` (or enter them directly under
   **Admin -> Billing -> Payment gateways -> Stripe**). Use the `sk_test_...` API secret key
   and the `whsec_...` signing secret; never paste the endpoint URL into a secret field.

   ```dotenv
   STRIPE_TEST_SECRET_KEY=sk_test_...
   STRIPE_TEST_PUBLISHABLE_KEY=pk_test_...
   STRIPE_TEST_WEBHOOK_SECRET=whsec_...
   ```

3. If outbound HTTPS fails with `cURL error 60` (common on Windows/XAMPP when
   `curl.cainfo` and `openssl.cafile` are unset), set `MIRA_CA_BUNDLE` in `.env` to a
   readable CA bundle such as `C:\xampp\apache\bin\curl-ca-bundle.crt`. Leave it empty to
   let Mira auto-detect the PHP/OS trust store and fall back to the bundled Mozilla bundle
   `resources/certs/cacert.pem`. Never disable TLS verification. Run
   `php artisan config:clear` if configuration is cached.
4. Run `php artisan db:seed --class=DemoSeeder` to create the demo workspace. When the
   Stripe test keys are present, the seeder enables Stripe in **Sandbox** mode with those
   credentials and no simulated checkout flag. Without keys, Stripe remains disabled and
   unconfigured so the admin UI can show its real setup state.
5. Upgrade a project under **Usage & billing**. Mira creates a real Stripe Checkout
   Session and redirects to Stripe's hosted page. Pay with Stripe's standard test card
   `4242 4242 4242 4242`, any future expiry date and any CVC. You can use Stripe's test
   decline cards (for example `4000 0000 0000 0002`) to exercise failure handling.
6. Stripe returns to `/payments/return/stripe?payment=...&session_id=...`. Mira verifies
   the session server-to-server with the Stripe API and activates the plan only after
   Stripe reports the session as paid. The webhook endpoint verifies the `Stripe-Signature`
   header, records the real event idempotently and applies refund events without
   double-counting.

The same flow works for the other gateways when their sandbox credentials are saved in
the admin panel; only Stripe has dedicated `.env` test-key shortcuts for the demo seeder.

## 5. Sandbox to live checklist

1. Set `APP_URL` to the public HTTPS URL (including any subfolder) and serve the public host
   over HTTPS.
2. Create test/sandbox credentials at the provider and register the webhook URL (where
   supported) with the events listed above.
3. Leave the gateway in **Sandbox** mode and run a full test payment: checkout → return →
   invoice and plan active → admin refund (partial and full) → webhook processed.
4. Confirm `payment_events` and the payment detail page show verified events, and that
   duplicate webhook deliveries are acknowledged as duplicates.
5. Replace credentials with live values, update the provider webhook to the live endpoint if
   the provider uses separate sandbox/live webhooks, switch **Mode** to **Live**, and enable
   the gateway.
6. Make a small live payment and refund it before announcing billing.
7. Configure the scheduler (see below) so pending payments are reconciled and lapsed
   subscriptions are downgraded. Shared-hosting panels that only run daily jobs should still
   call the billing task at least daily; a 15-minute schedule is recommended.

## 6. Refunds

- Refunds are issued from **Admin → Billing → Payments → (payment) → Issue refund**. Only
  paid (or partially refunded) payments can be refunded, up to the remaining balance.
- Pending refunds reserve the refundable balance so two concurrent refunds cannot exceed
  the captured amount.
- Completed refunds update `payments.refunded_amount` and set the payment status to
  `partially_refunded` or `refunded`.
- A full refund cancels the subscription, downgrades the project to the default plan (only
  when no other active subscription exists) and emails the customer.
- Provider-async refunds stay **Pending** until a verified refund webhook settles them or a
  later reconciliation does. Unsupported or failed refund requests are recorded as failed
  with the reason and do not consume the refundable balance.
- If a refund is issued outside Mira, the provider's refund webhook is recorded and applied
  automatically.

## 7. Scheduled reconciliation

The `billing` task is registered with Laravel's scheduler every 15 minutes and is available
through the task runner and web cron:

```bash
php artisan mira:run-task billing
https://example.com/cron/{token}?task=billing
```

On each run it:

1. marks pending payments past `expires_at` (24 hours after creation) as `expired`;
2. asks each gateway to reconcile up to 50 recent pending payments (created within the last
   two days) that have a gateway order id — covering missed webhooks and bKash/Nagad, which
   have no webhooks;
3. expires active subscriptions whose `ends_at` has passed, downgrading the project to the
   default plan when no other active subscription remains and `plan_expires_at` has passed.

The task output reports `expired_payments`, `reconciled`, `expired_subscriptions` and
`downgraded` counts. Every run is stored in `cron_runs` and shown under **Admin → Cron &
tasks**. Administrators can also press **Reconcile** on a pending/processing payment detail
page.

## 8. Security notes

- Protect `.env` and `APP_KEY`; gateway credentials are encrypted with `APP_KEY`. Rotating
  `APP_KEY` requires re-entering gateway credentials.
- Keep the webhook URL on the public host and never expose the admin panel to webhook
  traffic. Webhooks are unauthenticated at the HTTP layer and verified by provider
  signature or server-side validation before use.
- Secret credential fields are write-only in the admin UI and omitted from audit payloads.
- Use HTTPS and set `SESSION_SECURE_COOKIE=true` in production.
- Test gateway credentials in sandbox mode only; switch to live only after the checklist
  above.
- Restrict admin access with `ADMIN_ALLOWED_IPS` and review the audit log for plan,
  gateway and refund changes.

## 9. Troubleshooting

| Symptom | Fix |
| --- | --- |
| Gateway cannot be enabled | Complete every required credential field and save; secret fields left blank keep the previous stored secret. Nagad requires valid PEM RSA keys. Stripe keys must match the selected mode and the signing secret must start with `whsec_`. |
| Stored credentials warning on the Stripe gateway | The stored secret key or webhook signing secret has the wrong shape. Re-enter the `sk_test_`/`sk_live_` API key or the `whsec_...` signing secret from Stripe; do not paste the webhook URL into a secret field. |
| Checkout fails with `cURL error 60` / `unable to get local issuer certificate` | PHP has no CA trust store configured. Set `MIRA_CA_BUNDLE` to a readable CA bundle (for example XAMPP's `C:\xampp\apache\bin\curl-ca-bundle.crt`) or configure `curl.cainfo`/`openssl.cafile` in `php.ini`; Mira otherwise auto-detects common OS stores and the bundled `resources/certs/cacert.pem`. Never disable TLS verification. |
| Customer checkout says the gateway is unavailable | The gateway is disabled or not configured, or the plan is free/inactive. Check **Billing → Payment gateways** and **Plans**. |
| Webhook returns `400` | Signature verification failed: check the webhook secret / webhook ID / provider keys match the endpoint, and that the raw body reaches Mira unmodified. For Stripe, the signing secret starts with `whsec_`; a URL or API key in that field will fail. |
| Webhook returns `404` | Unknown gateway code or the gateway is disabled. Enable it and copy the exact webhook URL. |
| Stripe webhooks never arrive on a local/LAN install | Stripe cannot reach private IPs such as `192.168.x.x`. Use `stripe listen --forward-to http://localhost:8000/payments/webhook/stripe` with the event list above and save the active listener's `whsec_...` secret, or expose the public HTTPS webhook URL through a tunnel. |
| Payment stays pending after checkout | The customer may not have completed the gateway step, or the return was interrupted. Use **Reconcile** on the payment or run the `billing` task; check `payment_events` for missing/ignored webhooks. |
| Refund stays pending | The provider processes refunds asynchronously. Wait for the refund webhook or reconcile/check the provider dashboard; the balance stays reserved while pending. |
| Plan did not activate | Check the payment status and `payment_events`; a signature failure or amount/currency mismatch rejects activation. Verify plan and gateway currency/exchange rate. |
| bKash/Nagad return fails | Ensure `APP_URL` is reachable from the provider, credentials/mode match the provider environment, and for Nagad that the RSA key pair and whitelisted IP are correct. |
