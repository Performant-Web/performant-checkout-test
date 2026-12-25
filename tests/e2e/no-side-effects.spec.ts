import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, testsCli, wpCli } from './utils/debug-log';

// SPEC §6.1–6.4 and §6.6, §8 F3: one Run now from the screen changes nothing outside the test. The spec asserts
// the side effects, not that the run passed, so it holds when the run ends at any step.
const MAIL_MU = 'wp-content/mu-plugins/perfchk-mail-logger.php';

/** Run PHP on the site under test and return what it printed. */
const evalPhp = ( code: string ): string => wpCli( `eval '${ code }'` ).trim();

test.describe( 'No side effects', () => {
	test.describe.configure( { timeout: 300_000 } );

	let productId = 0;
	let zoneId = 0;

	const stock = (): number => Number( evalPhp( `echo wc_get_product( ${ productId } )->get_stock_quantity();` ) );
	const orderIds = ( test_only: boolean ): number[] =>
		JSON.parse(
			evalPhp(
				`echo wp_json_encode( array_values( array_filter( wc_get_orders( array( "status" => "any", "return" => "ids", "limit" => -1 ) ), static function ( $id ) { return ${ test_only ? '' : '!' } wc_get_order( $id )->get_meta( "_perfchk_test" ); } ) ) );`
			)
		);

	test.beforeAll( () => {
		productId = Number(
			evalPhp(
				'$p = new WC_Product_Simple(); $p->set_name( "No side effects product" ); $p->set_regular_price( "10" ); $p->set_manage_stock( true ); $p->set_stock_quantity( 10 ); $p->set_status( "publish" ); echo $p->save();'
			)
		);
		zoneId = Number(
			evalPhp(
				'$z = new WC_Shipping_Zone(); $z->set_zone_name( "No side effects zone" ); $z->add_location( wc_get_base_location()["country"], "country" ); $z->add_shipping_method( "flat_rate" ); echo $z->save();'
			)
		);
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-checkout-test/tests/e2e/fixtures/mail-logger.php ${ MAIL_MU }` );
		wpCli( 'option delete perfchk_mail_log' );
		outboundLogger( 'on' );
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		testsCli( `rm -f ${ MAIL_MU }` );
		wpCli( 'option delete perfchk_mail_log' );
		wpCli( 'option delete perfchk_results' );
		if ( productId ) {
			evalPhp( `$p = wc_get_product( ${ productId } ); if ( $p ) { $p->delete( true ); }` );
		}
		if ( zoneId ) {
			evalPhp( `$z = new WC_Shipping_Zone( ${ zoneId } ); $z->delete();` );
		}
	} );

	test( 'a run leaves stock, orders, mail and outbound requests as they were', async ( { admin, page } ) => {
		wpCli( 'option delete perfchk_results' );
		const stockBefore = stock();
		const otherOrdersBefore = orderIds( false );
		expect( stockBefore ).toBe( 10 );
		outboundRequests();

		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await page.getByRole( 'button', { name: 'Run now' } ).click();
		await expect( page.locator( '#perfchk-results tbody tr' ) ).toHaveCount( 1, { timeout: 120_000 } );
		console.log( 'Stored result:', wpCli( 'option get perfchk_results --format=json' ) );

		expect( stock(), 'the real product\'s stock (§6.2)' ).toBe( 10 );
		expect( orderIds( false ), 'orders other than the test order (§6.4)' ).toEqual( otherOrdersBefore );
		expect( orderIds( true ), 'test orders left behind (§6.4)' ).toEqual( [] );

		const requests = outboundRequests();
		console.table( requests.map( ( request ) => ( { url: request.url, loopback: request.loopback } ) ) );
		expect( requests.filter( ( request ) => ! request.loopback ), 'requests to hosts other than the site\'s (§6.6)' ).toEqual( [] );

		expect( JSON.parse( wpCli( 'option get perfchk_mail_log --format=json' ).trim() || '[]' ), 'mails sent (§6.3)' ).toEqual( [] );
	} );
} );
