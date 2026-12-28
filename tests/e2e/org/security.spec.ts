import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request, type APIRequestContext } from '@playwright/test';
import { wpCli, securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [
	'/performant-checkout-test/v1',
	'/performant-checkout-test/v1/run',
	'/performant-checkout-test/v1/results',
	'/performant-checkout-test/v1/settings',
];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'admin_post_perfchk_save_settings' ];

// The config gives every context the administrator's cookies; these start with none.
const LOGGED_OUT = { storageState: { cookies: [], origins: [] } };

function wpOption( name: string ): string {
	return wpCli( `option get ${ name }` ).trim();
}

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'refuse anonymous users, subscribers and a bad nonce, and change nothing', async ( { page, requestUtils, baseURL } ) => {
		const base = baseURL ?? 'http://localhost:8889';
		const settings = `${ base }/wp-json/performant-checkout-test/v1/settings`;
		const post = `${ base }/wp-admin/admin-post.php`;
		const form = ( nonce: string ) => ( { action: 'perfchk_save_settings', _wpnonce: nonce, schedule: 'weekly', alert_email: 'x@example.com' } );
		wpCli( 'option update perfchk_schedule off' );

		const anonymous = await request.newContext( LOGGED_OUT );
		expect( ( await anonymous.post( settings, { data: { schedule: 'weekly' } } ) ).status(), 'REST, anonymous' ).toBe( 401 );
		// wp-admin/admin-post.php: a logged-out request for an action with no admin_post_nopriv_ hook ends in wp_die( '', 400 ).
		expect( ( await anonymous.post( post, { form: form( 'x' ), maxRedirects: 0 } ) ).status(), 'admin-post, anonymous' ).toBe( 400 );
		expect( wpOption( 'perfchk_schedule' ), 'anonymous admin-post changed nothing' ).toBe( 'off' );
		await anonymous.dispose();

		expect( ( await page.request.post( post, { form: form( 'wrong' ) } ) ).status(), 'admin-post, bad nonce' ).toBe( 403 );

		await requestUtils.createUser( { username: 'perfchk_sub', email: 'perfchk_sub@example.com', password: 'password', roles: [ 'subscriber' ] } ).catch( () => undefined );
		const sub = await request.newContext( LOGGED_OUT );
		await sub.post( `${ base }/wp-login.php`, { form: { log: 'perfchk_sub', pwd: 'password', 'wp-submit': 'Log In' } } );
		const probe = ( await ( await sub.get( `${ base }/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=perfchk_settings` ) ).json() ) as Probe;
		expect( ( await sub.post( post, { form: form( probe.nonce ) } ) ).status(), 'admin-post, subscriber' ).toBe( 403 );
		await sub.dispose();

		expect( wpOption( 'perfchk_schedule' ), 'nothing changed' ).toBe( 'off' );
	} );

	test( 'refuse REST calls from anonymous users, subscribers and a bad or missing nonce, and change nothing', async ( { page, requestUtils, baseURL } ) => {
		const base = baseURL ?? 'http://localhost:8889';
		const route = ( path: string ) => `${ base }/wp-json/performant-checkout-test/v1${ path }`;
		const calls = [
			{ method: 'POST', path: '/run', data: {} },
			{ method: 'GET', path: '/results', data: undefined },
			{ method: 'POST', path: '/settings', data: { schedule: 'weekly', alert_email: 'x@example.com' } },
		] as const;
		// Each call needs its own status for each refusal; a 2xx is a failure.
		const send = ( ctx: APIRequestContext, call: ( typeof calls )[ number ], headers: Record< string, string > = {} ) =>
			ctx.fetch( route( call.path ), { method: call.method, data: call.data, headers, maxRedirects: 0 } );
		const snapshot = () => ( {
			schedule: wpOption( 'perfchk_schedule' ),
			product: wpOption( 'perfchk_product_id' ),
			results: JSON.parse( wpCli( 'option get perfchk_results --format=json' ) || '[]' ) as Array< { started_at?: number } >,
		} );
		const before = snapshot();
		wpCli( 'option update perfchk_schedule off' );
		const unchanged = snapshot();
		expect( unchanged.schedule ).toBe( 'off' );

		const anonymous = await request.newContext( LOGGED_OUT );
		for ( const call of calls ) {
			expect( ( await send( anonymous, call ) ).status(), `${ call.method } ${ call.path }, anonymous` ).toBe( 401 );
		}
		await anonymous.dispose();

		// The administrator's cookies with a wrong nonce, and with no nonce at all (WordPress then treats the request as logged out).
		for ( const call of calls ) {
			expect( ( await send( page.request, call, { 'X-WP-Nonce': 'wrong' } ) ).status(), `${ call.method } ${ call.path }, bad nonce` ).toBe( 403 );
			expect( ( await send( page.request, call ) ).status(), `${ call.method } ${ call.path }, no nonce` ).toBe( 401 );
		}

		await requestUtils.createUser( { username: 'perfchk_sub', email: 'perfchk_sub@example.com', password: 'password', roles: [ 'subscriber' ] } ).catch( () => undefined );
		const sub = await request.newContext( LOGGED_OUT );
		await sub.post( `${ base }/wp-login.php`, { form: { log: 'perfchk_sub', pwd: 'password', 'wp-submit': 'Log In' } } );
		const probe = ( await ( await sub.get( `${ base }/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest` ) ).json() ) as Probe;
		for ( const call of calls ) {
			expect( ( await send( sub, call, { 'X-WP-Nonce': probe.nonce } ) ).status(), `${ call.method } ${ call.path }, subscriber with own nonce` ).toBe( 403 );
		}
		await sub.dispose();

		const after = snapshot();
		expect( after.schedule, 'schedule unchanged' ).toBe( unchanged.schedule );
		expect( after.product, 'test product ID unchanged' ).toBe( before.product );
		expect( after.results.length, 'stored result rows unchanged' ).toBe( unchanged.results.length );
		expect( after.results[ 0 ]?.started_at ?? 0, 'newest stored result unchanged' ).toBe( unchanged.results[ 0 ]?.started_at ?? 0 );
	} );
} );
