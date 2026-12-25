import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

test.describe( 'Checkout Test screen', () => {
	test( 'Run now adds a row without a reload', async ( { admin, page } ) => {
		// Start from no results every time, so the empty state is what the screen shows first.
		wpCli( 'option delete perfchk_results' );

		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await expect( page.getByText( 'This does not prove your live payment gateway works.' ) ).toBeVisible();
		await expect( page.getByText( 'No test has run yet.' ) ).toBeVisible();

		await page.evaluate( () => {
			( window as unknown as { perfchkKept: boolean } ).perfchkKept = true;
		} );

		await page.getByRole( 'button', { name: 'Run now' } ).click();
		// Passed, failed or skipped: the row is there either way.
		await expect( page.locator( '#perfchk-results tbody tr' ) ).toHaveCount( 1, { timeout: 90_000 } );
		expect( await page.evaluate( () => ( window as unknown as { perfchkKept?: boolean } ).perfchkKept ) ).toBe( true );
	} );
} );
