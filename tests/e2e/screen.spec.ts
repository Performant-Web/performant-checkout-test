import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Checkout Test screen', () => {
	test( 'Run now adds a row without a reload', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await expect( page.getByText( 'This does not prove your live payment gateway works.' ) ).toBeVisible();

		const rows = page.locator( '#perfchk-results tbody tr' );
		const before = await rows.count();
		if ( 0 === before ) {
			await expect( page.getByText( 'No test has run yet.' ) ).toBeVisible();
		}
		await page.evaluate( () => {
			( window as unknown as { perfchkKept: boolean } ).perfchkKept = true;
		} );

		await page.getByRole( 'button', { name: 'Run now' } ).click();
		await expect( rows ).toHaveCount( before + 1, { timeout: 90_000 } );
		expect( await page.evaluate( () => ( window as unknown as { perfchkKept?: boolean } ).perfchkKept ) ).toBe( true );
	} );
} );
