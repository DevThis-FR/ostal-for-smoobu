<?php
/**
 * Official Smoobu booking engine (iframe), optionally loaded on click.
 *
 * Override by copying to yourtheme/ostal/engine.php.
 *
 * @package Ostal
 *
 * @var array $args { url, consent, class }
 */

defined( 'ABSPATH' ) || exit;

$ostal_uid = 'ostal-engine-' . wp_unique_id();
?>
<div class="ostal ostal-engine <?php echo esc_attr( $args['class'] ); ?>" data-ostal-engine="<?php echo esc_attr( $args['url'] ); ?>" data-ostal-consent="<?php echo $args['consent'] ? '1' : '0'; ?>">
	<div id="<?php echo esc_attr( $ostal_uid ); ?>" class="ostal-engine-target"></div>
	<?php if ( $args['consent'] ) : ?>
		<div class="ostal-engine-consent">
			<p><?php esc_html_e( 'The booking engine is provided by Smoobu. Loading it connects your browser to Smoobu.', 'ostal-for-smoobu' ); ?></p>
			<button type="button" class="ostal-submit" data-ostal-engine-load><?php esc_html_e( 'Show the booking engine', 'ostal-for-smoobu' ); ?></button>
		</div>
	<?php endif; ?>
</div>
