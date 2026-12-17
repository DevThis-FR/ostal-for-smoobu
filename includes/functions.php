<?php
/**
 * Public helper functions.
 *
 * @package Ostal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns a setting value.
 *
 * @param string $key     Setting key.
 * @param mixed  $fallback Fallback value.
 * @return mixed
 */
function ostal_get_setting( $key, $fallback = null ) {
	return \Ostal\Settings::get( $key, $fallback );
}

/**
 * Whether the Pro add-on is active and licensed features are available.
 *
 * @return bool
 */
function ostal_is_pro() {
	return (bool) apply_filters( 'ostal_is_pro', false );
}

/**
 * Locates a template, allowing themes to override it in `/ostal/`.
 *
 * @param string $name Template file name, e.g. `booking.php`.
 * @return string Absolute path.
 */
function ostal_locate_template( $name ) {
	$name  = sanitize_file_name( $name );
	$theme = locate_template( array( 'ostal/' . $name ) );
	$path  = $theme ? $theme : OSTAL_DIR . 'templates/' . $name;
	return (string) apply_filters( 'ostal_template_path', $path, $name );
}

/**
 * Renders a template and returns the HTML.
 *
 * @param string $name Template file name.
 * @param array  $args Variables available in the template as `$args`.
 * @return string
 */
function ostal_get_template_html( $name, $args = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $args is used by the included template.
	$path = ostal_locate_template( $name );
	if ( ! is_readable( $path ) ) {
		return '';
	}
	ob_start();
	include $path;
	return (string) ob_get_clean();
}

/**
 * Formats an amount with its currency for display.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO 4217 code.
 * @return string
 */
function ostal_format_price( $amount, $currency = 'EUR' ) {
	$currency = strtoupper( (string) $currency );
	$decimals = ( floor( (float) $amount ) === (float) $amount ) ? 0 : 2;
	$number   = number_format_i18n( (float) $amount, $decimals );
	$symbols  = array(
		'EUR' => '€',
		'USD' => '$',
		'GBP' => '£',
		'CHF' => 'CHF',
		'KRW' => '₩',
	);
	$symbol   = isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : $currency;
	/* translators: 1: amount, 2: currency symbol. */
	$out = sprintf( _x( '%1$s %2$s', 'price format', 'ostal-for-smoobu' ), $number, $symbol );
	return (string) apply_filters( 'ostal_format_price', $out, $amount, $currency );
}

/**
 * Returns the two-letter language code for the current request.
 *
 * @return string
 */
function ostal_current_language() {
	$locale = determine_locale();
	return strtolower( substr( $locale, 0, 2 ) );
}
