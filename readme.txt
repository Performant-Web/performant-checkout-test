=== Performant Checkout Test ===
Tags: woocommerce, checkout, monitoring, test order, alerts
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Runs a test order through your real WooCommerce checkout on a schedule and emails you when a step fails. No real charges, no outside service.

== Description ==

Performant Checkout Test is in development and not yet released.

Paths: the default path runs your normal checkout, and the digital path runs it with a product that needs no shipping. A developer can add test addresses with the `perfchk_addresses` filter, for example `$a['EU'] = array( 'country' => 'DE', 'city' => 'Berlin', 'postcode' => '10115' );` added to the array the filter passes.
Extra paths run only when asked (in REST, or with `wp checkout-test run --path=<id>`), never on the schedule, and never send an alert email.

== Changelog ==

= 0.1.0 =
* In development.
* A run can take a path: the default path, the digital path, or a test address added with the `perfchk_addresses` filter. REST `POST /run` takes `path` (an unknown path is a 400 and nothing runs); WP-CLI `run` takes `--path`, and `results` lists each row's path.
* The Checkout Test screen has a Path picker next to Run now when `perfchk_addresses` lists a valid address, a Path column when a shown result took another path, the path in the status header, and a warning for each listed address that was left out.
* If WooCommerce is deactivated during a run, the run is recorded as skipped ("WooCommerce was deactivated during the run") and no failure alert is sent.
* A checkout that needs a logged-in customer (guest checkout off, or a login form in place of the checkout) is reported as blocked with its cause and fix, not as a failure. The test never logs in or creates an account.
* Settings have a "Keep data" choice, off by default. It is saved now; uninstall does not use it yet, so deleting the plugin still removes everything.
* WP-CLI: `wp checkout-test run` runs the test and exits 1 when a step fails or is blocked (0 when it passes or is skipped); `wp checkout-test results` lists the last 30 results (`--format=table|json|csv`).
* The run places the test order with the test gateway (block or classic checkout) and checks the thank-you page; WooCommerce's own error text is the cause, and a required field the test cannot fill is named. Filter `perfchk_address` changes the test address.
* The Checkout Test screen shows results and steps in plain words, and always starts from the empty state in its tests.
* With alerts on, the owner gets one plain-text email when a run fails or is blocked, none while it keeps failing, and one when it works again. A mail that could not be sent is recorded for the screen.
* The Checkout Test screen opens with a status header (green, amber or red) for the last result, with the cause, a fix and a Learn more link, and says when the alert email could not be sent.
* The Checkout Test screen has a "Diagnostics for support" block with a Copy diagnostics button, and the same facts (without results) are in Tools → Site Health → Info.
