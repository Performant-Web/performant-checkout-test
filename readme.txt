=== Performant Checkout Test ===
Contributors: performantweb
Tags: woocommerce, checkout, monitoring, test order, alerts
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Runs a test order through your real WooCommerce checkout on a schedule and emails you when a step fails. No real charges, no outside service.

== Description ==

Paths: the default path runs your normal checkout, and the digital path runs it with a product that needs no shipping. A developer can add test addresses with the `perfchk_addresses` filter, for example `$a['EU'] = array( 'country' => 'DE', 'city' => 'Berlin', 'postcode' => '10115' );` added to the array the filter passes.
Extra paths run when asked (in REST, or with `wp checkout-test run --checkout-path=<id>`), or on the daily or weekly test when you add them under "Paths on the schedule". Each scheduled path sends its own alert; extra paths run by hand send no alert.

== Changelog ==

= 0.1.0 =
* First release.
* Test runs can take a path: the default path, a digital path (a checkout with no shipping, for stores that sell downloads or services), or extra test addresses that a developer lists with the `perfchk_addresses` filter. You can add the digital path and listed addresses to the daily or weekly test under "Paths on the schedule"; each scheduled path sends its own alert, and extra paths run by hand still send no alert.
* The Checkout Test screen has a Path picker next to Run now when an extra address is listed, a Path column for results that took another path, and the path in the status header. A warning names each listed address that was left out.
* Developers: REST `POST /run` takes `path` (an unknown path is a 400 and nothing runs). WP-CLI `wp checkout-test run --checkout-path=<id>` runs a path, and `wp checkout-test results` lists each row's path.
* A run places the test order through the test gateway (block or classic checkout) and checks the thank-you page. The screen names the step that failed and WooCommerce's own error text as the cause; a required field the test cannot fill is named. The `perfchk_address` filter changes the test address.
* A checkout that needs a logged-in customer (guest checkout off, or a login form in place of the checkout) is reported as blocked, with its cause and a fix, not as a failure. The test never logs in or creates an account.
* If WooCommerce is deactivated during a run, the run is recorded as skipped ("WooCommerce was deactivated during the run") and no failure email is sent.
* With alerts on, you get one plain-text email when a run fails or is blocked, none while it keeps failing, and one when it works again. If the email cannot be sent, the screen says so.
* Each path has its own alert. A scheduled run of an extra path sends its own email when it fails and when it works again, with the path's name (never its address) in the subject and body; the default path's emails are unchanged. An extra path started with Run now, REST or WP-CLI still sends no email.
* The Checkout Test screen opens with a status header (green, amber or red) for the last result, with the cause, a fix and a Learn more link. The steps are shown in plain words.
* A "Diagnostics for support" block with a Copy diagnostics button. The same facts, without results, are in Tools → Site Health → Info.
* Settings have a "Keep data" option, off by default. When it is ticked, deleting the plugin keeps the results and settings. Test orders and the hidden test product are always removed.
* WP-CLI: `wp checkout-test run` exits 1 when a step fails or is blocked, and 0 when it passes or is skipped.
