import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

test.describe( 'Settings', () => {
	test( 'schedule and alert are saved and shown again', async ( { admin, page } ) => {
		wpCli( 'option delete perfchk_schedule perfchk_alert' );
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );

		await page.getByLabel( 'Run the test automatically' ).selectOption( 'daily' );
		await page.getByLabel( 'Email me when a step fails' ).check();
		await page.getByLabel( 'Email address' ).fill( 'owner@example.com' );
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Run the test automatically' ) ).toHaveValue( 'daily' );
		await expect( page.getByLabel( 'Email me when a step fails' ) ).toBeChecked();
		await expect( page.getByLabel( 'Email address' ) ).toHaveValue( 'owner@example.com' );
		await expect( page.getByText( /Next test:/ ) ).toBeVisible();
	} );
} );
