# Rollback

How to stop, undo or go back from Performant Checkout Test. Each claim below is checked against the code it names.

## Going back to an earlier version

0.1.0 is the first release, so there is no earlier zip to go back to yet.

Once there is one: install the earlier zip from Plugins → Add New → Upload Plugin, and replace the current version. There are no database migrations yet (SPEC §14), so the stored settings, results and hidden product carry over unchanged. `src/Lifecycle.php`, SPEC §14.

## Stopping: deactivate

Deactivating the plugin (Plugins screen) runs `Lifecycle::deactivate()`. It:

- clears the scheduled run (`perfchk_run`, both WP-Cron and Action Scheduler) and the sweeper (`perfchk_sweep`);
- clears the run lock and the token transients (`perfchk_lock`, `perfchk_token`).

It does not delete any data. Activation does nothing: nothing runs and nothing is created until the first run (`src/Lifecycle.php`).

While the plugin is inactive:

- the test order status (`wc-perfchk-test`) is not registered, and the Analytics exclusion is not in place. A leftover test order is therefore not hidden from reports (`src/Gateway.php`, `src/Cleanup.php`).
- a leftover test order is deleted by the next run after reactivation. Test orders are normally deleted at the end of every run, so a leftover one is rare; it appears only when a run was cut off part-way.

## What the plugin stores

No custom table. Everything is in WordPress's options, transients, scheduled events, the product and order tables.

| What | Where | Removed on deactivate | Removed on delete |
| --- | --- | --- | --- |
| Schedule (off, daily, weekly) | option `perfchk_schedule` | No | Yes, unless Keep data is ticked |
| Alert on/off and address | option `perfchk_alert` | No | Yes, unless Keep data is ticked |
| Last 30 results | option `perfchk_results` | No | Yes, unless Keep data is ticked |
| Alert state (open episode, last send error) | option `perfchk_alert_state` | No | Yes, unless Keep data is ticked |
| Keep data choice | option `perfchk_keep_data` | No | Yes, unless it is `'1'` |
| Hidden test product ID | option `perfchk_product_id` | No | Yes, always |
| Hidden test product | product with `_perfchk_test_product` = 1 | No | Yes, always |
| Run lock and token | transients `perfchk_lock`, `perfchk_token` | Yes | Yes |
| Scheduled events | `perfchk_run`, `perfchk_sweep` | Yes | Yes |
| Test orders | orders with `_perfchk_test` = 1 and status `wc-perfchk-test` | No | Yes, always |

Sources: `uninstall.php`, `src/Store.php`, `src/Product.php`, `src/Gateway.php`, `src/Cleanup.php`, `src/Lifecycle.php`.

## Removing the data: delete

Deleting the plugin on the Plugins screen runs `uninstall.php`, on every site of a network.

- **Keep data off (the default):** removes the options, transients, scheduled events, the hidden product and every test order.
- **Keep data on:** keeps the results and settings (`perfchk_schedule`, `perfchk_alert`, `perfchk_results`, `perfchk_alert_state`, `perfchk_keep_data`). It still removes the hidden product, every test order, and `perfchk_product_id`.

Test orders are removed in both cases. Only orders with our marker are deleted (`UninstallTest`).

**Caveat:** if WooCommerce was removed before this plugin was deleted, uninstall can delete only orders stored as posts. Test orders stored in custom order tables (HPOS) stay (`uninstall.php`, #56). To remove them, reactivate WooCommerce, then delete this plugin.

## Checking before you roll back

1. Before deactivating, look at WooCommerce → Orders for any order in the "Checkout test" status. Normally there are none. The status is registered only while the plugin is active, so check before you deactivate.
2. Tick Keep data only if you want the results and settings to survive the delete. Test orders and the hidden product are removed either way.
