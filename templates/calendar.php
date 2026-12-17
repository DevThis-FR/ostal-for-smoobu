<?php
/**
 * Availability calendar only.
 *
 * Override by copying to yourtheme/ostal/calendar.php.
 *
 * @package Ostal
 *
 * @var array $args { atts, config }
 */

defined( 'ABSPATH' ) || exit;

$ostal_atts   = $args['atts'];
$ostal_config = $args['config'];
?>
<div class="ostal ostal-calendar-only <?php echo esc_attr( $ostal_atts['class'] ); ?>" data-ostal="<?php echo esc_attr( wp_json_encode( $ostal_config ) ); ?>">
	<?php if ( '' !== $ostal_atts['title'] ) : ?>
		<h3 class="ostal-title"><?php echo esc_html( $ostal_atts['title'] ); ?></h3>
	<?php endif; ?>
	<div class="ostal-calendar" data-ostal-calendar>
		<p class="ostal-loading"><?php esc_html_e( 'Loading availability…', 'ostal-for-smoobu' ); ?></p>
	</div>
	<noscript><p><?php esc_html_e( 'Please enable JavaScript to see the availability calendar.', 'ostal-for-smoobu' ); ?></p></noscript>
</div>
