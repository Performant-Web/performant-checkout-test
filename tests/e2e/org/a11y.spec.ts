import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from '../utils/debug-log';

// QUALITY §3: axe-core on every admin screen in SPEC; any serious or critical violation fails.
// SPEC §9 has one screen (WooCommerce → Checkout Test), checked empty and with one failed result.
type Violation = { id: string; impact: string | null; help: string; nodes: { target: unknown[] }[] };

const FAILED_ROW = JSON.stringify( [
	{
		started_at: Math.floor( Date.now() / 1000 ),
		trigger: 'manual',
		status: 'fail',
		cause: 'The order was refused.',
		fix: 'Check the payment settings.',
		ms: 1200,
		steps: [
			{ key: 'add_to_cart', status: 'pass', ms: 400, cause: '', fix: '' },
			{ key: 'checkout_page', status: 'fail', ms: 800, cause: 'The order was refused.', fix: 'Check the payment settings.' },
		],
	},
] );

test.describe( 'Accessibility', () => {
	test.afterAll( () => {
		wpCli( 'option delete perfchk_results' );
	} );

	const states: Record< string, () => void > = {
		'empty state': () => wpCli( 'option delete perfchk_results' ),
		'one failed result': () => wpCli( `option update perfchk_results '${ FAILED_ROW }' --format=json` ),
	};

	for ( const [ name, setUp ] of Object.entries( states ) ) {
		test( `Checkout Test screen, ${ name }: no serious or critical axe violation`, async ( { admin, page } ) => {
			setUp();
			await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
			await expect( page.locator( '#wpbody-content' ) ).toBeVisible();

			await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
			const violations = await page.evaluate( async () => {
				const axe = ( window as unknown as { axe: { run: ( ctx: string ) => Promise< { violations: Violation[] } > } } ).axe;
				return ( await axe.run( '#wpbody-content' ) ).violations;
			} );

			const blocking = violations.filter( ( v ) => 'serious' === v.impact || 'critical' === v.impact );
			expect(
				blocking.map( ( v ) => `${ v.id } (${ v.impact }): ${ v.help } — ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` ),
				'serious or critical axe violations'
			).toEqual( [] );
		} );
	}
} );
