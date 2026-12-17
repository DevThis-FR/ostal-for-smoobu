<?php
/**
 * Shortcodes and front-end assets.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
class Frontend {

	/**
	 * Whether the global config was printed.
	 *
	 * @var bool
	 */
	private static $config_printed = false;

	/**
	 * Whether the CSS variables were output.
	 *
	 * @var bool
	 */
	private static $vars_printed = false;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
	}

	/**
	 * Registers shortcodes.
	 *
	 * @return void
	 */
	public static function register_shortcodes() {
		add_shortcode( 'ostal_booking', array( __CLASS__, 'shortcode_booking' ) );
		add_shortcode( 'ostal_calendar', array( __CLASS__, 'shortcode_calendar' ) );
		add_shortcode( 'ostal_engine', array( __CLASS__, 'shortcode_engine' ) );
	}

	/**
	 * Registers scripts and styles.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'ostal', OSTAL_URL . 'assets/css/ostal.css', array(), OSTAL_VERSION );
		wp_register_script(
			'ostal',
			OSTAL_URL . 'assets/js/ostal.js',
			array(),
			OSTAL_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * BCP 47 language tag for Intl APIs.
	 *
	 * @return string
	 */
	private static function bcp47() {
		return str_replace( '_', '-', determine_locale() );
	}

	/**
	 * Enqueues assets and prints the shared configuration once.
	 *
	 * @return string Markup to output before the module (CSS variables when the stylesheet was already printed).
	 */
	public static function enqueue() {
		wp_enqueue_style( 'ostal' );
		wp_enqueue_script( 'ostal' );
		$html = '';
		if ( ! self::$vars_printed ) {
			self::$vars_printed = true;
			$css                = self::css_variables();
			if ( '' !== $css && wp_style_is( 'ostal', 'done' ) ) {
				// The stylesheet already went out in <head> (Elementor prints widget styles early): attach the variables to a
				// style-less handle, which WordPress prints with the late styles in the footer.
				wp_register_style( 'ostal-vars', false, array(), OSTAL_VERSION );
				wp_add_inline_style( 'ostal-vars', wp_strip_all_tags( $css ) );
				wp_enqueue_style( 'ostal-vars' );
			} elseif ( '' !== $css ) {
				wp_add_inline_style( 'ostal', $css );
			}
		}
		if ( self::$config_printed ) {
			return $html;
		}
		self::$config_printed = true;

		$config = array(
			'rest'      => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'locale'    => self::bcp47(),
			'weekStart' => (int) get_option( 'start_of_week', 1 ),
			'today'     => Availability::today(),
			'maxNights' => (int) Settings::get( 'max_nights', 60 ),
			/**
			 * Filters whether the calendars show the key to the day colours.
			 *
			 * @param bool $show Show the legend. Default true.
			 */
			'legend'    => (bool) apply_filters( 'ostal_show_legend', true ),
			'i18n'      => self::strings(),
		);
		/**
		 * Filters the front-end configuration.
		 *
		 * @param array $config Config.
		 */
		$config = apply_filters( 'ostal_frontend_config', $config );
		wp_add_inline_script( 'ostal', 'window.ostalConfig = ' . wp_json_encode( $config ) . ';', 'before' );
		return $html;
	}

	/**
	 * Translated strings for the script.
	 *
	 * @return array
	 */
	private static function strings() {
		return array(
			'prevMonth'       => __( 'Previous month', 'ostal-for-smoobu' ),
			'nextMonth'       => __( 'Next month', 'ostal-for-smoobu' ),
			'available'       => __( 'available', 'ostal-for-smoobu' ),
			'unavailable'     => __( 'not available', 'ostal-for-smoobu' ),
			'checkoutOnly'    => __( 'departure only', 'ostal-for-smoobu' ),
			'checkinOnly'     => __( 'arrival only', 'ostal-for-smoobu' ),
			'selected'        => __( 'selected', 'ostal-for-smoobu' ),
			'legend'          => __( 'Calendar legend', 'ostal-for-smoobu' ),
			'legendFree'      => __( 'Available', 'ostal-for-smoobu' ),
			'legendFreePrice' => __( 'Available (price per night)', 'ostal-for-smoobu' ),
			'legendBusy'      => __( 'Not available', 'ostal-for-smoobu' ),
			'legendCheckin'   => __( 'Arrival only', 'ostal-for-smoobu' ),
			'legendCheckout'  => __( 'Departure only', 'ostal-for-smoobu' ),
			'legendSelected'  => __( 'Your stay', 'ostal-for-smoobu' ),
			'chooseArrival'   => __( 'Select your arrival date', 'ostal-for-smoobu' ),
			'chooseDepart'    => __( 'Select your departure date', 'ostal-for-smoobu' ),
			/* translators: %d: number of nights. */
			'minStay'         => __( 'Minimum stay: %d nights', 'ostal-for-smoobu' ),
			'loading'         => __( 'Loading availability…', 'ostal-for-smoobu' ),
			'loadError'       => __( 'Availability could not be loaded. Please try again later.', 'ostal-for-smoobu' ),
			'checking'        => __( 'Checking availability and price…', 'ostal-for-smoobu' ),
			/* translators: %d: number of nights. */
			'nightsOne'       => __( '%d night', 'ostal-for-smoobu' ),
			/* translators: %d: number of nights. */
			'nightsMany'      => __( '%d nights', 'ostal-for-smoobu' ),
			'total'           => __( 'Total', 'ostal-for-smoobu' ),
			'from'            => __( 'from', 'ostal-for-smoobu' ),
			'perNight'        => __( 'per night', 'ostal-for-smoobu' ),
			'clear'           => __( 'Clear dates', 'ostal-for-smoobu' ),
			'securing'        => __( 'Securing your request…', 'ostal-for-smoobu' ),
			'sending'         => __( 'Sending…', 'ostal-for-smoobu' ),
			'redirecting'     => __( 'Redirecting to the secure payment page…', 'ostal-for-smoobu' ),
			'genericError'    => __( 'Something went wrong. Please try again or contact us.', 'ostal-for-smoobu' ),
			'tooLong'         => __( 'This stay is too long to be booked online.', 'ostal-for-smoobu' ),
			'statusTitle'     => __( 'Your booking', 'ostal-for-smoobu' ),
			'statusPending'   => __( 'We are waiting for the payment confirmation. This page updates automatically.', 'ostal-for-smoobu' ),
			'statusDone'      => __( 'Your stay is confirmed. A confirmation email is on its way.', 'ostal-for-smoobu' ),
			'statusFailed'    => __( 'The payment was not completed. Your dates are not reserved.', 'ostal-for-smoobu' ),
			'statusConflict'  => __( 'Sorry, these dates were booked by another guest while you were paying. You will be refunded, and we will contact you by email.', 'ostal-for-smoobu' ),
			'showEngine'      => __( 'Show the booking engine', 'ostal-for-smoobu' ),
			'engineNotice'    => __( 'The booking engine is provided by Smoobu. Loading it connects your browser to Smoobu.', 'ostal-for-smoobu' ),
		);
	}

	/**
	 * CSS custom properties from the settings.
	 *
	 * @return string
	 */
	public static function css_variables() {
		$vars = array(
			'--ostal-accent'    => sanitize_hex_color( Settings::get( 'color_accent' ) ),
			'--ostal-available' => sanitize_hex_color( Settings::get( 'color_available' ) ),
			'--ostal-booked'    => sanitize_hex_color( Settings::get( 'color_booked' ) ),
			'--ostal-text'      => sanitize_hex_color( Settings::get( 'color_text' ) ),
			'--ostal-radius'    => absint( Settings::get( 'radius', 8 ) ) . 'px',
		);
		$css  = '';
		foreach ( $vars as $name => $value ) {
			if ( $value ) {
				$css .= $name . ':' . $value . ';';
			}
		}
		return '' === $css ? '' : '.ostal{' . $css . '}';
	}

	/**
	 * Normalizes shortcode/block attributes.
	 *
	 * @param array $atts Attributes.
	 * @return array
	 */
	public static function normalize_atts( $atts ) {
		$atts      = shortcode_atts(
			array(
				'apartment' => 0,
				'months'    => Settings::get( 'months', 2 ),
				'prices'    => Settings::get( 'show_prices', 1 ) ? 'yes' : 'no',
				'title'     => '',
				'class'     => '',
			),
			is_array( $atts ) ? $atts : array()
		);
		$apartment = absint( $atts['apartment'] );
		if ( ! $apartment ) {
			$apartment = Properties::default_id();
		}
		return array(
			'apartment' => $apartment,
			'months'    => min( 12, max( 1, absint( $atts['months'] ) ) ),
			'prices'    => in_array( strtolower( (string) $atts['prices'] ), array( 'yes', '1', 'true', 'on' ), true ) && Settings::get( 'show_prices', 1 ),
			'title'     => sanitize_text_field( $atts['title'] ),
			'class'     => implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $atts['class'] ) ) ),
		);
	}

	/**
	 * Message shown to editors when the plugin is not ready.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function notice( $message ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<div class="ostal-admin-notice" role="note">' . esc_html( $message ) . '</div>';
	}

	/**
	 * Widget configuration passed to the script.
	 *
	 * @param array  $atts Normalized attributes.
	 * @param string $type booking|calendar.
	 * @return array
	 */
	private static function widget_config( array $atts, $type ) {
		$config = array(
			'type'      => $type,
			'apartment' => $atts['apartment'],
			'name'      => Properties::label( $atts['apartment'] ),
			'months'    => $atts['months'],
			'prices'    => (bool) $atts['prices'],
			'currency'  => Availability::currency( $atts['apartment'] ),
			'maxGuests' => Properties::max_guests( $atts['apartment'] ),
			'mode'      => Settings::get( 'booking_mode', 'request' ),
		);
		return (array) apply_filters( 'ostal_widget_config', $config, $atts, $type );
	}

	/**
	 * Shared checks.
	 *
	 * @param array $atts Attributes.
	 * @return string Empty when OK, otherwise a notice.
	 */
	private static function check_ready( array $atts ) {
		if ( ! Settings::has_credentials() ) {
			return self::notice( __( 'Ostal: connect your Smoobu account in Ostal > Settings.', 'ostal-for-smoobu' ) );
		}
		$enabled = Properties::enabled();
		if ( ! $atts['apartment'] || ! isset( $enabled[ $atts['apartment'] ] ) ) {
			return self::notice( __( 'Ostal: unknown or disabled property. Check the property id in Ostal > Properties.', 'ostal-for-smoobu' ) );
		}
		return '';
	}

	/**
	 * Placeholder shown in the block editor preview (scripts do not run there).
	 *
	 * @param string $label Widget label.
	 * @param array  $atts  Attributes.
	 * @return string|null Null outside the editor preview.
	 */
	private static function editor_placeholder( $label, array $atts ) {
		if ( ! function_exists( 'wp_is_serving_rest_request' ) || ! wp_is_serving_rest_request() ) {
			return null;
		}
		$name = $atts['apartment'] ? Properties::label( $atts['apartment'] ) : __( 'no property selected', 'ostal-for-smoobu' );
		return '<div class="ostal ostal-editor-placeholder"><strong>' . esc_html( $label ) . '</strong> — ' . esc_html( $name ) . '<br><small>' . esc_html__( 'Live availability appears on the published page.', 'ostal-for-smoobu' ) . '</small></div>';
	}

	/**
	 * [ostal_booking] — calendar, quote and booking form.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_booking( $atts ) {
		$atts  = self::normalize_atts( $atts );
		$issue = self::check_ready( $atts );
		if ( '' !== $issue || ! Settings::has_credentials() ) {
			return $issue;
		}
		$placeholder = self::editor_placeholder( __( 'Ostal booking', 'ostal-for-smoobu' ), $atts );
		if ( null !== $placeholder ) {
			return $placeholder;
		}
		$vars = self::enqueue();
		return $vars . ostal_get_template_html(
			'booking.php',
			array(
				'atts'   => $atts,
				'config' => self::widget_config( $atts, 'booking' ),
			)
		);
	}

	/**
	 * [ostal_calendar] — availability calendar only.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_calendar( $atts ) {
		$atts  = self::normalize_atts( $atts );
		$issue = self::check_ready( $atts );
		if ( '' !== $issue || ! Settings::has_credentials() ) {
			return $issue;
		}
		$placeholder = self::editor_placeholder( __( 'Ostal availability calendar', 'ostal-for-smoobu' ), $atts );
		if ( null !== $placeholder ) {
			return $placeholder;
		}
		$vars = self::enqueue();
		return $vars . ostal_get_template_html(
			'calendar.php',
			array(
				'atts'   => $atts,
				'config' => self::widget_config( $atts, 'calendar' ),
			)
		);
	}

	/**
	 * Validates a Smoobu booking engine URL.
	 *
	 * @param string $url URL.
	 * @return string Empty when invalid.
	 */
	public static function sanitize_engine_url( $url ) {
		$url   = esc_url_raw( trim( (string) $url ), array( 'https' ) );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || 'login.smoobu.com' !== strtolower( $parts['host'] ) || empty( $parts['path'] ) || false === strpos( $parts['path'], '/booking-tool/iframe/' ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * [ostal_engine] — the official Smoobu booking engine (iframe).
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_engine( $atts ) {
		$atts = shortcode_atts(
			array(
				'url'     => Settings::get( 'engine_url', '' ),
				'consent' => Settings::get( 'engine_consent', 1 ) ? 'yes' : 'no',
				'class'   => '',
			),
			is_array( $atts ) ? $atts : array()
		);
		$url  = self::sanitize_engine_url( $atts['url'] );
		if ( '' === $url ) {
			return self::notice( __( 'Ostal: paste your Smoobu booking engine URL (Smoobu > Booking Engine > Embed in website) in Ostal > Settings > Booking engine.', 'ostal-for-smoobu' ) );
		}
		$vars = self::enqueue();
		return $vars . ostal_get_template_html(
			'engine.php',
			array(
				'url'     => $url,
				'consent' => in_array( strtolower( (string) $atts['consent'] ), array( 'yes', '1', 'true', 'on' ), true ),
				'class'   => sanitize_html_class( $atts['class'] ),
			)
		);
	}
}
