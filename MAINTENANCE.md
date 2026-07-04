# Maintenance Log — Coinsnap Bitcoin Pay Per Comment

## Monthly Review Process

Each month a maintainer should:

1. Check the current stable WordPress version at https://wordpress.org/download/releases/
2. Update `Tested up to` in `readme.txt`, `README.md`, and the plugin header in `coinsnap-bitcoin-pay-per-comment.php` if a new WP version was released.
3. Run a quick functional smoke test:
   - Activate plugin on a staging site running the latest WP.
   - Configure comment payment amount and provider (Coinsnap or BTCPay).
   - Submit a test comment and complete payment via Coinsnap (use test credentials).
   - Verify webhook fires and comment is approved/published after payment.
   - Check Transactions page and Logs for errors.
4. Only create a new plugin release if there is an actual code change (bug fix, security patch, compatibility fix, or meaningful metadata update). Do **not** bump version solely to appear recently updated.
5. Log the review below (date · reviewer · WP version tested · result).

---

## Review Log

| Date | Reviewer | WP Version Tested | Result | Notes |
|------|----------|-------------------|--------|-------|
| 2026-07-04 | Daniel | 7.0 | ✅ Compatible | Initial compatibility check. README.md Tested up to updated 6.9 → 7.0. readme.txt and plugin header were already at 7.0. .wordpress-org/assets folder created with icon assets. Banner and screenshots still need to be added to .wordpress-org/assets/. |
