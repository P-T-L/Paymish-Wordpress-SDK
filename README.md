# Paymish for WooCommerce

Take [Paymish](https://paymish.com) payments in a WooCommerce store. Customers pay on the Paymish page and come back to your shop. Works with the block checkout and the classic one.

**Documentation:** https://docs.paymish.com

## Install

1. [Download the plugin](https://github.com/P-T-L/Paymish-Wordpress-SDK/archive/refs/heads/main.zip).
2. In WordPress, open **Plugins**, **Add Plugin**, **Upload Plugin**, and choose the file.
3. Activate it, then open **WooCommerce**, **Settings**, **Payments**, **Paymish**.

Needs WooCommerce 8.3 or newer and PHP 7.4 or newer. Your site must use `https`, and the store currency must be Nigerian naira.

## Set up

1. Paste your test secret key (`sk_test_...`) from the [Paymish dashboard](https://dashboard.paymish.com/).
2. Copy the webhook address from the settings page into your Paymish dashboard, then paste the webhook secret back into WooCommerce. Test and live mode each have their own secret.
3. Buy something from your shop to try it.
4. When it works, paste your live key and secret and turn off **Test mode**. While test mode is on, a test payment marks an order as paid.

If your business has several webhooks, paste the code of this shop's webhook into **Webhook code**. Without it, only your default webhook is told about shop orders.

Set up the webhook even if payments seem to work without it. Some customers pay and close the page, and the webhook is how the shop hears about them.

## What it does with an order

| What happened | The order |
| :-- | :-- |
| Paid in full | Processing, or completed for downloads |
| Paid less than the total | On hold, with a note |
| Paid twice | Stays paid, with a note so you can refund the second one |
| Paid after the order was cancelled | Paid again |
| Cancelled by the customer | Still waiting, and they can try again |

The plugin always asks Paymish before it marks an order as paid. An address or a webhook message alone is never enough.

Refunds are not sent from WooCommerce. Make them in the Paymish dashboard.

## Test

With Docker running:

```bash
./tests/run.sh
```

It starts a throwaway shop with a stand-in for the Paymish API, runs the checks and removes it all. Use `KEEP=1 ./tests/run.sh` to keep the shop open on http://localhost:8077.

## License

[GPL-2.0-or-later](LICENSE)
