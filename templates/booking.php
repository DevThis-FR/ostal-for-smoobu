<?php
/**
 * Booking widget: calendar, guests, live quote and booking form.
 *
 * Override by copying to yourtheme/ostal/booking.php.
 *
 * @package Ostal
 *
 * @var array $args { atts, config }
 */

defined( 'ABSPATH' ) || exit;

$ostal_atts   = $args['atts'];
$ostal_config = $args['config'];
$ostal_uid    = 'ostal-' . wp_unique_id();
$ostal_max    = $ostal_config['maxGuests'] > 0 ? (int) $ostal_config['maxGuests'] : 12;
$ostal_terms  = (string) ostal_get_setting( 'terms_url', '' );
$ostal_policy = get_privacy_policy_url();
$ostal_mode   = (string) $ostal_config['mode'];

if ( 'request' === $ostal_mode ) {
	$ostal_submit = __( 'Send my booking request', 'ostal-for-smoobu' );
} elseif ( 'instant' === $ostal_mode ) {
	$ostal_submit = __( 'Book now', 'ostal-for-smoobu' );
} else {
	$ostal_submit = __( 'Book and pay', 'ostal-for-smoobu' );
}
$ostal_submit = apply_filters( 'ostal_submit_label', $ostal_submit, $ostal_mode );
?>
<div id="<?php echo esc_attr( $ostal_uid ); ?>" class="ostal ostal-booking <?php echo esc_attr( $ostal_atts['class'] ); ?>" data-ostal="<?php echo esc_attr( wp_json_encode( $ostal_config ) ); ?>">
	<?php if ( '' !== $ostal_atts['title'] ) : ?>
		<h3 class="ostal-title"><?php echo esc_html( $ostal_atts['title'] ); ?></h3>
	<?php endif; ?>

	<div class="ostal-status" role="status" aria-live="polite" hidden></div>

	<div class="ostal-layout">
		<div class="ostal-calendar" data-ostal-calendar>
			<p class="ostal-loading"><?php esc_html_e( 'Loading availability…', 'ostal-for-smoobu' ); ?></p>
		</div>

		<div class="ostal-panel">
			<div class="ostal-dates">
				<div class="ostal-date">
					<label for="<?php echo esc_attr( $ostal_uid ); ?>-arrival"><?php esc_html_e( 'Arrival', 'ostal-for-smoobu' ); ?></label>
					<input type="date" id="<?php echo esc_attr( $ostal_uid ); ?>-arrival" name="arrival" data-ostal-arrival>
				</div>
				<div class="ostal-date">
					<label for="<?php echo esc_attr( $ostal_uid ); ?>-departure"><?php esc_html_e( 'Departure', 'ostal-for-smoobu' ); ?></label>
					<input type="date" id="<?php echo esc_attr( $ostal_uid ); ?>-departure" name="departure" data-ostal-departure>
				</div>
			</div>

			<div class="ostal-guests">
				<div class="ostal-field">
					<label for="<?php echo esc_attr( $ostal_uid ); ?>-adults"><?php esc_html_e( 'Adults', 'ostal-for-smoobu' ); ?></label>
					<select id="<?php echo esc_attr( $ostal_uid ); ?>-adults" name="adults" data-ostal-adults>
						<?php for ( $ostal_i = 1; $ostal_i <= $ostal_max; $ostal_i++ ) : ?>
							<option value="<?php echo esc_attr( $ostal_i ); ?>" <?php selected( 2 === $ostal_i || ( 1 === $ostal_max && 1 === $ostal_i ) ); ?>><?php echo esc_html( $ostal_i ); ?></option>
						<?php endfor; ?>
					</select>
				</div>
				<div class="ostal-field">
					<label for="<?php echo esc_attr( $ostal_uid ); ?>-children"><?php esc_html_e( 'Children', 'ostal-for-smoobu' ); ?></label>
					<select id="<?php echo esc_attr( $ostal_uid ); ?>-children" name="children" data-ostal-children>
						<?php for ( $ostal_i = 0; $ostal_i < $ostal_max; $ostal_i++ ) : ?>
							<option value="<?php echo esc_attr( $ostal_i ); ?>"><?php echo esc_html( $ostal_i ); ?></option>
						<?php endfor; ?>
					</select>
				</div>
			</div>

			<?php do_action( 'ostal_booking_before_quote', $ostal_config ); ?>

			<div class="ostal-quote" data-ostal-quote aria-live="polite">
				<p class="ostal-hint"><?php esc_html_e( 'Select your dates in the calendar to see the price.', 'ostal-for-smoobu' ); ?></p>
			</div>

			<form class="ostal-form" data-ostal-form novalidate hidden>
				<fieldset>
					<legend><?php esc_html_e( 'Your details', 'ostal-for-smoobu' ); ?></legend>
					<div class="ostal-row">
						<div class="ostal-field">
							<label for="<?php echo esc_attr( $ostal_uid ); ?>-first"><?php esc_html_e( 'First name', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
							<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-first" name="first_name" autocomplete="given-name" required>
						</div>
						<div class="ostal-field">
							<label for="<?php echo esc_attr( $ostal_uid ); ?>-last"><?php esc_html_e( 'Last name', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
							<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-last" name="last_name" autocomplete="family-name" required>
						</div>
					</div>
					<div class="ostal-row">
						<div class="ostal-field">
							<label for="<?php echo esc_attr( $ostal_uid ); ?>-email"><?php esc_html_e( 'Email', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
							<input type="email" id="<?php echo esc_attr( $ostal_uid ); ?>-email" name="email" autocomplete="email" required>
						</div>
						<div class="ostal-field">
							<label for="<?php echo esc_attr( $ostal_uid ); ?>-phone">
								<?php esc_html_e( 'Phone', 'ostal-for-smoobu' ); ?>
								<?php if ( ostal_get_setting( 'require_phone' ) ) : ?>
									<span aria-hidden="true">*</span>
								<?php endif; ?>
							</label>
							<input type="tel" id="<?php echo esc_attr( $ostal_uid ); ?>-phone" name="phone" autocomplete="tel" <?php echo ostal_get_setting( 'require_phone' ) ? 'required' : ''; ?>>
						</div>
					</div>

					<?php if ( ostal_get_setting( 'collect_address' ) ) : ?>
						<div class="ostal-field">
							<label for="<?php echo esc_attr( $ostal_uid ); ?>-street"><?php esc_html_e( 'Street address', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
							<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-street" name="street" autocomplete="street-address" required>
						</div>
						<div class="ostal-row ostal-row-3">
							<div class="ostal-field">
								<label for="<?php echo esc_attr( $ostal_uid ); ?>-zip"><?php esc_html_e( 'Postal code', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
								<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-zip" name="postal_code" autocomplete="postal-code" required>
							</div>
							<div class="ostal-field">
								<label for="<?php echo esc_attr( $ostal_uid ); ?>-city"><?php esc_html_e( 'City', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
								<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-city" name="city" autocomplete="address-level2" required>
							</div>
							<div class="ostal-field">
								<label for="<?php echo esc_attr( $ostal_uid ); ?>-country"><?php esc_html_e( 'Country (2-letter code)', 'ostal-for-smoobu' ); ?> <span aria-hidden="true">*</span></label>
								<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-country" name="country" autocomplete="country" maxlength="2" required>
							</div>
						</div>
					<?php endif; ?>

					<div class="ostal-field">
						<label for="<?php echo esc_attr( $ostal_uid ); ?>-message"><?php esc_html_e( 'Message (optional)', 'ostal-for-smoobu' ); ?></label>
						<textarea id="<?php echo esc_attr( $ostal_uid ); ?>-message" name="message" rows="3" maxlength="3000"></textarea>
					</div>

					<?php do_action( 'ostal_booking_form_fields', $ostal_config ); ?>

					<div class="ostal-hp" aria-hidden="true">
						<label for="<?php echo esc_attr( $ostal_uid ); ?>-website"><?php esc_html_e( 'Leave this field empty', 'ostal-for-smoobu' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $ostal_uid ); ?>-website" name="website" tabindex="-1" autocomplete="off">
					</div>

					<div class="ostal-consent">
						<input type="checkbox" id="<?php echo esc_attr( $ostal_uid ); ?>-consent" name="consent" value="1" required>
						<label for="<?php echo esc_attr( $ostal_uid ); ?>-consent">
							<?php
							$ostal_terms_link  = '' !== $ostal_terms ? '<a href="' . esc_url( $ostal_terms ) . '" target="_blank" rel="noopener">' . esc_html__( 'rental terms', 'ostal-for-smoobu' ) . '</a>' : '';
							$ostal_policy_link = '' !== $ostal_policy ? '<a href="' . esc_url( $ostal_policy ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'ostal-for-smoobu' ) . '</a>' : '';
							if ( $ostal_terms_link && $ostal_policy_link ) {
								/* translators: 1: link to the rental terms, 2: link to the privacy policy. */
								echo wp_kses_post( sprintf( __( 'I accept the %1$s and the %2$s.', 'ostal-for-smoobu' ), $ostal_terms_link, $ostal_policy_link ) );
							} elseif ( $ostal_terms_link ) {
								/* translators: %s: link to the rental terms. */
								echo wp_kses_post( sprintf( __( 'I accept the %s and agree that my details are used to handle my booking.', 'ostal-for-smoobu' ), $ostal_terms_link ) );
							} elseif ( $ostal_policy_link ) {
								/* translators: %s: link to the privacy policy. */
								echo wp_kses_post( sprintf( __( 'I agree that my details are used to handle my booking, as described in the %s.', 'ostal-for-smoobu' ), $ostal_policy_link ) );
							} else {
								esc_html_e( 'I agree that my details are used to handle my booking.', 'ostal-for-smoobu' );
							}
							?>
							<span aria-hidden="true">*</span>
						</label>
					</div>

					<div class="ostal-error" data-ostal-error role="alert" hidden></div>

					<button type="submit" class="ostal-submit"><?php echo esc_html( $ostal_submit ); ?></button>
					<p class="ostal-fine-print"><?php esc_html_e( '* Required fields.', 'ostal-for-smoobu' ); ?></p>
				</fieldset>
			</form>
		</div>
	</div>
	<noscript><p><?php esc_html_e( 'Please enable JavaScript to check availability and book online, or contact us directly.', 'ostal-for-smoobu' ); ?></p></noscript>
</div>
