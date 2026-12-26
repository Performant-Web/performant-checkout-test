# SPEC: Performant Checkout Test

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-checkout-test` (free on WordPress.org: yes, checked 2026-12-25; the plugin URL redirects to search) |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`); WooCommerce current and one major back |
| Research | factory `research/performant-checkout-test.md` |
| Prefix | `perfchk_` (options, hooks, meta); REST `performant-checkout-test/v1`; namespace `Performant\CheckoutTest`; constant `PERFORMANT_CHECKOUT_TEST_VERSION` |

## 1. One-liner

Runs a test order through your real WooCommerce checkout on a schedule and emails you when a step fails. No real charges, no outside service.

## 2. The problem and who has it

A WooCommerce store can stop taking orders (a plugin update, a theme change, a shipping rate that disappears, a firewall rule) and nobody notices until a customer writes in. Store owners check the checkout by hand, rarely. Uptime monitors only see that the home page loads.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner | "Tell me before a customer does that checkout is broken" | An email that names the failed step; no false alarms; no test orders in their reports |
| Agency maintaining client stores | "Know after an update that the checkout still works" | A "Run now" button and a clear last result |
| Developer | "A check I can trust" | Does not touch real stock, mail or payment processors |

## 3. Evidence: the pains we fix

Direct evidence is thin: few people search for this by name (factory research, checked 2026-12-25). The need is inferred from checkout-related 1★ volumes on the biggest payment plugins; those counts are not measured against this feature. Each row becomes a test in §12.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Checkout failures are common enough that large payment plugins carry many 1★ reviews (WooCommerce PayPal Payments 289 of 601 ratings, Stripe gateway 94 of 238, WooPayments 62 of 185) | https://wordpress.org/plugins/woocommerce-paypal-payments/ ; https://wordpress.org/plugins/woocommerce-gateway-stripe/ ; https://wordpress.org/plugins/woocommerce-payments/ | A scheduled test of each step the store owns (F1, F2) |
| P2 | A manual-only test order is the free option: "an admin places a test order by hand" | https://wordpress.org/plugins/woo-order-test/ | Runs on a schedule without anyone clicking (F1) |
| P3 | Free monitors are front ends to a paid outside service (unverified: §15 item 1) | https://wordpress.org/plugins/checkview/ ; https://wordpress.org/plugins/shopmonitorio/ | Runs inside the site; nothing leaves it (§13) |
| P4 | Fear of the side effects of a test: charges, stock, customer emails, polluted reports | research file, "What it takes to build" | A test-only gateway, a hidden product, a mail block, delete after, a sweeper (F3, F4) |

## 4. Competitors and our angle

