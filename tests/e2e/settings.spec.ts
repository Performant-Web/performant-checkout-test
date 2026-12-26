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

	test( '"Next test:" follows the schedule after a save, without a reload', async ( { admin, page } ) => {
		wpCli( 'option update perfchk_schedule off' );
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await expect( page.getByText( /Next test:/ ) ).toHaveCount( 0 );

		await page.getByLabel( 'Run the test automatically' ).selectOption( 'daily' );
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByText( /Next test:/ ) ).toBeVisible();

		await page.getByLabel( 'Run the test automatically' ).selectOption( 'off' );
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.getByText( /Next test:/ ) ).toHaveCount( 0 );
	} );

	test( 'a bad address is refused and the schedule stays off', async ( { admin, page } ) => {
		wpCli( 'option update perfchk_schedule off' );
		await admin.visitAdminPage( 'admin.php', 'page=performant-checkout-test' );
		await page.getByLabel( 'Run the test automatically' ).selectOption( 'weekly' );
		await page.getByLabel( 'Email address' ).evaluate( ( el: HTMLInputElement ) => {
			el.type = 'text';
			el.value = 'not-an-email';
		} );
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		await expect( page.locator( '#perfchk-settings-notice .notice-error' ) ).toBeVisible();
		expect( wpCli( 'option get perfchk_schedule' ).trim() ).toBe( 'off' );
	} );
} );
