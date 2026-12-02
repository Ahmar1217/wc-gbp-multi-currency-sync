# WooCommerce GBP Rate Sync

Small mu-plugin / snippet I put together to keep WooCommerce multi-currency rates (USD, EUR, etc.) synced cleanly against GBP without relying on extra third-party addons.

### Why I built this
On a recent WooCommerce store using GBP as the base currency, the built-in exchange rate polling drifted noticeably from mid-market rates and caused rounding mismatches on product pages. Instead of installing another heavy plugin, I hooked directly into WordPress transients and WP-Cron to pull fresh GBP rates every 6 hours and feed them into WooCommerce's rate filter.

### How it works
- Caches rates in a 6-hour transient (`dd_gbp_rates_cache`) so front-end requests never wait on an external API call.
- Stores the last good response in `wp_options` as a fallback if the upstream endpoint times out.
- Includes a quick admin-only trigger (`?force_rate_sync=1`) for testing rate updates on staging.
