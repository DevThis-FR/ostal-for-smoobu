<?php
/**
 * Elementor widget wrapping the Ostal shortcodes.
 *
 * @package Ostal
 */

namespace Ostal\Elementor;

use Ostal\Frontend;
use Ostal\Properties;

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class Widget extends \Elementor\Widget_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'ostal_booking';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Ostal booking (Smoobu)', 'ostal-for-smoobu' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * Categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'smoobu', 'booking', 'calendar', 'availability', 'ostal', 'reservation' );
	}

	/**
	 * Script dependencies.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'ostal' );
	}

	/**
	 * Style dependencies.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'ostal' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$options = array( 0 => __( 'First enabled property', 'ostal-for-smoobu' ) );
		foreach ( Properties::enabled() as $id => $p ) {
			$options[ $id ] = Properties::label( $id ) . ' (#' . $id . ')';
		}

		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Booking', 'ostal-for-smoobu' ) )
		);
		$this->add_control(
			'type',
			array(
				'label'   => __( 'Display', 'ostal-for-smoobu' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'booking',
				'options' => array(
					'booking'  => __( 'Calendar + booking form', 'ostal-for-smoobu' ),
					'calendar' => __( 'Availability calendar only', 'ostal-for-smoobu' ),
					'engine'   => __( 'Smoobu booking engine (iframe)', 'ostal-for-smoobu' ),
				),
			)
		);
		$this->add_control(
			'apartment',
			array(
				'label'     => __( 'Property', 'ostal-for-smoobu' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 0,
				'options'   => $options,
				'condition' => array( 'type!' => 'engine' ),
			)
		);
		$this->add_control(
			'months',
			array(
				'label'     => __( 'Months displayed', 'ostal-for-smoobu' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 6,
				'default'   => 2,
				'condition' => array( 'type!' => 'engine' ),
			)
		);
		$this->add_control(
			'prices',
			array(
				'label'        => __( 'Show nightly prices', 'ostal-for-smoobu' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'type!' => 'engine' ),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'     => __( 'Title (optional)', 'ostal-for-smoobu' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'condition' => array( 'type!' => 'engine' ),
			)
		);
		$this->add_control(
			'url',
			array(
				'label'     => __( 'Booking engine URL (leave empty to use the settings)', 'ostal-for-smoobu' ),
				'type'      => \Elementor\Controls_Manager::URL,
				'condition' => array( 'type' => 'engine' ),
				'options'   => false,
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Colors', 'ostal-for-smoobu' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$colors = array(
			'accent'    => __( 'Accent', 'ostal-for-smoobu' ),
			'available' => __( 'Available days / background', 'ostal-for-smoobu' ),
			'booked'    => __( 'Booked days', 'ostal-for-smoobu' ),
			'text'      => __( 'Text', 'ostal-for-smoobu' ),
		);
		foreach ( $colors as $key => $label ) {
			$this->add_control(
				'color_' . $key,
				array(
					'label'     => $label,
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .ostal' => '--ostal-' . $key . ': {{VALUE}};' ),
				)
			);
		}
		$this->end_controls_section();
	}

	/**
	 * Output.
	 *
	 * @return void
	 */
	protected function render() {
		$s    = $this->get_settings_for_display();
		$type = isset( $s['type'] ) ? $s['type'] : 'booking';
		if ( 'engine' === $type ) {
			$atts = array();
			if ( ! empty( $s['url']['url'] ) ) {
				$atts['url'] = $s['url']['url'];
			}
			echo Frontend::shortcode_engine( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the template.
			return;
		}
		$atts = array(
			'apartment' => isset( $s['apartment'] ) ? (int) $s['apartment'] : 0,
			'months'    => isset( $s['months'] ) ? (int) $s['months'] : 2,
			'prices'    => ( isset( $s['prices'] ) && 'yes' === $s['prices'] ) ? 'yes' : 'no',
			'title'     => isset( $s['title'] ) ? (string) $s['title'] : '',
		);
		$html = 'calendar' === $type ? Frontend::shortcode_calendar( $atts ) : Frontend::shortcode_booking( $atts );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the templates.
	}
}
