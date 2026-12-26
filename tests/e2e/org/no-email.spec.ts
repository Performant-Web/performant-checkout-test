import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { runDueCron, testsCli, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §6.3, §6.9): with default settings (alerts off), activating the
// plugin, opening the screen, a Run now, a settings save that keeps alerts off and the due cron events make no
// wp_mail() call. The test-only mu-plugin tests/e2e/fixtures/mail-logger.php records every call nobody
// short-circuited in the option perfchk_mail_log.
const MAIL_MU = 'wp-content/mu-plugins/perfchk-mail-logger.php';

const mailLog = (): unknown[] => JSON.parse( wpCli( 'option get perfchk_mail_log --format=json' ).trim() || '[]' );

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-checkout-test/tests/e2e/fixtures/mail-logger.php ${ MAIL_MU }` );
		wpCli( 'option delete perfchk_mail_log perfchk_alert perfchk_schedule perfchk_results' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `rm -f ${ MAIL_MU }` );
		wpCli( 'option delete perfchk_mail_log perfchk_results' );
	} );

	test( 'activation, the screen, a run, a save and cron send no mail while alerts are off', async ( { admin, page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		await setPluginStatus( requestUtils, 'active' );

		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await page.getByRole( 'button', { name: 'Run now' } ).click();
		await expect( page.locator( '#perfchk-results tbody tr' ) ).toHaveCount( 1, { timeout: 120_000 } );

		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		expect( wpCli( 'option get perfchk_alert --format=json' ) ).not.toContain( '"enabled":true' );

		runDueCron();

		expect( mailLog(), 'wp_mail() calls (SPEC §6.3)' ).toEqual( [] );
	} );
} );
