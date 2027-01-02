<?php
/**
 * The plugin's one admin screen (SPEC §9 #16, Admin UI).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Admin;

use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Schedule;
use Performant\CheckoutTest\Store;

/**
 * Server-rendered page under WooCommerce; assets/admin.js adds Run now and polling.
 */
final class Screen {

	public const SLUG = 'performant-checkout-test';
	public const CAP  = 'manage_woocommerce';

	/**
	 * The guide's top page, linked from the status header.
	 */
	public const GUIDE_URL = 'https://performantweb.com/guides/checkout-test/';

	/**
	 * The anchors the guide must have, one per Runner::KEYS step. The website's guide is checked against this list at the release gate; a key not listed here links to the guide's top.
	 */
	public const GUIDE_ANCHORS = array( 'add_to_cart', 'cart_page', 'checkout_page', 'shipping_rates', 'order_created', 'thank_you' );

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string|false
	 */
	private static $hook = false;

	/**
	 * Hook the menu and the script.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_perfchk_save_settings', array( self::class, 'save_post' ) );
	}

	/**
	 * Add the WooCommerce submenu.
	 */
	public static function add_menu(): void {
		self::$hook = add_submenu_page(
			'woocommerce',
			__( 'Checkout Test', 'performant-checkout-test' ),
			__( 'Checkout Test', 'performant-checkout-test' ),
			self::CAP,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Load the script on our screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( false === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}
		wp_enqueue_script(
			'perfchk-admin',
			plugins_url( 'assets/admin.js', PERFCHK_FILE ),
			array( 'wp-api-fetch' ),
			PERFCHK_VERSION,
			true
		);
		wp_localize_script(
			'perfchk-admin',
			'perfchkAdmin',
			array(
				'running' => __( 'Running…', 'performant-checkout-test' ),
				'runNow'  => __( 'Run now', 'performant-checkout-test' ),
				'failed'  => __( 'The test could not be run:', 'performant-checkout-test' ),
				'steps'   => self::step_labels(),
				'saved'   => __( 'Settings saved.', 'performant-checkout-test' ),
				'copied'  => __( 'Copied.', 'performant-checkout-test' ),
			)
		);
	}

	/**
	 * Print the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$results = array_slice( Store::results(), 0, Store::MAX_RESULTS );
		echo '<div class="wrap"><h1>' . esc_html__( 'Checkout Test', 'performant-checkout-test' ) . '</h1>';
		echo '<p>' . esc_html__( 'This does not prove your live payment gateway works.', 'performant-checkout-test' ) . '</p>';
		self::notice();
		self::status_header( self::header_row( $results ) );
		self::alert_error_notice();
		self::settings_form();
		self::path_notes();
		echo '<div id="perfchk-error"></div>';
		echo '<p>';
		self::path_picker();
		echo '<button type="button" class="button button-primary" id="perfchk-run">' . esc_html__( 'Run now', 'performant-checkout-test' ) . '</button> ';
		echo '<span id="perfchk-progress" aria-live="polite"></span></p>';
		echo '<p id="perfchk-empty"' . ( $results ? ' hidden' : '' ) . '>' . esc_html__( 'No test has run yet.', 'performant-checkout-test' ) . '</p>';
		self::table( $results );
		self::diagnostics();
		echo '</div>';
	}

	/**
	 * One warning for the perfchk_addresses entries that were dropped (F9), on our screen only.
	 */
	private static function path_notes(): void {
		$notes = Paths::notes();
		if ( ! $notes ) {
			return;
		}
		echo '<div class="notice notice-warning inline">';
		foreach ( $notes as $note ) {
			echo '<p>' . esc_html( $note ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The path picker, only when a valid test address is listed (F9, F10). Nothing is remembered.
	 */
	private static function path_picker(): void {
		if ( ! Paths::has_extra() ) {
			return;
		}
		echo '<label for="perfchk-path">' . esc_html__( 'Path', 'performant-checkout-test' ) . '</label> <select id="perfchk-path">';
		foreach ( Paths::all() as $path ) {
			$label = self::path_option_label( $path );
			echo '<option value="' . esc_attr( $path['id'] ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
	}

	/**
	 * The picker's text for a path.
	 *
	 * @param array{id: string, label: string} $path A path row.
	 */
	private static function path_option_label( array $path ): string {
		if ( Paths::DEFAULT_ID === $path['id'] ) {
			return __( 'Default', 'performant-checkout-test' );
		}
		if ( Paths::DIGITAL_ID === $path['id'] ) {
			return __( 'Digital (no shipping)', 'performant-checkout-test' );
		}
		return $path['label'];
	}

	/**
	 * What a result row shows as its path: empty for default, else Digital or the stored label.
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function row_path( array $row ): string {
		$id = (string) ( $row['path'] ?? Paths::DEFAULT_ID );
		if ( Paths::DEFAULT_ID === $id || '' === $id ) {
			return '';
		}
		if ( Paths::DIGITAL_ID === $id ) {
			return __( 'Digital', 'performant-checkout-test' );
		}
		return (string) ( $row['path_label'] ?? $id );
	}

	/**
	 * Whether any shown row took a path other than default (then the Path column shows).
	 *
	 * @param array<int, array<string, mixed>> $results Rows.
	 */
	private static function has_path_column( array $results ): bool {
		foreach ( $results as $row ) {
			if ( '' !== self::row_path( $row ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The Copy diagnostics section: a read-only textarea (works without JS) and a button JS reveals.
	 */
	private static function diagnostics(): void {
		echo '<details id="perfchk-diagnostics"><summary>' . esc_html__( 'Diagnostics for support', 'performant-checkout-test' ) . '</summary>';
		echo '<p><label for="perfchk-diagnostics-text" class="screen-reader-text">' . esc_html__( 'Diagnostics', 'performant-checkout-test' ) . '</label>';
		echo '<textarea id="perfchk-diagnostics-text" class="large-text code" rows="14" readonly>' . esc_textarea( Diagnostics::text() ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfchk-copy" hidden>' . esc_html__( 'Copy diagnostics', 'performant-checkout-test' ) . '</button> ';
		echo '<span id="perfchk-copied" aria-live="polite"></span></p></details>';
	}

	/**
	 * Handle the form without JS: save, then back to the screen with a notice code.
	 */
	public static function save_post(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'performant-checkout-test' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perfchk_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$input = array(
			'schedule'      => isset( $_POST['schedule'] ) ? sanitize_key( wp_unslash( $_POST['schedule'] ) ) : 'off',
			'alert_enabled' => ! empty( $_POST['alert_enabled'] ),
			'alert_email'   => isset( $_POST['alert_email'] ) ? sanitize_text_field( wp_unslash( $_POST['alert_email'] ) ) : '',
			// An unticked box sends nothing, so the form always says whether it is ticked.
			'keep_data'     => ! empty( $_POST['keep_data'] ),
		);
		if ( Paths::has_extra() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked above; sanitized on the next line.
			$ids                     = isset( $_POST['schedule_paths'] ) ? (array) wp_unslash( $_POST['schedule_paths'] ) : array();
			$input['schedule_paths'] = array_map( 'sanitize_text_field', array_filter( $ids, 'is_string' ) );
		}
		// phpcs:enable
		$saved = Store::save_settings( $input );
		$code  = is_wp_error( $saved ) ? $saved->get_error_code() : 'saved';
		$args  = array( 'perfchk_notice' => $code );
		if ( is_wp_error( $saved ) && 'perfchk_invalid_schedule_paths' === $code && isset( $input['schedule_paths'] ) ) {
			// The sent ids are echoed back only to name an unknown one, and only ever escaped.
			$args['perfchk_ids'] = implode( ',', $input['schedule_paths'] );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * The notice after a no-JS save (our screen only).
	 */
	private static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a message only.
		$code = isset( $_GET['perfchk_notice'] ) ? sanitize_key( wp_unslash( $_GET['perfchk_notice'] ) ) : '';
		if ( '' === $code ) {
			return;
		}
		$messages = array(
			'saved'                          => __( 'Settings saved.', 'performant-checkout-test' ),
			'perfchk_invalid_email'          => __( 'Enter a valid email address.', 'performant-checkout-test' ),
			'perfchk_invalid_schedule'       => __( 'Choose off, daily or weekly.', 'performant-checkout-test' ),
			'perfchk_invalid_schedule_paths' => self::schedule_paths_message(),
		);
		$class    = 'saved' === $code ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( $messages[ $code ] ?? $code ) . '</p></div>';
	}

	/**
	 * The error for a refused schedule path list: the first id that is not known, else "choose at least one".
	 */
	private static function schedule_paths_message(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a message only.
		$sent  = isset( $_GET['perfchk_ids'] ) ? sanitize_text_field( wp_unslash( $_GET['perfchk_ids'] ) ) : '';
		$known = Paths::ids();
		foreach ( array_filter( explode( ',', $sent ) ) as $id ) {
			if ( ! in_array( $id, $known, true ) ) {
				/* translators: 1: path id, 2: known path ids. */
				return sprintf( __( 'Unknown path "%1$s". Known paths: %2$s', 'performant-checkout-test' ), $id, implode( ', ', $known ) );
			}
		}
		return __( 'Choose at least one path to run on the schedule.', 'performant-checkout-test' );
	}

	/**
	 * The row the header shows: the newest overall and the newest of each scheduled path (schedule not off), the worst of them.
	 *
	 * @param array<int, array<string, mixed>> $results Rows, newest first.
	 * @return array<string, mixed>
	 */
	private static function header_row( array $results ): array {
		if ( ! $results ) {
			return array();
		}
		$considered = array( $results[0] );
		if ( 'off' !== Store::schedule() ) {
			$seen = array();
			foreach ( $results as $row ) {
				$id = (string) ( $row['path'] ?? Paths::DEFAULT_ID );
				if ( in_array( $id, Store::schedule_paths(), true ) && ! isset( $seen[ $id ] ) ) {
					$seen[ $id ]  = true;
					$considered[] = $row;
				}
			}
		}
		$rank  = array(
			'fail'    => 0,
			'blocked' => 1,
			'skipped' => 2,
			'pass'    => 3,
		);
		$worst = $results[0];
		foreach ( $considered as $row ) {
			$a = $rank[ $row['status'] ?? '' ] ?? 4;
			$b = $rank[ $worst['status'] ?? '' ] ?? 4;
			if ( $a < $b || ( $a === $b && (int) ( $row['started_at'] ?? 0 ) > (int) ( $worst['started_at'] ?? 0 ) ) ) {
				$worst = $row;
			}
		}
		return $worst;
	}

	/**
	 * The status header: the last result in green, amber or red, with cause, fix and Learn more.
	 *
	 * @param array<string, mixed> $row The last result row, or empty.
	 */
	private static function status_header( array $row ): void {
		$status = (string) ( $row['status'] ?? '' );
		if ( '' === $status ) {
			return;
		}
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $row['started_at'] ?? 0 ) );
		if ( 'pass' === $status ) {
			/* translators: %s: date and time. */
			$text = sprintf( __( 'The last test passed on %s. Every step worked.', 'performant-checkout-test' ), $date ) . self::path_suffix( $row );
			echo '<div class="notice notice-success inline"><p>' . esc_html( $text ) . '</p></div>';
			return;
		}
		$key   = '';
		$fix   = (string) ( $row['fix'] ?? '' );
		$cause = (string) ( $row['cause'] ?? '' );
		foreach ( (array) ( $row['steps'] ?? array() ) as $line ) {
			if ( is_array( $line ) && ! in_array( $line['status'] ?? '', array( 'pass', 'not_reached' ), true ) ) {
				$key = (string) ( $line['key'] ?? '' );
				break;
			}
		}
		if ( '' === $fix && in_array( $status, array( 'fail', 'blocked' ), true ) ) {
			$fix = __( 'Check what changed on the site since the last test that passed (plugin or theme updates, shipping or payment settings), then click Run now.', 'performant-checkout-test' );
		}
		if ( 'fail' === $status ) {
			/* translators: 1: step name, 2: cause. */
			$text = sprintf( __( 'The last test failed at %1$s: %2$s', 'performant-checkout-test' ), self::step_label( $key ), $cause );
		} elseif ( 'blocked' === $status ) {
			/* translators: 1: step name, 2: cause. */
			$text = sprintf( __( 'The last test was blocked at %1$s: %2$s', 'performant-checkout-test' ), self::step_label( $key ), $cause );
		} else {
			/* translators: %s: cause. */
			$text = sprintf( __( 'The last test was skipped: %s', 'performant-checkout-test' ), $cause );
		}
		$text .= self::path_suffix( $row );
		$class = 'fail' === $status ? 'notice-error' : 'notice-warning';
		echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( $text ) . '</p>';
		if ( '' !== $fix ) {
			echo '<p>' . esc_html( __( 'Fix:', 'performant-checkout-test' ) . ' ' . $fix ) . '</p>';
		}
		// Only a key the guide has gets an anchor; anything else would be a dead link.
		$url = self::GUIDE_URL . ( in_array( $key, self::GUIDE_ANCHORS, true ) ? '#' . $key : '' );
		echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Learn more', 'performant-checkout-test' ) . '</a></p></div>';
	}

	/**
	 * " Path: <label>" for a non-default row, else nothing.
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function path_suffix( array $row ): string {
		$path = self::row_path( $row );
		/* translators: %s: path name. */
		return '' === $path ? '' : ' ' . sprintf( __( 'Path: %s', 'performant-checkout-test' ), $path );
	}

	/**
	 * A notice when the last alert email could not be sent (F5).
	 */
	private static function alert_error_notice(): void {
		$error = Store::alert_error();
		if ( null === $error ) {
			return;
		}
		/* translators: 1: date and time, 2: error message. */
		$text = sprintf( __( 'The alert email could not be sent on %1$s: %2$s.', 'performant-checkout-test' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $error['at'] ), rtrim( $error['message'], '.' ) );
		$fix  = __( 'Fix: check that the site can send email (your host\'s mail settings or a mail plugin).', 'performant-checkout-test' );
		echo '<div class="notice notice-error inline"><p>' . esc_html( $text . ' ' . $fix ) . '</p></div>';
	}

	/**
	 * "Next test: <site date and time>", or null when the schedule is off or nothing is scheduled.
	 */
	public static function next_text(): ?string {
		$next = 'off' !== Store::schedule() ? Schedule::next() : null;
		if ( null === $next ) {
			return null;
		}
		/* translators: %s: date and time in the site's timezone. */
		return sprintf( __( 'Next test: %s', 'performant-checkout-test' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) );
	}

	/**
	 * The settings form (F7): schedule, alert switch and address.
	 */
	private static function settings_form(): void {
		$schedule = Store::schedule();
		$next     = self::next_text();
		$options  = array(
			'off'    => __( 'Off', 'performant-checkout-test' ),
			'daily'  => __( 'Daily', 'performant-checkout-test' ),
			'weekly' => __( 'Weekly', 'performant-checkout-test' ),
		);
		echo '<div id="perfchk-settings-notice"></div>';
		echo '<form method="post" id="perfchk-settings" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfchk_save_settings">';
		wp_nonce_field( 'perfchk_settings' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="perfchk-schedule">' . esc_html__( 'Run the test automatically', 'performant-checkout-test' ) . '</label></th><td>';
		echo '<select name="schedule" id="perfchk-schedule">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $schedule, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		if ( null !== $next ) {
			echo '<p class="description" id="perfchk-next">' . esc_html( $next ) . '</p>';
		}
		echo '</td></tr>';
		self::schedule_paths_row();
		echo '<tr><th scope="row">' . esc_html__( 'Email me when a step fails', 'performant-checkout-test' ) . '</th><td>';
		echo '<label><input type="checkbox" name="alert_enabled" value="1" id="perfchk-alert"' . checked( Store::alert()['enabled'], true, false ) . '> ' . esc_html__( 'Email me when a step fails', 'performant-checkout-test' ) . '</label><br>';
		echo '<label for="perfchk-email" class="screen-reader-text">' . esc_html__( 'Email address', 'performant-checkout-test' ) . '</label>';
		echo '<input type="email" name="alert_email" id="perfchk-email" class="regular-text" value="' . esc_attr( Store::alert_address() ) . '">';
		echo '<p class="description">' . esc_html__( 'One email when a step fails and one when it works again.', 'performant-checkout-test' ) . '</p>';
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Keep data', 'performant-checkout-test' ) . '</th><td>';
		echo '<label><input type="checkbox" name="keep_data" value="1" id="perfchk-keep-data"' . checked( Store::keep_data(), true, false ) . '> ' . esc_html__( 'Keep results and settings when the plugin is deleted', 'performant-checkout-test' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Test orders and the test product are always removed.', 'performant-checkout-test' ) . '</p>';
		echo '</td></tr></tbody></table>';
		echo '<p class="submit"><button type="submit" class="button button-secondary" id="perfchk-save">' . esc_html__( 'Save settings', 'performant-checkout-test' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * The "Paths on the schedule" row, only when the Run now picker is shown (F11).
	 */
	private static function schedule_paths_row(): void {
		if ( ! Paths::has_extra() ) {
			return;
		}
		$listed = Store::schedule_paths();
		echo '<tr><th scope="row">' . esc_html__( 'Paths on the schedule', 'performant-checkout-test' ) . '</th><td><fieldset>';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Paths on the schedule', 'performant-checkout-test' ) . '</legend>';
		foreach ( Paths::all() as $path ) {
			echo '<label><input type="checkbox" name="schedule_paths[]" value="' . esc_attr( $path['id'] ) . '"' . checked( in_array( $path['id'], $listed, true ), true, false ) . '> ' . esc_html( self::path_option_label( $path ) ) . '</label><br>';
		}
		echo '</fieldset></td></tr>';
	}

	/**
	 * The results table (hidden while empty; the JS fills it).
	 *
	 * @param array<int, array<string, mixed>> $results Rows, newest first.
	 */
	private static function table( array $results ): void {
		$with_path = self::has_path_column( $results );
		echo '<table class="widefat striped" id="perfchk-results"' . ( $results ? '' : ' hidden' ) . '><thead><tr>';
		foreach ( self::headers( $with_path ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $results as $row ) {
			echo '<tr>';
			foreach ( self::cells( $row, $with_path ) as $cell ) {
				echo '<td>' . esc_html( $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The table headers, translated (escaped when printed).
	 *
	 * @param bool $with_path Whether the table has the Path column.
	 * @return string[]
	 */
	private static function headers( bool $with_path ): array {
		$path = $with_path ? array( __( 'Path', 'performant-checkout-test' ) ) : array();
		return array_merge(
			array(
				__( 'Date', 'performant-checkout-test' ),
				__( 'Trigger', 'performant-checkout-test' ),
			),
			$path,
			array(
				__( 'Result', 'performant-checkout-test' ),
				__( 'Step', 'performant-checkout-test' ),
				__( 'Cause', 'performant-checkout-test' ),
				__( 'Fix', 'performant-checkout-test' ),
				__( 'Time', 'performant-checkout-test' ),
			)
		);
	}

	/**
	 * A status in plain words; an unknown status is shown as stored.
	 *
	 * @param string $status pass, fail, blocked, skipped or not_reached.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'pass'        => __( 'Passed', 'performant-checkout-test' ),
			'fail'        => __( 'Failed', 'performant-checkout-test' ),
			'blocked'     => __( 'Blocked', 'performant-checkout-test' ),
			'skipped'     => __( 'Skipped', 'performant-checkout-test' ),
			'not_reached' => __( 'Not reached', 'performant-checkout-test' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * A step key in plain words; a key added through perfchk_steps is shown as stored.
	 *
	 * @param string $key Step key.
	 */
	public static function step_label( string $key ): string {
		return self::step_labels()[ $key ] ?? $key;
	}

	/**
	 * Every built-in step key with its plain-words label (also passed to assets/admin.js).
	 *
	 * @return array<string, string>
	 */
	public static function step_labels(): array {
		return array(
			'add_to_cart'    => __( 'Add to cart', 'performant-checkout-test' ),
			'cart_page'      => __( 'Cart page', 'performant-checkout-test' ),
			'checkout_page'  => __( 'Checkout page', 'performant-checkout-test' ),
			'shipping_rates' => __( 'Shipping rates', 'performant-checkout-test' ),
			'order_created'  => __( 'Order created', 'performant-checkout-test' ),
			'thank_you'      => __( 'Thank-you page', 'performant-checkout-test' ),
		);
	}

	/**
	 * The cell texts of one row.
	 *
	 * @param array<string, mixed> $row       Result row.
	 * @param bool                 $with_path Whether the table has the Path column.
	 * @return string[]
	 */
	private static function cells( array $row, bool $with_path ): array {
		$step = '';
		foreach ( (array) ( $row['steps'] ?? array() ) as $line ) {
			if ( is_array( $line ) && 'pass' !== ( $line['status'] ?? '' ) && 'not_reached' !== ( $line['status'] ?? '' ) ) {
				$step = self::step_label( (string) ( $line['key'] ?? '' ) );
				break;
			}
		}
		$trigger = 'schedule' === ( $row['trigger'] ?? '' ) ? __( 'Schedule', 'performant-checkout-test' ) : __( 'Run now', 'performant-checkout-test' );
		$cells   = array(
			(string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $row['started_at'] ?? 0 ) ),
			$trigger,
		);
		if ( $with_path ) {
			$cells[] = self::row_path( $row );
		}
		return array_merge(
			$cells,
			array(
				self::status_label( (string) ( $row['status'] ?? '' ) ),
				$step,
				(string) ( $row['cause'] ?? '' ),
				(string) ( $row['fix'] ?? '' ),
				(string) round( (int) ( $row['ms'] ?? 0 ) / 1000, 1 ) . ' s',
			)
		);
	}
}
