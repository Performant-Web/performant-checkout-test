import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli } from '../utils/debug-log';

// Org pain suite, textdomain (QUALITY §3, SPEC §6.9): in a non-English locale our strings are translated and
// loading the admin, our screen and the front page leaves no "translation loading was triggered too early"
// line for our domain in debug.log. The site is set to de_DE through WP-CLI; the translation is a test-only
// file (tests/e2e/fixtures/performant-checkout-test-de_DE.l10n.php) that WordPress finds just in time.
const DOMAIN = 'performant-checkout-test';
const L10N = `wp-content/languages/plugins/${ DOMAIN }-de_DE.l10n.php`;

test.describe( 'Org pain suite: text domain', () => {
	let before = 'en_US';

	test.beforeAll( () => {
		before = siteLanguage();
		testsCli( `mkdir -p wp-content/languages/plugins && cp wp-content/plugins/${ DOMAIN }/tests/e2e/fixtures/${ DOMAIN }-de_DE.l10n.php ${ L10N }` );
		siteLanguage( 'de_DE' );
	} );

	test.afterAll( () => {
		siteLanguage( before );
		testsCli( `rm -f ${ L10N }` );
	} );

	test( 'the screen heading is translated and no text domain loads too early', async ( { admin, page } ) => {
		clearDebugLog();

		await admin.visitAdminPage( 'index.php' );
		await admin.visitAdminPage( 'admin.php', `page=${ DOMAIN }` );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Kassentest' } ) ).toBeVisible();
		await page.goto( '/' );

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( DOMAIN ) );
		expect( early, 'early text-domain loading lines for our domain' ).toEqual( [] );
	} );
} );
