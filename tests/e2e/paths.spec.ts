import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC §8 F10: pick a listed address on the screen, run, and see the path in the table and header, with no mail.
const MAIL_MU = 'wp-content/mu-plugins/perfchk-mail-logger.php';
const ADDRESS_MU = 'wp-content/mu-plugins/perfchk-test-addresses.php';
const FIXTURES = 'wp-content/plugins/performant-checkout-test/tests/e2e/fixtures';

test.describe( 'Path choice', () => {
	test.describe.configure( { timeout: 300_000 } );

	let zoneId = 0;
	let comingSoon = 'no';
	const ADDRESS_OPTIONS = { woocommerce_store_address: '1 Test Street', woocommerce_store_city: 'Testville', woocommerce_store_postcode: '12345' };
	const addressBefore: Record< string, string > = {};

	test.beforeAll( () => {
		// As no-side-effects.spec.ts: a launched store with an address, and a zone for the store's own country only.
		// The org specs that run before this one in the full suite (autoload, lifecycle, no-outbound) end with
		// deleteAllPages(), which takes WooCommerce's Cart and Checkout pages too; the run then stops at
		// checkout_page. create_pages() only makes the pages that are missing.
		wpCli( `eval 'WC_Install::create_pages();'` );
		comingSoon = wpCli( 'option get woocommerce_coming_soon' ).trim() || 'no';
		wpCli( 'option update woocommerce_coming_soon no' );
		for ( const [ name, value ] of Object.entries( ADDRESS_OPTIONS ) ) {
			addressBefore[ name ] = wpCli( `option get ${ name }` ).trim();
			wpCli( `option update ${ name } '${ value }'` );
		}
		zoneId = Number( wpCli( `eval '$z = new WC_Shipping_Zone(); $z->set_zone_name( "Paths zone" ); $z->add_location( wc_get_base_location()["country"], "country" ); $z->add_shipping_method( "flat_rate" ); echo $z->save();'` ).trim() );
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/mail-logger.php ${ MAIL_MU } && cp ${ FIXTURES }/test-addresses.php ${ ADDRESS_MU }` );
		wpCli( 'option delete perfchk_mail_log' );
		wpCli( 'option delete perfchk_results' );
		wpCli( 'option update perfchk_alert \'{"enabled":true}\' --format=json' );
	} );

	test.afterAll( () => {
		wpCli( `option update woocommerce_coming_soon ${ comingSoon }` );
		for ( const [ name, value ] of Object.entries( addressBefore ) ) {
			wpCli( `option update ${ name } '${ value }'` );
		}
		if ( zoneId ) {
			wpCli( `eval '$z = new WC_Shipping_Zone( ${ zoneId } ); $z->delete();'` );
		}
		testsCli( `rm -f ${ MAIL_MU } ${ ADDRESS_MU }` );
		wpCli( 'option delete perfchk_mail_log' );
		wpCli( 'option delete perfchk_results' );
		wpCli( 'option delete perfchk_alert' );
	} );

	test( 'a listed address runs from the screen and shows in the Path column', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await page.getByLabel( 'Path' ).selectOption( { label: 'Nowhere zone' } );
		await page.getByRole( 'button', { name: 'Run now' } ).click();
		await expect( page.locator( '#perfchk-results tbody tr' ) ).toHaveCount( 1, { timeout: 120_000 } );
		await expect( page.locator( '#perfchk-results th', { hasText: 'Path' } ) ).toBeVisible();
		await expect( page.getByRole( 'cell', { name: 'Nowhere zone', exact: true } ) ).toBeVisible();
		await expect( page.locator( '#perfchk-results tbody tr' ) ).toContainText( 'Shipping rates' );

		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await expect( page.locator( '.notice-error.inline' ).first() ).toContainText( 'Path: Nowhere zone' );
		expect( JSON.parse( wpCli( 'option get perfchk_mail_log --format=json' ).trim() || '[]' ) ).toEqual( [] );
	} );

	test( 'the paths on the schedule are saved and still ticked after a reload', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await page.getByLabel( 'Digital (no shipping)', { exact: true } ).last().check();
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.locator( '#perfchk-settings-notice' ) ).toContainText( 'Settings saved.' );
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await expect( page.locator( 'input[name="schedule_paths[]"][value="digital"]' ) ).toBeChecked();
		wpCli( 'option delete perfchk_schedule_paths' );
	} );
} );
