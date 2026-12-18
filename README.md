# Coinsnap Pay-per-comment for WordPress

**Bitcoin pay-per-comment plugin for WordPress — require a small Bitcoin or Lightning payment before a comment is published, using Coinsnap or your own BTCPay Server.**

Coinsnap Pay-per-comment puts a payment in front of the comment form. A visitor writes a comment, a payment window opens on the same page, and once the payment is confirmed the comment is approved and published automatically.

A small payment per comment keeps spam out without captchas and lets a site earn from its discussion. The amount is set in satoshis and can differ per post type.

Coinsnap is **Bitcoin payment software for merchants** and a brand of **Onlineshop24 d.o.o., Serbia**.

## Key features

- **Bitcoin and Lightning payment** before a comment is published
- Amount in satoshis, set separately for posts, pages, WooCommerce product reviews and custom post types
- Payment window opens on the page; the visitor is not sent away
- Comment is approved automatically when the payment is confirmed
- A comment is published only after the payment server itself confirms the invoice is settled for the amount asked
- Support for **Coinsnap** and **BTCPay Server**
- BTCPay Server setup wizard
- Email to the site admin when a comment is paid, optionally to the comment author too
- Honeypot field and per-IP rate limit against bots
- Takes over the API keys of another configured Coinsnap plugin, so you enter them once
- Works with WooCommerce product reviews
- **Non-custodial / self-custody** payment model

## Current release

The current version in this repository is **1.0.2**. The [WordPress Plugin Directory](https://wordpress.org/plugins/coinsnap-bitcoin-pay-per-comment/) still lists 1.0.0.

- WordPress **6.2 or newer**
- PHP **7.4 or newer**
- Tested up to **WordPress 7.2**

## How it works

1. Install and activate the plugin.
2. Connect **Coinsnap** or your own **BTCPay Server**.
3. Enable the post types whose comments should be paid and set an amount in satoshis for each.
4. A visitor submits a comment and the payment window opens.
5. The visitor pays via Lightning or on-chain Bitcoin.
6. The comment is published and you receive an email.

Existing comments are not affected. A comment whose payment is never completed stays unpublished; you can still approve it by hand in **Comments**.

## Coinsnap or BTCPay Server

The plugin supports two payment-provider setups:

- **Coinsnap** — for users who want to accept Bitcoin and Lightning without operating their own payment infrastructure.
- **BTCPay Server** — for users who want to connect their own self-hosted BTCPay Server.

## Settlement

With Coinsnap, payments can be settled to a compatible Bitcoin or Lightning wallet. One option is the [Coinsnap Wallet](https://coinsnap.io/wallet/).

Depending on the merchant setup and supported partner integrations, Bitcoin payments can also be converted and settled to a bank account.

Coinsnap follows a non-custodial approach and does not hold merchant Bitcoin.

## Installation

### Install from GitHub

1. Download this repository as a ZIP archive.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, select the ZIP and click **Install Now**.
3. Activate the plugin.
4. Go to **Coinsnap Pay-per-comment** in the WordPress admin and connect Coinsnap (Store ID and API Key from your [Coinsnap account](https://app.coinsnap.io/login)) or BTCPay Server (enter the server URL and click **Generate API Key**).
5. In **Post Type Settings**, enable the post types you want and set an amount for each.
6. Make a test comment while logged out before relying on it.

### Install from WordPress.org

Search for **Coinsnap Pay-per-comment** under **Plugins → Add New**, install and activate it, then follow steps 4 to 6 above.

## Resources

- [WordPress Plugin Directory](https://wordpress.org/plugins/coinsnap-bitcoin-pay-per-comment/)
- [Coinsnap website](https://coinsnap.io/)
- [Coinsnap Wallet](https://coinsnap.io/wallet/)
- [Coinsnap API documentation](https://docs.coinsnap.io/)
- [Coinsnap merchant account](https://app.coinsnap.io/register)
- [Telegram community and support](https://t.me/coinsnap)

> **Brand note:** Coinsnap is Bitcoin payment software for merchants and is not the provider of the similarly named coin identifier app "CoinSnap".

## Frequently Asked Questions

### Do I need a Coinsnap account?

You need either a [Coinsnap account](https://app.coinsnap.io/register) or your own BTCPay Server.

### What currency is the amount in?

Satoshis (sats), the smallest unit of Bitcoin.

### Do I have to enter my API keys again if I already use another Coinsnap plugin?

No. If another Coinsnap plugin is installed and configured, this plugin takes over its credentials.

### Will existing comments be affected?

No. Only comments submitted after the plugin is active and an amount is set need a payment.

### What happens if a payment is never completed?

The comment is not published. You can approve it by hand in **Comments**.

### Can I leave some post types free?

Yes. Only post types you enable and give an amount are paid.

### Does it work with WooCommerce product reviews?

Yes. Enable the product post type in **Post Type Settings** and set an amount.

### Do I need my own Lightning node?

No. When using Coinsnap, you do not need to operate your own Lightning node or Bitcoin payment server.

### Does Coinsnap hold my Bitcoin?

No. Coinsnap follows a non-custodial / self-custody approach and does not hold merchant Bitcoin.

### Is the plugin open source?

Yes. The plugin is open source under GPL-2.0.

## Development

The payment layer (Coinsnap and BTCPay Server API, webhook signatures and registration, the BTCPay connect flow) comes from the shared library [coinsnap-core](https://github.com/Coinsnap/coinsnap-core), installed with Composer and committed in `vendor/`, so the plugin works as downloaded. The main plugin file includes `vendor/coinsnap/coinsnap-core/coinsnap-core.php` directly (never `vendor/autoload.php`): when several Coinsnap plugins are active, the newest bundled copy runs.

To update the library: change the version in `composer.json`, run `composer update coinsnap/coinsnap-core`, commit `composer.json`, `composer.lock` and `vendor/`, then run the tests.

Tests are plain PHP, no WordPress needed: `php tests/<name>-test.php` for `act-once`, `core-bundle` (`--verify` reinstalls from the lock file and compares), `core-guard`, `invoice-refusal`, `library-update`, `rest-comment`, `settings-keys` and `webhook-connect`.

## Changelog

### 1.0.2 — 2026-12-17
- The plugin is now called "Coinsnap Pay-per-comment" and has a new icon in the WordPress menu. All Coinsnap plugins are listed together in the menu.
- The settings moved from Settings → Comment Payments to the menu entry "Coinsnap Pay-per-comment".
- The shared Coinsnap payment library is updated.
- Invoices carry the plugin name and version, so payments show their source in Coinsnap.
- Issues reported by the WordPress Plugin Check are resolved.

### 1.0.1 — 2026-12-02
- Fixed: paid comments are published automatically. In 1.0.0 the payment was recorded but the comment stayed in the moderation queue.
- Fixed: the plugin now registers its webhook with Coinsnap or BTCPay Server, so a payment is also noticed after the visitor has closed the payment window.
- New: the settings page shows whether the webhook is connected and has a "Re-register Webhook" button.
- Fixed: when the payment server refuses the webhook or an invoice, wp-admin shows its reason. Visitors still only see a general message.
- Fixed: the admin and author emails are sent whichever way a payment is noticed, once per payment.
- Security: a comment is published only after the payment server itself confirms that the invoice is settled for the amount asked, and webhooks need a valid, recent signature.
- Security: a payment is acted on once.
- Security: logged-in users can no longer post a comment without paying through the WordPress REST API.
- Security: saved API keys are no longer shown on the settings page.
- Invoices carry the comment as their order ID ("comment-123").

### 1.0.0 — 2026-05-08
- Initial release.
