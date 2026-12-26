<?php
/**
 * A stand-in for WP-CLI's WP_CLI class, so the command code runs under PHPUnit. Loaded by the test
 * bootstrap, before the plugin boots; never loaded in a real site, where WP-CLI defines the class itself.
 *
 * @package Performant\CheckoutTest
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound,PEAR.NamingConventions.ValidClassName.Invalid,Squiz.Commenting.ClassComment.Missing,Squiz.Commenting.FunctionComment.Missing,Squiz.Commenting.FunctionComment.MissingParamTag,Generic.CodeAnalysis.UnusedFunctionParameter,Universal.NamingConventions.NoReservedKeywordParameterNames,WordPress.Security.EscapeOutput.OutputNotEscaped

if ( class_exists( 'WP_CLI' ) ) {
	return;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- WP-CLI's own class name.
class WP_CLI {
	/**
	 * Every call so far, as [ method, message ].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	public static array $calls = array();

	/**
	 * Commands registered with add_command().
	 *
	 * @var string[]
	 */
	public static array $commands = array();

	public static function line( $message ) {
		self::$calls[] = array( 'line', (string) $message );
	}

	public static function log( $message ) {
		self::$calls[] = array( 'log', (string) $message );
	}

	public static function success( $message ) {
		self::$calls[] = array( 'success', (string) $message );
	}

	public static function warning( $message ) {
		self::$calls[] = array( 'warning', (string) $message );
	}

	/**
	 * Real WP-CLI exits with status 1 here; the stand-in only records the call.
	 */
	public static function error( $message ) {
		self::$calls[] = array( 'error', (string) $message );
	}

	public static function add_command( $name, $class ) {
		self::$commands[] = (string) $name;
	}
}
