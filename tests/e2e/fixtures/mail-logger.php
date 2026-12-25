<?php
/**
 * Test-only mail recorder (#30, SPEC §6.3). tests/ never ships (.distignore).
 *
 * tests/e2e/no-side-effects.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it, and its option, afterwards. It changes no mail: at the last priority on `pre_wp_mail` it notes
 * each wp_mail() call that nobody short-circuited, so the spec can prove a run let none through.
 *
 * @package Performant\CheckoutTest
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		$log   = (array) get_option( 'perfchk_mail_log', array() );
		$log[] = array(
			'to'      => $atts['to'] ?? '',
			'subject' => (string) ( $atts['subject'] ?? '' ),
		);
		update_option( 'perfchk_mail_log', $log, false );
		return $short_circuit;
	},
	PHP_INT_MAX,
	2
);
