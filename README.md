# Alad Payment Gateway for WooCommerce

Accept Telebirr, CBE and other Ethiopian bank and wallet payments in your
WooCommerce store through [Alad](https://alad.et) hosted checkout. Every payment
is verified with the bank or wallet before the order is marked paid.

- Works with the classic checkout **and** the Cart & Checkout blocks
- Compatible with High-Performance Order Storage (HPOS)
- Webhook + return-page confirmation, so orders update even when one of them is missed
- No Composer dependencies at runtime; uses the WordPress HTTP API

## Requirements

- WordPress 6.0+, WooCommerce 7.0+, PHP 7.4+
- Store currency set to **Ethiopian Birr (ETB)**
- An Alad API key from the [dashboard](https://dashboard.alad.et)

## Install

1. Download `alad-woocommerce.zip` from the [latest release](https://github.com/aladpay/alad-woocommerce/releases/latest).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, then **Activate**.
3. Go to **WooCommerce → Settings → Payments → Alad**, paste your API key and enable it.

## How it works

```
Customer ──Place order──▶ WooCommerce ──create checkout──▶ Alad API
    ▲                                                          │
    └──────────── redirect to pay page (pay.alad.et) ◀─────────┘
Customer pays with bank / wallet; Alad verifies it at the source
Alad ──webhook──▶ /?wc-api=alad_webhook ──re-fetch session──▶ Alad API ──▶ order "Processing"
Customer ──returns──▶ order-received page (also re-checks if still pending)
```

| Alad session status | WooCommerce order |
|---|---|
| `paid` / `completed`, amount and currency match | **Processing** (`payment_complete`, reference stored as transaction ID) |
| `paid` but amount short or currency differs | **On hold**, with an order note to review |
| `failed` / `expired` | **Failed** (customer can retry from *My account*) |
| `cancelled` | **Cancelled** |

Alad webhooks are not signed, so the plugin never trusts the webhook body: it
looks the session up again with your API key and updates the order from that answer.

## Settings

| Setting | Notes |
|---|---|
| Title / Description | What customers see at checkout. |
| API key | From the Alad dashboard. Checked against the API when you save. |
| Checkout lifetime | Minutes before the pay page expires (optional). |
| API base URL | Only change for a sandbox. |
| Debug log | Writes to **WooCommerce → Status → Logs** (source `alad`). Errors are always logged. |

### Hooks

- `alad_wc_checkout_params` *(filter)* — change the body sent to `POST /api/v1/checkout/session`
  (for example to add `settlement_accounts` or extra `metadata`). Receives `($params, $order)`.
- `alad_wc_icon` *(filter)* — change the checkout icon URL.

## Development

```bash
composer install
composer analyse   # PHPStan (level 6) against WordPress + WooCommerce stubs
composer test      # PHPUnit with lightweight WP/WC fakes
bash bin/build-zip.sh
```

Tag `vX.Y.Z` to publish a release with the installable zip attached.

## License

GPL-2.0-or-later