Public facts only, from the wordpress.org API on 2026-12-25.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [WC Order Test](https://wordpress.org/plugins/woo-order-test/) | 5,000+ | 2025-07-08 | 5.0 (21) | Lets an administrator place a test order by hand | By hand only: no schedule, no alert |
| [CheckView](https://wordpress.org/plugins/checkview/) | 1,000+ | 2026-12-21 | 5.0 (8) | Automated tests | Appears to be a front end to an outside service (unverified: §15 item 1) |
| [Management App for WooCommerce](https://wordpress.org/plugins/wemanage-app-worker/) | 700+ | 2026-12-20 | 4.0 (9) | Store management from an outside app | Not a checkout test |
| [ShopMonitor.io](https://wordpress.org/plugins/shopmonitorio/) | 10+ | 2026-12-18 | 5.0 (1) | Monitoring | Appears to need an outside service (unverified: §15 item 1) |

**Our angle in one sentence:** the free, in-site checkout test that runs by itself and tells you which step failed, without charges or leftovers.

**Parity with the closest competitor's free version** (WC Order Test; read from its wordpress.org page on 2026-12-25; its code was not read, see §15 item 1).

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| Place a test order by hand | v0.1 ("Run now" and the schedule) | F1 |
| No schedule, no alert | v0.1 (daily or weekly schedule, email alert) | F1, F5 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | checkout test |
| Tags (up to 5) | woocommerce, checkout, monitoring, test order, alerts |
| Other phrases for the readme | test WooCommerce checkout, checkout monitoring, checkout broken, scheduled test order |

How these were chosen: the name says what it does (NAMING.md; "for WooCommerce" form checked free, `performant-checkout-test-for-woocommerce`, 2026-12-25). Search volume was not measured.

## 6. Must never

Each gets a test in §12, on top of STANDARDS.md §1.

1. **No real charge, ever.** The test gateway never contacts a processor and is unavailable to a real shopper (a request without the run's one-time token cannot see or pick it).
2. **No change to a real product's stock.** The test uses only its own hidden product (no stock management).
3. **No email to a customer, and none to the owner from the test order.** WooCommerce mails for the test order are blocked during the run. The one alert email is ours, after the run.
4. **No test order in reports.** An order is deleted when the run ends; any left behind is hidden from WooCommerce Analytics and swept within a day.
5. **No order number consumed.** The test order is created outside any order-number sequence (§9, §11).
6. **No outside request.** Every request in a run goes to the site's own address. No data leaves the site.
7. **No run if the site is not ready.** Without WooCommerce, or while another run holds the lock, a run records "skipped" and does nothing else.
8. **No claim of more than it proves.** The screen says: this does not prove your live payment gateway works.
9. **No email until the owner switches it on**, from the main screen, with the address shown (STANDARDS N13).

## 7. Scope

v0.1 is the smallest useful version, all free.

| Capability | In v0.1 |
| --- | --- |
| One scheduled run (off, daily, weekly) and "Run now" | Yes |
| Steps: add to cart, cart page, checkout page, shipping rates, order created, thank-you page | Yes |
| Classic and block checkout (block via the Store API) | Yes |
| Test-only gateway, hidden test product, mail block, delete after run, daily sweeper | Yes |
| Email alert to one address when a step fails (and one when it recovers) | Yes |
| A "blocked" result (cache, firewall, bot protection) kept apart from "failed" | Yes |
| Last 30 results on the screen, with cause and fix | Yes |
| Optional Activity Log hook | Yes |

**Not doing (v1), and why:** testing a chosen real product (needs a stock-skip design); testing a real gateway's test mode (needs keys: a decision for later); several product or shipping paths; Slack or webhook alerts; screenshots; a headless browser. Each adds work the first version does not need.

## 8. User flows and acceptance criteria

1. **F1 Run a test:** schedule fires or owner clicks "Run now" → each step runs in order → result stored.
   - [ ] Given WooCommerce is active and the hidden product exists, when a run starts, then it records one result row with each step's status (pass, fail, blocked, skipped) and its time in ms.
   - [ ] Given a run is already in progress, when another starts, then it records "skipped: already running" and does nothing else.
   - [ ] Given WooCommerce is inactive, when the schedule fires, then the result is "skipped: WooCommerce is not active" and no error is logged.
   - [ ] Given a step fails or is blocked and WooCommerce is no longer active, then the result is "skipped: WooCommerce was deactivated during the run", the lines stay as recorded, and no alert is sent. A passing run does not check.
   - [ ] Given the schedule is off, when time passes, then no run happens; "Run now" still works.
2. **F2 Detect a broken step:** a step fails → the run stops → the cause is recorded.
   - [ ] Given the shipping methods are removed for the test address, when a run happens, then the step "shipping rates" fails with "No shipping rates returned" and the later steps are marked "not reached".
   - [ ] Given the checkout page returns 500, when a run happens, then "checkout page" fails with the status code.
   - [ ] Given a step answers 403 or a challenge page from a firewall or a cache, when a run happens, then the result is "blocked" with the cause and the fix, not "failed".
   - [ ] Given the order cannot be created, then "order created" fails with WooCommerce's own error text.
3. **F3 No side effects on success:** the run ends clean.
   - [ ] Given a successful run, then no real product's stock changed, no payment request left the site, no mail was sent for the order, and the test order no longer exists.
   - [ ] Given the run is cut off (timeout, fatal error), then the order, if any, is deleted by the sweeper within a day and meanwhile is absent from WooCommerce Analytics and the Orders list.
   - [ ] Given a run, then a sequential-numbers plugin's counter is unchanged (`OrderNumberTest`), and WooCommerce's own order ID advances by one per run. That gap is documented: the readme FAQ line is added at release, not in feature PRs (§15 item 3).
4. **F4 The test gateway:** only a run can use it.
   - [ ] Given no run is active, then `performant_test` is not in the available payment gateways, on the front end, in the Store API and in REST.
   - [ ] Given a request without the one-time token, then it cannot select the gateway even while a run is active. The token expires after one run or 5 minutes.
5. **F5 Alert:** a failure emails the owner once.
   - [ ] Given alerts are on and a step fails, when the run ends, then one email goes to the stored address naming the step, the cause and the fix.
   - [ ] Given the same step fails again, then no second email goes out until the run passes (one mail per failure episode); when it passes, one "recovered" email goes out.
   - [ ] Given alerts are off, then no email is sent. Given a "blocked" result, then the email says "blocked" and why.
   - [ ] Given the mail fails to send, then the failure is shown on the screen (N10).
6. **F6 See the result:** one screen under WooCommerce.
   - [ ] Given no run has happened, then the screen shows an empty state with "Run now" and the line "This does not prove your live payment gateway works".
   - [ ] Given results exist, then it shows the status header (green, amber, red) with the cause and fix of the last result and a table of the last 30 runs.
   - [ ] Given the owner lacks `manage_woocommerce`, then the screen and REST routes return 403.
7. **F7 Settings:** schedule, alert address, alert on/off.
   - [ ] Given an invalid email address, when saved, then it is refused with a message and the old value is kept.
   - [ ] Given the alert switch is off by default (N13), then the main screen shows it with the address that will be used.

## 9. Design

Components (one job each; the shared C-components of CORE.md excluded, they supply bootstrap, settings, admin kit, REST base, job runner, event log, lifecycle, diagnostics):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Runner` | Runs the steps in order for one run; lock; time limit | Steps, Store |
| 2 | `Steps\Cart` | Add the test product to a session cart; cart page | Loopback |
| 3 | `Steps\Checkout` | Load the checkout page (classic and block) | Loopback |
| 4 | `Steps\Shipping` | Request shipping rates for the test address, select the first; `skipped` "The store does not ship" when shipping is disabled | Loopback, Store API |
| 5 | `Steps\Order` | Create the order through the Store API / checkout, with the test gateway | Gateway, Product |
| 6 | `Steps\ThankYou` | Fetch the order-received page; expect 200 | Loopback |
| 7 | `Loopback` | Own-address request with a cookie jar and the run token; classifies answers (pass, fail, blocked) | none |
| 8 | `Gateway` | `performant_test` gateway, visible only while a token is valid | Token |
| 9 | `Token` | One-time token, 5-minute expiry | none |
| 10 | `Product` | Creates and finds the hidden product (not virtual, so the cart needs shipping; weight 0, no stock management, not in catalog, search, feeds or sitemaps) | none |
| 11 | `MailGuard` | Blocks WooCommerce emails and `wp_mail` for the flagged order during the run | Token |
| 12 | `Cleanup` | Deletes the order after the run; daily sweeper for leftovers older than a day; Analytics exclusion | Store |
| 13 | `Schedule` | Registers the daily/weekly event via C5 | Runner |
| 14 | `Alert` | Composes and sends the failure and recovery email, once per episode | Store |
| 15 | `Store` | Result rows (last 30), settings | none |
| 16 | `Admin\Screen` | Status header, "Run now", results, settings | Store, Runner |
| 17 | `Hooks\ActivityLog` | Optional: records a run to Performant Activity Log when active | Store |
| 18 | `Cli` | WP-CLI commands to run the test and list results (`wp checkout-test run`, `results`); exit 1 on fail or blocked | Runner, Store |
| 19 | `Admin\Diagnostics` | Copy diagnostics block and Site Health → Info section | Store, Schedule |

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Schedule (off, daily, weekly) | option `perfchk_schedule` (autoload off) | off | Yes |
| Alert on/off, alert address | option `perfchk_alert` (autoload off) | off; address is the site admin email, shown | Yes |
| Last 30 results | option `perfchk_results` (autoload off; capped at 30, each step one short line) | empty | Yes |
| Alert state (open episode's step, last send error) | option `perfchk_alert_state` | none | Yes |
| Hidden test product ID | option `perfchk_product_id` | created on first run | Yes (product deleted) |
| Keep data choice (keep results and settings on delete) | option `perfchk_keep_data` (`'1'` or `'0'`, autoload off) | off (`'0'`) | Not yet: uninstall handling is its own issue |
| Run lock and token | transient `perfchk_lock`, `perfchk_token` | none | Yes |
| Test order marker | order meta `_perfchk_test`; status `wc-perfchk-test` | none | Orders deleted (own test orders only) |

No custom table.

**Hooks and REST:**
- `POST /performant-checkout-test/v1/run` (capability `manage_woocommerce`, nonce): starts a run. `GET /results` (same capability): last 30. `POST /settings`.
- Filters (documented): `perfchk_skip_hook` (let another plugin skip its hooks on a test order), `perfchk_address` (the test shipping address), `perfchk_steps`. Action `perfchk_run_finished( $result )`.

**Admin UI:** one submenu under WooCommerce. States: empty (no run yet), loading ("Running…" with progress per step), error (red header with cause and fix), blocked (amber). Plain words; the "does not prove your live gateway works" line is always visible.

**Component → flows map**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Runner`, `src/Steps/*`, `src/Loopback` | F1, F2 | administrator, shop_manager |
| `src/Gateway`, `src/Token` | F3, F4 | administrator |
| `src/Product`, `src/MailGuard`, `src/Cleanup` | F3 | administrator |
| `src/Schedule` | F1 | administrator |
| `src/Alert` | F5 | administrator |
| `src/Store`, `src/Admin/Screen` | F6, F7 | administrator, shop_manager, editor (denied) |
| `src/Hooks/ActivityLog` | F1 | administrator |
| `src/Cli` | F1 | administrator (shell access) |

**Order numbers:** the test order is created outside any order-number sequence: it uses the `wc-perfchk-test` status and the plugin sets a flag the order-number plugins can read (`perfchk_is_test_order`). It does not get a reserved ID range: WooCommerce's own ID advances by one per run (§8 F3, §15 item 3).

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Checkout and cart (real shoppers) | +0 queries, 0 bytes, except the gateway filter does one in-memory token check, no query | a test on the checkout request |
| A test run | Under 60 s total; each step time-limited to 10 s; one run at a time | a test with a slow step |
| Our admin screen | ≤ 15 queries, ≤ 300 ms on the large fixture (30 results) | a test on the screen |
| Background work | One run per schedule tick; the sweeper deletes at most 20 orders per batch | a test with 100 leftovers |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: caching plugins (the run bypasses page cache with a cookie and a cache-busting query; if still blocked it reports "blocked"), firewall and bot-protection plugins, order-number plugins, fulfilment/CRM plugins (§15 item 2), consent plugins.
- Multisite: supported per site; network activation runs each site's own schedule. A site without WooCommerce skips.
- Block editor, classic editor: not relevant. Classic and block checkout both tested.
- WooCommerce: HPOS declared compatible; CRUD only; block checkout supported through the Store API.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F1 | integration `RunnerTest` | One result row; lock respected; skipped states recorded |
| F2 | integration `StepsTest` (mock loopback answers) | Each failure names the step; 403/challenge is "blocked" |
| F3, P4 | e2e `no-side-effects.spec` | Stock, outbound HTTP, mail and order count are unchanged after a run |
| F3 | integration `CleanupTest` | Cut-off run leaves an order that is hidden and swept; batch of 20 |
| F4 | unit `GatewayTest` | Gateway absent without token, on every surface |
| F5 | integration `AlertTest` | One mail per episode; recovery mail; off by default |
| F6 | e2e `screen.spec`; REST test | Empty, error, blocked states; 403 without capability |
| F7 | unit `SettingsTest` | Invalid email refused |
| P1–P3 | the F1–F2 tests above | as above |
| §6.6 | e2e outbound-request logger | Zero requests to any host but the site's |
| §6.5 | integration with an order-number fixture | Counter unchanged |
| Budgets | perf test, large fixture | Within §10 |

Edge cases to test: no shipping zone; store with only digital products; checkout with a required custom field (reports "checkout needs a field we cannot fill: name it"); logged-in-only checkout and guest checkout disabled (both `blocked` at `checkout_page` with the cause and "Allow guest checkout" fix; with guest checkout off no request is made, and the test never logs in or creates an account); coupons; site behind HTTP basic auth (blocked); loopback disabled by host; very slow checkout; two runs at once; multisite; WooCommerce deactivated mid-run; uninstall with leftover orders.

## 13. Privacy, security and outside connections

- **External requests: none.** Every request is a loopback to the site's own address, started by the schedule the owner turned on or "Run now". No telemetry.
- **Personal data:** none about real people. The test order uses a fixed fake name and an `example.com`-style address (a reserved domain that never delivers). Result rows hold step names and short causes only, no cookies or tokens.
- **Alert email:** goes to the address the owner entered, from the site's own mail.
- Capability `manage_woocommerce` and a nonce on every action; every input sanitised, every output escaped. The token is random, single-use and never logged.
- No readme "External services" entry is needed.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** nothing runs until the owner turns on the schedule or clicks "Run now". The hidden product and the status are created on the first run, not on activation.
- **Upgrade:** versioned idempotent migrations (C12). No released version yet.
- **Deactivate:** the scheduled event stops; data stays. Leftover test orders stay hidden and are swept after reactivation.
- **Uninstall:** removes the options, transients, the hidden product and any test orders. "Keep data" keeps the results and settings, but never the test orders or product.

## 15. Open questions

1. Do CheckView and ShopMonitor.io run tests on their own servers, and what does their free tier allow? Their readmes were not read in full. Resolved by: planner or reader, before the parity table is final.
2. Which order hooks fire on a test order, and does `perfchk_skip_hook` plus the private status avoid them? Resolved by the developer (issue #58), WooCommerce 11.4.1: of `woocommerce_new_order`, `woocommerce_checkout_order_processed`, `woocommerce_order_status_changed`, `woocommerce_payment_complete`, `woocommerce_order_status_processing` and `woocommerce_order_status_completed`, only `woocommerce_new_order` (on save) and `woocommerce_order_status_changed` (pending to `wc-perfchk-test`) fire when saving the order and the gateway sets its status (`SkipHookTest`). `woocommerce_checkout_order_processed` also fires in the classic checkout form, before payment. The payment-complete, processing and completed hooks never fire, because the gateway never calls `payment_complete()`. Another plugin skips the rest with `apply_filters( 'perfchk_skip_hook', false, $hook, $order )`. Not tested with third-party plugins (none installed in the sandbox).
3. Can the order be created without advancing WooCommerce's own order ID counter or an order-number plugin's counter? Resolved by: the developer (issue #31), WooCommerce 11.4.1. Not WooCommerce's own counter: `WC_Order_Data_Store_CPT::create()` and `OrdersTableDataStore::create()` save the order and then fire `woocommerce_new_order` with the new ID, so a test order takes one ID. An order-number plugin's counter is unchanged, proven by `OrderNumberTest`. So F3's third criterion is "the gap is documented" (one ID per run) and the readme FAQ line is added at release.
4. Is Action Scheduler reliable enough on low-traffic stores for a daily run? Resolved by: the developer, using C5's fallback to WP-Cron.

## 16. Sources

- https://wordpress.org/plugins/woo-order-test/, https://wordpress.org/plugins/checkview/, https://wordpress.org/plugins/wemanage-app-worker/, https://wordpress.org/plugins/shopmonitorio/, https://wordpress.org/plugins/woocommerce-paypal-payments/, https://wordpress.org/plugins/woocommerce-gateway-stripe/, https://wordpress.org/plugins/woocommerce-payments/ (installs, ratings, 1–2★ counts, last updated: `https://api.wordpress.org/plugins/info/1.2/?action=query_plugins&request[search]=checkout+test`, checked 2026-12-25).
