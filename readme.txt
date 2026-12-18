=== Coinsnap Pay-per-comment ===

Contributors: coinsnap
Tags: bitcoin, lightning, comments, micropayment, btcpay
Tested up to: 7.2
Stable tag: 1.0.2
Requires at least: 6.2
Requires PHP: 7.4
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Require a Bitcoin/Lightning micropayment before a comment is published. Supports Coinsnap and BTCPay Server.

== Description ==

= Gate Comments with Bitcoin Payments! =

Monetise your blog's comment section by requiring a small Bitcoin or Lightning Network micropayment before a comment is published. When a visitor submits a comment, a payment modal appears inline. Once payment is confirmed via webhook, the comment is automatically approved and appears on the post - no manual moderation needed.

Payment processing is handled securely via **Coinsnap** or your own **BTCPay Server**.

= Requirements: =

* A WordPress website (version 6.2 or higher)
* The Coinsnap Pay-per-comment plugin
* A [Coinsnap account](https://app.coinsnap.io/register) **or** your own BTCPay Server

= Key Features: =

* **Per-Post-Type Amounts**: Set a different payment amount (in satoshis) for posts, pages, WooCommerce product reviews, and any custom post type.
* **Two Payment Providers**: Use Coinsnap (no server required) or self-hosted BTCPay Server.
* **Inline Payment Modal**: The Coinsnap checkout appears directly on the page; no redirect, no friction.
* **Real-time Status Polling**: The modal polls the payment status and publishes the comment automatically on confirmation.
* **Webhook Verification**: Incoming webhook payloads are verified with HMAC signature checking.
* **Admin & Author Notifications**: Receive email confirmation the moment a comment payment settles. Optionally notify the comment author too.
* **Honeypot Anti-spam**: A hidden field silently blocks bots before any payment logic runs.
* **Rate Limiting**: Configurable per-IP rate limit prevents abuse.
* **Credential Sharing**: Automatically inherits API keys from other installed Coinsnap plugins (WooCommerce, Booking Form, Donation, Invoice Form) so you never configure the same credentials twice.
* **Modern Admin UI**: Card-based settings page with connection status badge, provider toggle, and BTCPay setup wizard.

= Two Operating Modes: =

* **Coinsnap**: Sign up at [app.coinsnap.io](https://app.coinsnap.io/register), get your Store ID and API Key, and you're ready. No server required.
* **BTCPay Server**: Connect to your own BTCPay Server using the one-click API Key generation wizard.

= Why Coinsnap Pay-per-comment? =

* Open source and free
* No programming knowledge required
* Payments go directly to your Bitcoin wallet
* GDPR-friendly - no unnecessary data storage
* Webhook signature verification for security
* Continuous development and support

= More Information =

* Coinsnap WordPress plugins: [https://coinsnap.io/modules/wp-plugins/](https://coinsnap.io/modules/wp-plugins/)
* Documentation: [https://docs.coinsnap.io/](https://docs.coinsnap.io/)


== Installation ==

= 1. Install from the WordPress Plugin Directory =

Search for **Coinsnap Pay-per-comment** under **Plugins / Add New Plugin** in your WordPress admin. Click **Install Now**, then **Activate**.

= 2. Install via ZIP Upload =

Download the plugin ZIP file and upload it via **Plugins / Add New Plugin / Upload Plugin**.

= 3. Configure the Plugin =

After activation, go to **Coinsnap Pay-per-comment** in the WordPress admin.

**Using Coinsnap:**

1. Select **Coinsnap** as your payment provider.
2. Enter your **Store ID** and **API Key** from your [Coinsnap dashboard](https://app.coinsnap.io/login) under **Store Settings**.
3. Click **Save Changes**. The connection badge will turn green if credentials are correct and the webhook is registered.

**Using BTCPay Server:**

1. Select **BTCPay Server** as your payment provider.
2. Enter your **BTCPay Server URL**.
3. Click **Generate API Key** - you will be redirected to your BTCPay Server to authorize the plugin automatically.
4. After authorization you are returned to the settings page with the API Key and Store ID pre-filled.
5. Click **Save Changes**.

= 4. Set Payment Amounts =

In the **Post Type Settings** tab, enable and set a satoshi amount for each post type you want to gate (posts, pages, WooCommerce reviews, or custom post types).

= 5. Test a Comment =

Open any gated post while logged out (or in a private browser). Submit a comment. The payment modal should appear. Complete a test payment to verify the full flow - the comment should be published automatically once payment is confirmed.


=== Frequently Asked Questions ===

= Do I need a Coinsnap account? =

You can use either a free [Coinsnap account](https://app.coinsnap.io/register) or your own BTCPay Server. At least one is required.

= Where do I find my Store ID and API Key? =

Log in to [app.coinsnap.io](https://app.coinsnap.io/login) and navigate to **Store Settings**. Your Store ID and API Key are listed there.

= What currency is used for the payment amount? =

Amounts are specified in satoshis (sats), the smallest unit of Bitcoin.

= Do I need to configure credentials if I already use another Coinsnap plugin? =

No. If another Coinsnap plugin (WooCommerce, Booking Form, Donation, or Invoice Form) is already installed and configured, this plugin will automatically inherit its credentials.

= Will existing comments be affected? =

No. The payment gate only applies to new comment submissions after the plugin is activated and amounts are configured.

= What happens if a payment is never completed? =

The comment stays in a pending/unpaid state and will not be published. You can manually approve it from the WordPress **Comments** admin screen if needed.

= Can I exclude certain post types? =

Yes. Each post type must be explicitly enabled in the **Post Type Settings** tab. Post types with no amount set (or set to 0) are not gated.

= Does this work with WooCommerce product reviews? =

Yes. Enable the WooCommerce post type in **Post Type Settings** and set an amount. A payment badge is added below the review form to inform customers.


=== Screenshots ===

1. Admin settings page - Coinsnap provider selected with connection badge.
2. Admin settings page - BTCPay Server is disconnected. You can connect Store using connection wizard.
3. BTCPay Server Store authorization page.
4. Label and permissions page in BTCPay Server account.
5. Admin settings page - BTCPay Server is connected.
6. Per-post-type payment amount configuration.
7. Coinsnap login or registration.
8. One time password field.
9. Bonus code field: enter your bonus code if you have one.
10. Store name field: enter the name of your online store that you want customers to see when they check out.
11. Deposit method selection.  You have 3 options: Lightning only, Bitcoin + Lightning and Bank settlement.
12. Lightning wallet connection form.
13. Bitcoin/Lightning or Lightning setting form for payouts in crypto currency.
14. Bank account setting form for payout in EUR or CHF.
15. Coinsnap store settings. Create your own API Key to increase connection security.
16. Front-end payment modal shown to the commenter after submission.
17. Coinsnap invoice QR code.
18. BTCPay Server invoice QR code.
19. Comment published automatically after payment confirmation.


=== Changelog ===

= 1.0.2 :: 2026-12-17 =
* Update: The plugin is now called "Coinsnap Pay-per-comment" and has a new icon in the WordPress menu. All Coinsnap plugins are listed together in the menu.
* Update: The settings moved from Settings → Comment Payments to the menu entry "Coinsnap Pay-per-comment".
* Update: The shared Coinsnap payment library is updated.
* Update: Invoices carry the plugin name and version, so payments show their source in Coinsnap.
* Fix: Issues reported by the WordPress Plugin Check are resolved.

= 1.0.1 :: 2026-12-02 =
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

= 1.0.0 :: 2026-05-08 =
* Initial release.
* Payment gate for comments on any post type via Coinsnap or BTCPay Server.
* Configurable satoshi amount per post type.
* Inline payment modal with real-time status polling.
* Webhook signature verification (Coinsnap & BTCPay).
* Automatic comment approval on payment confirmation.
* Admin and author email notifications on settlement.
* Honeypot anti-spam field.
* Per-IP rate limiting with configurable window and maximum attempts.
* Automatic credential inheritance from other Coinsnap plugins.
* Modern card-based settings page with connection status badge and BTCPay wizard.
* WooCommerce product review support with payment badge.


=== Upgrade Notice ===

= 1.0.1 =
Fixes paid comments not being published and adds security checks. After updating, open wp-admin once as an administrator so the webhook is registered (your site must be reachable over HTTPS). Comments paid under 1.0.0 may still be in Comments > Pending: approve them by hand.

= 1.0.0 =
Initial release.
