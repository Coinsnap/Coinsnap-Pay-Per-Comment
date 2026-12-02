![Coinsnap Comment Payments with Bitcoin](https://coinsnap.io/wp-content/uploads/2026/04/Wordpress-Bitcoin-Pay-per-Comment.svg)

# Coinsnap Comment Payments with Bitcoin

* Contributors: coinsnap
* Tags: bitcoin, lightning, comments, micropayment, btcpay, coinsnap, payment gateway, accept bitcoin, bitcoin plugin, bitcoin payment processor, cryptocurrency
* Requires at least: 6.2
* Tested up to: 7.1
* Requires PHP: 7.4
* Stable tag: 1.0.1
* License: GPL2
* License URI: https://www.gnu.org/licenses/gpl-2.0.html

Require a Bitcoin/Lightning micropayment before a comment is published. Supports Coinsnap and BTCPay Server.

## Description

### Gate Comments with Bitcoin Payments using Coinsnap!

Require a small Bitcoin or Lightning Network micropayment before a comment is published on your WordPress site. When a visitor submits a comment, a payment modal appears with the Coinsnap or BTCPay checkout embedded directly on the page — no redirect, no friction. Once payment is confirmed via webhook, the comment is automatically approved and published.

Payment processing is handled securely via **Coinsnap** or your own **BTCPay Server**.

### Requirements:

* A WordPress website (version 6.2 or higher)
* The Coinsnap Comment Payments with Bitcoin plugin
* A [Coinsnap account](https://app.coinsnap.io/register) **or** your own BTCPay Server

### Key Features:

* **Per-Post-Type Amounts** — Set a different satoshi amount for posts, pages, WooCommerce product reviews, and any custom post type.
* **Two Payment Providers** — Use Coinsnap (no server required) or self-hosted BTCPay Server.
* **Inline Payment Modal** — The Coinsnap/BTCPay checkout appears directly on the page; no redirect, no friction.
* **Real-time Status Polling** — The modal polls the payment status and publishes the comment automatically on confirmation.
* **Webhook Verification** — Incoming webhook payloads are verified with HMAC signature checking.
* **Admin & Author Notifications** — Receive email confirmation the moment a comment payment settles. Optionally notify the comment author too.
* **Honeypot Anti-spam** — A hidden field silently blocks bots before any payment logic runs.
* **Rate Limiting** — Configurable per-IP rate limit prevents abuse.
* **Credential Sharing** — Automatically inherits API keys from other installed Coinsnap plugins (WooCommerce, Booking Form, Donation, Invoice Form) so you never configure the same credentials twice.
* **Modern Admin UI** — Card-based settings page with connection status badge, provider toggle, and BTCPay setup wizard.
* **WooCommerce Reviews** — Works with WooCommerce product reviews; a payment badge is shown below the review form.

### Two Operating Modes:

* **Coinsnap** — Sign up at [app.coinsnap.io](https://app.coinsnap.io/register), get your Store ID and API Key, and you're ready. No server required.
* **BTCPay Server** — Connect to your own BTCPay Server using the one-click API Key generation wizard.

### Why Coinsnap Comment Payments with Bitcoin?

* Open source and free
* No programming knowledge required
* Payments go directly to your Bitcoin wallet
* GDPR-friendly — no unnecessary data storage
* Webhook signature verification for security
* Continuous development and support

### More Information

* Product page: [https://coinsnap.io/](https://coinsnap.io/)
* Documentation: [https://docs.coinsnap.io/](https://docs.coinsnap.io/)
* GitHub: [https://github.com/Coinsnap/coinsnap-comment-payments-bitcoin](https://github.com/Coinsnap/coinsnap-comment-payments-bitcoin)

### Documentation:

* [Coinsnap API (1.0) documentation](https://docs.coinsnap.io/)
* [Frequently Asked Questions](https://coinsnap.io/help/coinsnap-faq/)
* [Terms and Conditions](https://coinsnap.io/info/general-terms-and-conditions/)
* [Privacy Policy](https://coinsnap.io/info/privacy-policy/)

# Installation #

## 1. Install from the GitHub page ##

Download the Coinsnap Comment Payments with Bitcoin plugin from the [Coinsnap GitHub page](https://github.com/Coinsnap/coinsnap-comment-payments-bitcoin).

Find the green button labeled **Code**. When you click on it, the menu opens and **Download ZIP** appears. Download the latest version to your computer.

Then use the **Upload plugin** function in WordPress: go to **Plugins → Add New Plugin → Upload Plugin**, select the ZIP and click **Install Now**. Activate the plugin when prompted.

### 1.1. Configure the Plugin ###

After activation, go to **Settings → Coinsnap Comment Payments with Bitcoin** in the WordPress admin.

**Using Coinsnap:**

1. Select **Coinsnap** as your payment provider.
2. Enter your **Store ID** and **API Key** from your [Coinsnap dashboard](https://app.coinsnap.io/login) under **Store Settings**.
3. Click **Save Changes**. The connection badge will turn green if credentials are correct and the webhook is registered.

**Using BTCPay Server:**

1. Select **BTCPay Server** as your payment provider.
2. Enter your **BTCPay Server URL**.
3. Click **Generate API Key** — you will be redirected to your BTCPay Server to authorize the plugin automatically.
4. After authorization you are returned to the settings page with the API Key and Store ID pre-filled.
5. Click **Save Changes**.

### 1.2. Set Payment Amounts ###

In the **Per-Post-Type Settings** card, enable and set a satoshi amount for each post type you want to gate (posts, pages, WooCommerce reviews, or custom post types). Post types with no amount set (or set to 0) are not gated.

## YOU ARE SET TO ACCEPT BITCOIN COMMENT PAYMENTS NOW! To be sure all works fine, you should now... ##

### 1.3. Test a Comment ###

Open any gated post while logged out (or in a private browser window). Submit a comment. The payment modal should appear with the Coinsnap/BTCPay checkout embedded. Complete a test payment — the comment should be published automatically once payment is confirmed.

## 2. Install from the WordPress Plugin Directory ##

Search for **Coinsnap Comment Payments with Bitcoin** under **Plugins → Add New Plugin** in your WordPress admin. Click **Install Now**, then **Activate**.

From here on you can follow steps 1.1 to 1.3 and you will be ready to gate your comments with Bitcoin payments in no time!

# Upgrade Notice #

Follow updates on the plugin's GitHub page:

[https://github.com/Coinsnap/coinsnap-comment-payments-bitcoin](https://github.com/Coinsnap/coinsnap-comment-payments-bitcoin)

# Frequently Asked Questions #

Plugin's page on Coinsnap website: [https://coinsnap.io/](https://coinsnap.io/)

# Changelog #

#### 1.0.1 :: 2026-12-02
* Fix: Paid comments are published automatically. In 1.0.0 the payment was recorded but the comment stayed in the moderation queue.
* Fix: The plugin now registers its webhook with Coinsnap or BTCPay Server, so a payment is also noticed after the visitor has closed the payment window. This also works on a new Coinsnap store that has no webhooks yet.
* New: The settings page shows whether the webhook is connected and has a "Re-register Webhook" button.
* Fix: When the payment server refuses the webhook or an invoice, wp-admin shows its reason, for example that the site is not reachable over HTTPS. Visitors still only see a general message.
* Fix: The admin and author e-mails are sent whichever way a payment is noticed, once per payment.
* Security: A comment is published only after the payment server itself confirms that the invoice is settled for the amount asked. The content of a webhook is no longer believed, and webhooks need a valid, recent signature.
* Security: A payment is acted on once. A repeated webhook no longer publishes a comment again that you unpublished, an "expired" message no longer changes a paid payment, and a comment you marked as spam is not published by its payment.
* Security: Logged-in users can no longer post a comment without paying through the WordPress REST API.
* Security: Saved API keys are no longer shown on the settings page; leave the field empty to keep the saved key. Keys taken over from another Coinsnap plugin are not shown either.
* Change: Invoices carry the comment as their order ID ("comment-123"), so you can find them in your Coinsnap or BTCPay Server account.
* Change: Checking the Coinsnap connection no longer calls an exchange-rate service, so the settings page is not slowed down when that service is unavailable.

#### 1.0.0 :: 2026-05-08
* Initial release.
* Payment gate for comments on any post type via Coinsnap or BTCPay Server.
* Configurable satoshi amount per post type.
* Inline payment modal with Coinsnap/BTCPay checkout iframe and real-time status polling.
* Webhook signature verification (Coinsnap & BTCPay).
* Automatic comment approval on payment confirmation.
* Admin and author email notifications on settlement.
* Honeypot anti-spam field.
* Per-IP rate limiting with configurable window and maximum attempts.
* Automatic credential inheritance from other Coinsnap plugins.
* Modern card-based settings page with connection status badge and BTCPay wizard.
* WooCommerce product review support with payment badge.
