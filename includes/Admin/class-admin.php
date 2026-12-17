<?php
/**
 * Settings screens.
 *
 * @package Ostal
 */

namespace Ostal\Admin;

use Ostal\Api\Client;
use Ostal\Availability;
use Ostal\Crypto;
use Ostal\Installer;
use Ostal\Logger;
use Ostal\Properties;
use Ostal\Settings;
use Ostal\Webhook;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Admin {

	const PAGE = 'ostal';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ostal_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_ostal_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OSTAL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page(
			__( 'Ostal for Smoobu', 'ostal-for-smoobu' ),
			'Ostal',
			Installer::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-calendar-alt',
			58
		);
		add_submenu_page( self::PAGE, __( 'Ostal settings', 'ostal-for-smoobu' ), __( 'Settings', 'ostal-for-smoobu' ), Installer::CAPABILITY, self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'ostal-for-smoobu' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin assets.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) && 'post.php' !== $hook && 'edit.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ostal-admin', OSTAL_URL . 'assets/css/admin.css', array(), OSTAL_VERSION );
		wp_enqueue_script( 'ostal-admin', OSTAL_URL . 'assets/js/admin.js', array(), OSTAL_VERSION, true );
		wp_add_inline_script( 'ostal-admin', 'window.ostalAdmin = ' . wp_json_encode( array( 'copied' => __( 'Copied!', 'ostal-for-smoobu' ) ) ) . ';', 'before' );
	}

	/**
	 * Tabs.
	 *
	 * @return array slug => label
	 */
	public static function tabs() {
		$tabs = array(
			'connection' => __( 'Connection', 'ostal-for-smoobu' ),
			'properties' => __( 'Properties', 'ostal-for-smoobu' ),
			'booking'    => __( 'Booking', 'ostal-for-smoobu' ),
			'display'    => __( 'Display', 'ostal-for-smoobu' ),
			'engine'     => __( 'Smoobu booking engine', 'ostal-for-smoobu' ),
			'advanced'   => __( 'Advanced', 'ostal-for-smoobu' ),
		);
		$tabs = (array) apply_filters( 'ostal_settings_tabs', $tabs );
		if ( ! ostal_is_pro() && ! isset( $tabs['pro'] ) ) {
			$tabs['pro'] = __( 'Ostal Pro', 'ostal-for-smoobu' );
		}
		return $tabs;
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';
		$tabs = self::tabs();
		return isset( $tabs[ $tab ] ) ? $tab : 'connection';
	}

	/**
	 * Stores a notice for the next page load.
	 *
	 * @param string $message Message.
	 * @param string $type    success|error|warning|info.
	 * @return void
	 */
	public static function flash( $message, $type = 'success' ) {
		set_transient(
			'ostal_flash_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
	}

	/**
	 * Redirects back to a tab.
	 *
	 * @param string $tab Tab.
	 * @return void
	 */
	private static function back( $tab ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . rawurlencode( $tab ) ) );
		exit;
	}

	/**
	 * Calls GET /api/me and stores the account.
	 *
	 * @return array|WP_Error
	 */
	public static function refresh_account() {
		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$me = $client->me();
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		if ( empty( $me['id'] ) ) {
			return new WP_Error( 'ostal_no_account', __( 'Smoobu did not return the account id.', 'ostal-for-smoobu' ) );
		}
		$account = array(
			'id'      => (int) $me['id'],
			'name'    => sanitize_text_field( trim( ( isset( $me['firstName'] ) ? $me['firstName'] : '' ) . ' ' . ( isset( $me['lastName'] ) ? $me['lastName'] : '' ) ) ),
			'email'   => isset( $me['email'] ) ? sanitize_email( $me['email'] ) : '',
			'checked' => time(),
		);
		update_option( Settings::OPTION_USER, $account, false );
		return $account;
	}

	/**
	 * Setup notice on the dashboard and plugins screen.
	 *
	 * @return void
	 */
	public static function setup_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( Installer::CAPABILITY ) || Settings::has_credentials() ) {
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Ostal is almost ready: connect your Smoobu account to show live availability and take bookings.', 'ostal-for-smoobu' ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ),
			esc_html__( 'Connect Smoobu', 'ostal-for-smoobu' )
		);
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ostal-for-smoobu' ) );
		}
		$tab   = self::current_tab();
		$flash = get_transient( 'ostal_flash_' . get_current_user_id() );
		delete_transient( 'ostal_flash_' . get_current_user_id() );
		?>
		<div class="wrap ostal-admin">
			<h1><?php esc_html_e( 'Ostal for Smoobu', 'ostal-for-smoobu' ); ?></h1>
			<?php if ( is_array( $flash ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $flash['type'] ); ?> is-dismissible"><p><?php echo esc_html( $flash['message'] ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Ostal settings sections', 'ostal-for-smoobu' ); ?>">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $slug ) ); ?>" class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>" <?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="ostal-admin-body">
				<?php
				$method = 'tab_' . $tab;
				if ( method_exists( __CLASS__, $method ) ) {
					call_user_func( array( __CLASS__, $method ) );
				} else {
					/**
					 * Renders a custom settings tab.
					 */
					do_action( 'ostal_settings_tab_' . $tab );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Opens a settings form.
	 *
	 * @param string $tab Tab.
	 * @return void
	 */
	public static function form_open( $tab ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ostal_save">';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'ostal_save_' . $tab );
	}

	/**
	 * Renders an action button (separate form).
	 *
	 * @param string $action_name Action.
	 * @param string $label       Label.
	 * @param string $tab         Tab to return to.
	 * @param string $css_class   Button class.
	 * @param string $confirm Optional confirmation text.
	 * @return void
	 */
	public static function action_button( $action_name, $label, $tab, $css_class = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ostal-inline-form"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="ostal_action">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $action_name ) . '">';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'ostal_action_' . $action_name );
		echo '<button type="submit" class="' . esc_attr( $css_class ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * Connection tab.
	 *
	 * @return void
	 */
	private static function tab_connection() {
		$account  = Settings::account();
		$has      = Settings::has_credentials();
		$constant = Settings::credentials_from_constants();
		$state    = Webhook::state();
		$last     = get_option( Logger::LAST_ERROR );
		?>
		<div class="ostal-card">
			<h2><?php esc_html_e( 'Smoobu API credentials', 'ostal-for-smoobu' ); ?></h2>
			<p><?php esc_html_e( 'In Smoobu, open Settings > Advanced > API Keys, click "Create API Key", then "Generate Secret". Copy both values here. The secret is shown only once by Smoobu. Ostal does not need the "Guest Data (PII)" option.', 'ostal-for-smoobu' ); ?></p>
			<?php if ( $constant ) : ?>
				<p class="ostal-ok"><?php esc_html_e( 'The credentials are defined in wp-config.php (OSTAL_API_KEY and OSTAL_API_SECRET).', 'ostal-for-smoobu' ); ?></p>
			<?php else : ?>
				<?php self::form_open( 'connection' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ostal-api-key"><?php esc_html_e( 'API key', 'ostal-for-smoobu' ); ?></label></th>
						<td><input type="text" id="ostal-api-key" name="api_key" class="regular-text code" value="<?php echo esc_attr( Settings::api_key() ); ?>" autocomplete="off" spellcheck="false"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ostal-api-secret"><?php esc_html_e( 'API secret', 'ostal-for-smoobu' ); ?></label></th>
						<td>
							<input type="password" id="ostal-api-secret" name="api_secret" class="regular-text code" value="" placeholder="<?php echo esc_attr( $has ? Crypto::mask( Settings::api_secret() ) : '' ); ?>" autocomplete="new-password" spellcheck="false">
							<p class="description"><?php esc_html_e( 'Stored encrypted. Leave empty to keep the current secret.', 'ostal-for-smoobu' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save and test the connection', 'ostal-for-smoobu' ) ); ?>
				</form>
			<?php endif; ?>

			<?php if ( $has ) : ?>
				<h3><?php esc_html_e( 'Status', 'ostal-for-smoobu' ); ?></h3>
				<?php if ( ! empty( $account['id'] ) ) : ?>
					<p class="ostal-ok">
						<?php
						/* translators: 1: Smoobu account name, 2: account id, 3: date. */
						echo esc_html( sprintf( __( 'Connected to Smoobu account "%1$s" (#%2$d), last checked %3$s.', 'ostal-for-smoobu' ), $account['name'], $account['id'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $account['checked'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( is_array( $last ) && ! empty( $last['t'] ) && time() - (int) $last['t'] < DAY_IN_SECONDS ) : ?>
					<p class="ostal-error">
						<?php
						/* translators: 1: date, 2: HTTP status, 3: message. */
						echo esc_html( sprintf( __( 'Last API error (%1$s): HTTP %2$d %3$s', 'ostal-for-smoobu' ), wp_date( get_option( 'time_format' ), $last['t'] ), $last['s'], $last['e'] ) );
						?>
					</p>
				<?php endif; ?>
				<div class="ostal-actions">
					<?php self::action_button( 'test', __( 'Test the connection', 'ostal-for-smoobu' ), 'connection', 'button button-secondary' ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="ostal-card">
			<h2><?php esc_html_e( 'Webhook (instant calendar updates)', 'ostal-for-smoobu' ); ?></h2>
			<p><?php esc_html_e( 'Smoobu notifies this site whenever a booking or a rate changes, so the calendar is refreshed immediately instead of waiting for the cache to expire.', 'ostal-for-smoobu' ); ?></p>
			<p>
				<code class="ostal-copy" data-copy><?php echo esc_html( Webhook::url() ); ?></code>
				<button type="button" class="button button-small" data-copy-button><?php esc_html_e( 'Copy', 'ostal-for-smoobu' ); ?></button>
			</p>
			<?php if ( Webhook::is_registered() ) : ?>
				<p class="ostal-ok"><?php esc_html_e( 'Registered in Smoobu.', 'ostal-for-smoobu' ); ?>
				<?php if ( ! empty( $state['last_call'] ) ) : ?>
					<?php
					/* translators: 1: date, 2: event name. */
					echo esc_html( sprintf( __( 'Last event received %1$s (%2$s).', 'ostal-for-smoobu' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['last_call'] ), $state['last_action'] ) );
					?>
				<?php endif; ?>
				</p>
			<?php endif; ?>
			<div class="ostal-actions">
				<?php
				if ( $has ) {
					if ( Webhook::is_registered() ) {
						self::action_button( 'webhook_unregister', __( 'Remove from Smoobu', 'ostal-for-smoobu' ), 'connection' );
					} else {
						self::action_button( 'webhook_register', __( 'Register automatically in Smoobu', 'ostal-for-smoobu' ), 'connection', 'button button-primary' );
					}
				}
				self::action_button( 'webhook_rotate', __( 'Generate a new secret URL', 'ostal-for-smoobu' ), 'connection', 'button', __( 'The current URL will stop working. Continue?', 'ostal-for-smoobu' ) );
				?>
			</div>
			<p class="description"><?php esc_html_e( 'You can also paste this URL manually in Smoobu (Settings > Advanced > API Keys, webhook URL). Keep it private: it contains a secret token.', 'ostal-for-smoobu' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Properties tab.
	 *
	 * @return void
	 */
	private static function tab_properties() {
		$props = Properties::all();
		$sync  = Properties::last_sync();
		?>
		<div class="ostal-card">
			<h2><?php esc_html_e( 'Properties from Smoobu', 'ostal-for-smoobu' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					$sync
						/* translators: %s: date. */
						? sprintf( __( 'Last synchronization: %s. Properties are refreshed daily.', 'ostal-for-smoobu' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $sync ) )
						: __( 'Properties have not been imported yet.', 'ostal-for-smoobu' )
				);
				?>
			</p>
			<div class="ostal-actions">
				<?php self::action_button( 'sync', __( 'Synchronize properties now', 'ostal-for-smoobu' ), 'properties', 'button button-primary' ); ?>
			</div>
		</div>
		<?php if ( $props ) : ?>
			<?php self::form_open( 'properties' ); ?>
			<table class="widefat striped ostal-properties">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Online', 'ostal-for-smoobu' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Smoobu property', 'ostal-for-smoobu' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Name shown on the site', 'ostal-for-smoobu' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Max. guests', 'ostal-for-smoobu' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Page on this site', 'ostal-for-smoobu' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Shortcode', 'ostal-for-smoobu' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $props as $id => $p ) : ?>
						<tr>
							<td><input type="checkbox" name="props[<?php echo esc_attr( $id ); ?>][enabled]" value="1" <?php checked( ! empty( $p['enabled'] ) ); ?> aria-label="<?php esc_attr_e( 'Bookable online', 'ostal-for-smoobu' ); ?>"></td>
							<td>
								<strong><?php echo esc_html( $p['name'] ); ?></strong><br>
								<span class="description">#<?php echo esc_html( $id ); ?>
								<?php
								if ( $p['max_occupancy'] ) {
									/* translators: %d: maximum number of guests. */
									echo ' · ' . esc_html( sprintf( _n( 'up to %d guest', 'up to %d guests', (int) $p['max_occupancy'], 'ostal-for-smoobu' ), (int) $p['max_occupancy'] ) );
								}
								if ( $p['city'] ) {
									echo ' · ' . esc_html( $p['city'] );
								}
								?>
								</span>
							</td>
							<td><input type="text" name="props[<?php echo esc_attr( $id ); ?>][label]" value="<?php echo esc_attr( $p['label'] ); ?>" placeholder="<?php echo esc_attr( $p['name'] ); ?>"></td>
							<td><input type="number" min="0" max="99" class="small-text" name="props[<?php echo esc_attr( $id ); ?>][max_guests]" value="<?php echo esc_attr( $p['max_guests'] ? $p['max_guests'] : '' ); ?>" placeholder="<?php echo esc_attr( $p['max_occupancy'] ); ?>"></td>
							<td><input type="url" name="props[<?php echo esc_attr( $id ); ?>][url]" value="<?php echo esc_attr( $p['url'] ); ?>" placeholder="https://"></td>
							<td><code class="ostal-copy" data-copy>[ostal_booking apartment="<?php echo esc_html( $id ); ?>"]</code> <button type="button" class="button button-small" data-copy-button><?php esc_html_e( 'Copy', 'ostal-for-smoobu' ); ?></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'The page URL is used by the multi-property search (Ostal Pro) and in emails. Translations: with Polylang or WPML, place one shortcode per language page; the widget follows the page language.', 'ostal-for-smoobu' ); ?></p>
			<?php submit_button(); ?>
			</form>
			<div class="ostal-card">
				<h2><?php esc_html_e( 'Shortcodes', 'ostal-for-smoobu' ); ?></h2>
				<ul class="ostal-list">
					<li><code>[ostal_booking apartment="ID" months="2" prices="yes" title=""]</code> — <?php esc_html_e( 'calendar, live price and booking form', 'ostal-for-smoobu' ); ?></li>
					<li><code>[ostal_calendar apartment="ID" months="3"]</code> — <?php esc_html_e( 'availability calendar only', 'ostal-for-smoobu' ); ?></li>
					<li><code>[ostal_engine]</code> — <?php esc_html_e( 'official Smoobu booking engine', 'ostal-for-smoobu' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Blocks: "Ostal booking", "Ostal availability calendar" and "Smoobu booking engine (Ostal)". Elementor: widget "Ostal booking (Smoobu)".', 'ostal-for-smoobu' ); ?></p>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Booking tab.
	 *
	 * @return void
	 */
	private static function tab_booking() {
		$s = Settings::all();
		self::form_open( 'booking' );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'What happens when a guest books', 'ostal-for-smoobu' ); ?></th>
				<td>
					<fieldset>
						<?php foreach ( Settings::booking_modes() as $mode => $label ) : ?>
							<label class="ostal-radio"><input type="radio" name="booking_mode" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $s['booking_mode'], $mode ); ?>> <?php echo esc_html( $label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Request: the dates are not blocked until you accept the request in Ostal > Bookings (one click creates the reservation in Smoobu). Instant: the reservation is created in Smoobu immediately, marked as unpaid.', 'ostal-for-smoobu' ); ?></p>
					<?php if ( ! ostal_is_pro() ) : ?>
						<p class="description"><?php esc_html_e( 'Online payment (Mollie, Stripe) with deposits is available in Ostal Pro.', 'ostal-for-smoobu' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ostal-host-email"><?php esc_html_e( 'Notification email', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="email" id="ostal-host-email" name="host_email" class="regular-text" value="<?php echo esc_attr( $s['host_email'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Guest emails', 'ostal-for-smoobu' ); ?></th>
				<td><label><input type="checkbox" name="guest_emails" value="1" <?php checked( $s['guest_emails'] ); ?>> <?php esc_html_e( 'Send an acknowledgement / confirmation email to the guest (in the language of the page)', 'ostal-for-smoobu' ); ?></label>
				<p class="description"><?php esc_html_e( 'Turn this off if Smoobu already sends automatic messages for website bookings.', 'ostal-for-smoobu' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Form fields', 'ostal-for-smoobu' ); ?></th>
				<td>
					<label><input type="checkbox" name="require_phone" value="1" <?php checked( $s['require_phone'] ); ?>> <?php esc_html_e( 'Phone number required', 'ostal-for-smoobu' ); ?></label><br>
					<label><input type="checkbox" name="collect_address" value="1" <?php checked( $s['collect_address'] ); ?>> <?php esc_html_e( 'Ask for the postal address', 'ostal-for-smoobu' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ostal-terms"><?php esc_html_e( 'Rental terms page', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="url" id="ostal-terms" name="terms_url" class="regular-text" value="<?php echo esc_attr( $s['terms_url'] ); ?>" placeholder="https://">
				<p class="description"><?php esc_html_e( 'Guests must accept these terms and your privacy policy (Settings > Privacy) before booking.', 'ostal-for-smoobu' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="ostal-max-nights"><?php esc_html_e( 'Maximum nights online', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="number" id="ostal-max-nights" name="max_nights" min="1" max="365" class="small-text" value="<?php echo esc_attr( $s['max_nights'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="ostal-channel"><?php esc_html_e( 'Smoobu channel', 'ostal-for-smoobu' ); ?></label></th>
				<td>
					<select id="ostal-channel" name="channel_id">
						<option value="70" <?php selected( (int) $s['channel_id'], 70 ); ?>><?php esc_html_e( 'Homepage (70)', 'ostal-for-smoobu' ); ?></option>
						<option value="13" <?php selected( (int) $s['channel_id'], 13 ); ?>><?php esc_html_e( 'Direct booking (13)', 'ostal-for-smoobu' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'How website reservations appear in Smoobu.', 'ostal-for-smoobu' ); ?></p>
				</td>
			</tr>
		</table>
		<?php do_action( 'ostal_settings_booking_after', $s ); ?>
		<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Display tab.
	 *
	 * @return void
	 */
	private static function tab_display() {
		$s = Settings::all();
		self::form_open( 'display' );
		$colors = array(
			'color_accent'    => __( 'Accent (selection, buttons)', 'ostal-for-smoobu' ),
			'color_available' => __( 'Available days and panel background', 'ostal-for-smoobu' ),
			'color_booked'    => __( 'Booked days', 'ostal-for-smoobu' ),
			'color_text'      => __( 'Text', 'ostal-for-smoobu' ),
		);
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ostal-months"><?php esc_html_e( 'Months displayed', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="number" id="ostal-months" name="months" min="1" max="12" class="small-text" value="<?php echo esc_attr( $s['months'] ); ?>">
				<p class="description"><?php esc_html_e( 'Default for shortcodes and blocks. The calendar shows fewer months on small screens.', 'ostal-for-smoobu' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Prices', 'ostal-for-smoobu' ); ?></th>
				<td><label><input type="checkbox" name="show_prices" value="1" <?php checked( $s['show_prices'] ); ?>> <?php esc_html_e( 'Show nightly prices in the calendar', 'ostal-for-smoobu' ); ?></label></td>
			</tr>
			<?php foreach ( $colors as $key => $label ) : ?>
				<tr>
					<th scope="row"><label for="ostal-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input type="color" id="ostal-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><label for="ostal-radius"><?php esc_html_e( 'Corner radius (px)', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="number" id="ostal-radius" name="radius" min="0" max="24" class="small-text" value="<?php echo esc_attr( $s['radius'] ); ?>"></td>
			</tr>
		</table>
		<p class="description"><?php esc_html_e( 'The widgets use your theme font. Advanced styling: override the CSS variables --ostal-accent, --ostal-available, --ostal-booked, --ostal-text, --ostal-radius, or copy the templates to yourtheme/ostal/.', 'ostal-for-smoobu' ); ?></p>
		<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Booking engine tab.
	 *
	 * @return void
	 */
	private static function tab_engine() {
		$s = Settings::all();
		self::form_open( 'engine' );
		?>
		<p><?php esc_html_e( 'Optional: embed the official Smoobu booking engine, for example to use the online payment configured in Smoobu. In Smoobu, open the booking engine settings, tab "Embed in website", and copy the address found in the "url" value of the code (it starts with https://login.smoobu.com/…/booking-tool/iframe/).', 'ostal-for-smoobu' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ostal-engine-url"><?php esc_html_e( 'Booking engine URL', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="url" id="ostal-engine-url" name="engine_url" class="large-text code" value="<?php echo esc_attr( $s['engine_url'] ); ?>" placeholder="https://login.smoobu.com/fr/booking-tool/iframe/123456"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Privacy', 'ostal-for-smoobu' ); ?></th>
				<td><label><input type="checkbox" name="engine_consent" value="1" <?php checked( $s['engine_consent'] ); ?>> <?php esc_html_e( 'Load the Smoobu engine only after the visitor clicks (no connection to Smoobu before consent)', 'ostal-for-smoobu' ); ?></label></td>
			</tr>
		</table>
		<p><?php esc_html_e( 'Usage: [ostal_engine] or the "Smoobu booking engine (Ostal)" block.', 'ostal-for-smoobu' ); ?></p>
		<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Advanced tab.
	 *
	 * @return void
	 */
	private static function tab_advanced() {
		$s = Settings::all();
		self::form_open( 'advanced' );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ostal-ttl"><?php esc_html_e( 'Availability cache (seconds)', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="number" id="ostal-ttl" name="cache_ttl" min="60" max="86400" class="small-text" value="<?php echo esc_attr( $s['cache_ttl'] ); ?>">
				<p class="description"><?php esc_html_e( 'With the webhook registered, changes in Smoobu clear the cache immediately; the cache mainly protects your Smoobu rate limit.', 'ostal-for-smoobu' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="ostal-retention"><?php esc_html_e( 'Anonymize bookings after (days)', 'ostal-for-smoobu' ); ?></label></th>
				<td><input type="number" id="ostal-retention" name="retention_days" min="0" max="3650" class="small-text" value="<?php echo esc_attr( $s['retention_days'] ); ?>">
				<p class="description"><?php esc_html_e( 'Personal data stored by Ostal in WordPress is erased after this period (0 = keep). Smoobu keeps its own copy.', 'ostal-for-smoobu' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Debug log', 'ostal-for-smoobu' ); ?></th>
				<td><label><input type="checkbox" name="debug_log" value="1" <?php checked( $s['debug_log'] ); ?>> <?php esc_html_e( 'Keep a log of the last 50 Smoobu API calls (no personal data)', 'ostal-for-smoobu' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Uninstall', 'ostal-for-smoobu' ); ?></th>
				<td><label><input type="checkbox" name="delete_on_remove" value="1" <?php checked( $s['delete_on_remove'] ); ?>> <?php esc_html_e( 'Delete all Ostal data (settings, credentials, booking records) when the plugin is deleted', 'ostal-for-smoobu' ); ?></label></td>
			</tr>
		</table>
		<?php submit_button(); ?>
		</form>
		<div class="ostal-actions">
			<?php self::action_button( 'purge', __( 'Clear the availability cache', 'ostal-for-smoobu' ), 'advanced' ); ?>
			<?php self::action_button( 'clear_log', __( 'Clear the log', 'ostal-for-smoobu' ), 'advanced' ); ?>
		</div>
		<?php
		$entries = Logger::entries();
		if ( $entries ) :
			?>
			<table class="widefat striped ostal-log">
				<thead><tr><th><?php esc_html_e( 'Time', 'ostal-for-smoobu' ); ?></th><th><?php esc_html_e( 'Request', 'ostal-for-smoobu' ); ?></th><th><?php esc_html_e( 'Status', 'ostal-for-smoobu' ); ?></th><th><?php esc_html_e( 'Duration', 'ostal-for-smoobu' ); ?></th><th><?php esc_html_e( 'Message', 'ostal-for-smoobu' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $entries as $e ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $e['t'] ) ); ?></td>
							<td><code><?php echo esc_html( $e['m'] . ' ' . $e['p'] ); ?></code></td>
							<td><?php echo esc_html( $e['s'] ); ?></td>
							<td><?php echo esc_html( $e['d'] . ' ms' ); ?></td>
							<td><?php echo esc_html( $e['e'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		endif;
	}

	/**
	 * Pro upsell tab (shown only when Pro is not active).
	 *
	 * @return void
	 */
	private static function tab_pro() {
		?>
		<div class="ostal-card ostal-pro">
			<h2><?php esc_html_e( 'Ostal Pro', 'ostal-for-smoobu' ); ?></h2>
			<p><?php esc_html_e( 'Everything in Ostal stays free. Ostal Pro is an add-on for hosts who want to be paid online without a third-party booking page:', 'ostal-for-smoobu' ); ?></p>
			<ul class="ostal-list">
				<li><?php esc_html_e( 'Online payment with Mollie or Stripe, paid directly to your own account (full amount or deposit), reservation created in Smoobu once paid.', 'ostal-for-smoobu' ); ?></li>
				<li><?php esc_html_e( 'Dates held during checkout so two guests cannot pay for the same night.', 'ostal-for-smoobu' ); ?></li>
				<li><?php esc_html_e( 'Smoobu extras (cleaning, breakfast, bikes…) and Smoobu discount codes in the form.', 'ostal-for-smoobu' ); ?></li>
				<li><?php esc_html_e( 'Multi-property search: dates and guests, then the list of available properties with their price.', 'ostal-for-smoobu' ); ?></li>
				<li><?php esc_html_e( 'Customizable HTML emails, priority support and automatic updates.', 'ostal-for-smoobu' ); ?></li>
			</ul>
			<p><a class="button button-primary" href="<?php echo esc_url( 'https://extensions.devthis.fr/en/ostal-pro/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Discover Ostal Pro', 'ostal-for-smoobu' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Saves a settings tab.
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ostal-for-smoobu' ), 403 );
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		check_admin_referer( 'ostal_save_' . $tab );

		switch ( $tab ) {
			case 'connection':
				if ( Settings::credentials_from_constants() ) {
					break;
				}
				// Keys and secrets are opaque tokens: only strip whitespace and control characters.
				$key    = isset( $_POST['api_key'] ) ? preg_replace( '/[\x00-\x20\x7F]/', '', sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
				$secret = isset( $_POST['api_secret'] ) ? preg_replace( '/[\x00-\x20\x7F]/', '', sanitize_text_field( wp_unslash( $_POST['api_secret'] ) ) ) : '';
				$secret = '' === $secret ? null : $secret;
				Settings::save_credentials( $key, $secret );
				Availability::purge();
				if ( Settings::has_credentials() ) {
					$account = self::refresh_account();
					if ( is_wp_error( $account ) ) {
						self::flash( $account->get_error_message(), 'error' );
					} else {
						$count = Properties::sync();
						/* translators: %d: number of properties. */
						self::flash( is_wp_error( $count ) ? $count->get_error_message() : sprintf( _n( 'Connected. %d property imported.', 'Connected. %d properties imported.', (int) $count, 'ostal-for-smoobu' ), (int) $count ), is_wp_error( $count ) ? 'warning' : 'success' );
					}
				} else {
					self::flash( __( 'Credentials saved, but the key or the secret is missing.', 'ostal-for-smoobu' ), 'warning' );
				}
				self::back( 'connection' );
				break;

			case 'properties':
				$overrides = array();
				foreach ( array_keys( Properties::all() ) as $id ) {
					if ( ! isset( $_POST['props'][ $id ] ) || ! is_array( $_POST['props'][ $id ] ) ) {
						continue;
					}
					$overrides[ $id ] = array(
						'label'      => isset( $_POST['props'][ $id ]['label'] ) ? sanitize_text_field( wp_unslash( $_POST['props'][ $id ]['label'] ) ) : '',
						'enabled'    => empty( $_POST['props'][ $id ]['enabled'] ) ? 0 : 1,
						'url'        => isset( $_POST['props'][ $id ]['url'] ) ? esc_url_raw( wp_unslash( $_POST['props'][ $id ]['url'] ) ) : '',
						'max_guests' => isset( $_POST['props'][ $id ]['max_guests'] ) ? absint( $_POST['props'][ $id ]['max_guests'] ) : 0,
					);
				}
				Properties::save_overrides( $overrides );
				Availability::purge();
				break;

			case 'booking':
				$modes = Settings::booking_modes();
				$mode    = isset( $_POST['booking_mode'] ) ? sanitize_key( wp_unslash( $_POST['booking_mode'] ) ) : 'request';
				$email   = isset( $_POST['host_email'] ) ? sanitize_email( wp_unslash( $_POST['host_email'] ) ) : '';
				$channel = isset( $_POST['channel_id'] ) ? absint( $_POST['channel_id'] ) : 70;
				Settings::update(
					array(
						'booking_mode'    => isset( $modes[ $mode ] ) ? $mode : 'request',
						'host_email'      => is_email( $email ) ? $email : get_option( 'admin_email' ),
						'guest_emails'    => empty( $_POST['guest_emails'] ) ? 0 : 1,
						'require_phone'   => empty( $_POST['require_phone'] ) ? 0 : 1,
						'collect_address' => empty( $_POST['collect_address'] ) ? 0 : 1,
						'terms_url'       => isset( $_POST['terms_url'] ) ? esc_url_raw( wp_unslash( $_POST['terms_url'] ) ) : '',
						'max_nights'      => isset( $_POST['max_nights'] ) ? min( 365, max( 1, absint( $_POST['max_nights'] ) ) ) : 60,
						'channel_id'      => in_array( $channel, array( 13, 70 ), true ) ? $channel : 70,
					)
				);
				break;

			case 'display':
				$values = array(
					'months'      => isset( $_POST['months'] ) ? min( 12, max( 1, absint( $_POST['months'] ) ) ) : 2,
					'show_prices' => empty( $_POST['show_prices'] ) ? 0 : 1,
					'radius'      => isset( $_POST['radius'] ) ? min( 24, absint( $_POST['radius'] ) ) : 8,
				);
				foreach ( array( 'color_accent', 'color_available', 'color_booked', 'color_text' ) as $key ) {
					$color          = isset( $_POST[ $key ] ) ? sanitize_hex_color( wp_unslash( $_POST[ $key ] ) ) : '';
					$values[ $key ] = $color ? $color : Settings::defaults()[ $key ];
				}
				Settings::update( $values );
				break;

			case 'engine':
				$raw = isset( $_POST['engine_url'] ) ? esc_url_raw( wp_unslash( $_POST['engine_url'] ) ) : '';
				$url = \Ostal\Frontend::sanitize_engine_url( $raw );
				if ( '' !== $raw && '' === $url ) {
					self::flash( __( 'This does not look like a Smoobu booking engine URL (https://login.smoobu.com/…/booking-tool/iframe/…).', 'ostal-for-smoobu' ), 'error' );
					self::back( 'engine' );
				}
				Settings::update(
					array(
						'engine_url'     => $url,
						'engine_consent' => empty( $_POST['engine_consent'] ) ? 0 : 1,
					)
				);
				break;

			case 'advanced':
				Settings::update(
					array(
						'cache_ttl'        => isset( $_POST['cache_ttl'] ) ? min( 86400, max( 60, absint( $_POST['cache_ttl'] ) ) ) : 900,
						'retention_days'   => isset( $_POST['retention_days'] ) ? min( 3650, absint( $_POST['retention_days'] ) ) : 730,
						'debug_log'        => empty( $_POST['debug_log'] ) ? 0 : 1,
						'delete_on_remove' => empty( $_POST['delete_on_remove'] ) ? 0 : 1,
					)
				);
				break;

			default:
				/**
				 * Saves a custom tab (add-ons). The nonce and the capability are already checked; the callback reads
				 * and sanitizes its own fields.
				 */
				do_action( 'ostal_save_settings_' . $tab );
		}

		self::flash( __( 'Settings saved.', 'ostal-for-smoobu' ) );
		self::back( $tab );
	}

	/**
	 * Handles action buttons.
	 *
	 * @return void
	 */
	public static function handle_action() {
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ostal-for-smoobu' ), 403 );
		}
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'connection';
		check_admin_referer( 'ostal_action_' . $do );

		switch ( $do ) {
			case 'test':
				$account = self::refresh_account();
				if ( is_wp_error( $account ) ) {
					self::flash( $account->get_error_message(), 'error' );
				} else {
					/* translators: %s: Smoobu account name. */
					self::flash( sprintf( __( 'Connection OK: Smoobu account "%s".', 'ostal-for-smoobu' ), $account['name'] ) );
				}
				break;
			case 'sync':
				$count = Properties::sync();
				if ( is_wp_error( $count ) ) {
					self::flash( $count->get_error_message(), 'error' );
				} else {
					/* translators: %d: number of properties. */
					self::flash( sprintf( _n( '%d property synchronized.', '%d properties synchronized.', $count, 'ostal-for-smoobu' ), $count ) );
				}
				break;
			case 'webhook_register':
				$r = Webhook::register();
				self::flash( is_wp_error( $r ) ? $r->get_error_message() : __( 'Webhook registered in Smoobu.', 'ostal-for-smoobu' ), is_wp_error( $r ) ? 'error' : 'success' );
				break;
			case 'webhook_unregister':
				$r = Webhook::unregister();
				self::flash( is_wp_error( $r ) ? $r->get_error_message() : __( 'Webhook removed from Smoobu.', 'ostal-for-smoobu' ), is_wp_error( $r ) ? 'error' : 'success' );
				break;
			case 'webhook_rotate':
				$was = Webhook::is_registered();
				if ( $was && Settings::has_credentials() ) {
					Webhook::unregister();
				}
				Webhook::ensure_token( true );
				$r = ( $was && Settings::has_credentials() ) ? Webhook::register() : true;
				self::flash( is_wp_error( $r ) ? $r->get_error_message() : __( 'A new webhook URL was generated.', 'ostal-for-smoobu' ), is_wp_error( $r ) ? 'error' : 'success' );
				break;
			case 'purge':
				Availability::purge();
				self::flash( __( 'Availability cache cleared.', 'ostal-for-smoobu' ) );
				break;
			case 'clear_log':
				Logger::clear();
				self::flash( __( 'Log cleared.', 'ostal-for-smoobu' ) );
				break;
			default:
				do_action( 'ostal_admin_action_' . $do, $tab );
		}
		self::back( $tab );
	}
}
