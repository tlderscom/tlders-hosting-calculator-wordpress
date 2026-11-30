<?php
namespace TLDers\HostingCalc;

use TLDers\Core\Features;
use TLDers\Core\Format;
use TLDers\Core\Module as Base;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Module extends Base {

	public function slug(): string {
		return 'calculator';
	}

	public function name(): string {
		return 'TLDers Hosting Calculator';
	}

	public function version(): string {
		return '0.2.1';
	}

	public function description(): string {
		return __( 'Estimate hosting requirements and costs.', 'tlders-hosting-calculator' );
	}

	public function shortcodes(): array {
		return array( 'tlders_hosting_calculator' );
	}

	protected function menu_title(): string {
		return __( 'Hosting Calculator', 'tlders-hosting-calculator' );
	}

	public function free_features(): array {
		return array(
			__( 'Bandwidth, storage and peak-load estimate', 'tlders-hosting-calculator' ),
			__( 'Hosting type recommendation with typical prices', 'tlders-hosting-calculator' ),
			__( 'Matching hosts from TLDers Hosting Affiliates', 'tlders-hosting-calculator' ),
		);
	}

	public function pro_features(): array {
		return array(
			'calc.rules' => array( 'label' => __( 'Your own rules', 'tlders-hosting-calculator' ), 'description' => __( 'Change the thresholds, price ranges and rules of thumb behind the recommendation.', 'tlders-hosting-calculator' ) ),
			'calc.leads' => array( 'label' => __( '"Email me my results"', 'tlders-hosting-calculator' ), 'description' => __( 'Visitors can email themselves their estimate; you keep the email addresses (with consent) as leads.', 'tlders-hosting-calculator' ) ),
			'calc.presets' => array( 'label' => __( 'Saved presets', 'tlders-hosting-calculator' ), 'description' => __( 'Several calculators with their own defaults and fields, e.g. a shop calculator: [tlders_hosting_calculator preset="shop"].', 'tlders-hosting-calculator' ) ),
			'calc.report' => array( 'label' => __( 'Calculator report', 'tlders-hosting-calculator' ), 'description' => __( 'What visitors enter, what is recommended, and which hosts they click.', 'tlders-hosting-calculator' ) ),
		);
	}

	public function settings_fields(): array {
		return array(
			'providers'  => array( 'type' => 'number', 'label' => __( 'Matching providers to show', 'tlders-hosting-calculator' ), 'default' => 3, 'min' => 0, 'description' => __( 'From TLDers Hosting Affiliates, matched by hosting type. 0 = none.', 'tlders-hosting-calculator' ) ),
			'rate_limit' => array( 'type' => 'number', 'label' => __( 'Calculations per visitor per minute', 'tlders-hosting-calculator' ), 'default' => 60, 'min' => 1 ),
		);
	}

	public function init(): void {
		add_shortcode( 'tlders_hosting_calculator', array( $this, 'shortcode' ) );
	}

	public function register_routes(): void {
		$this->public_route( '/hosting-calculator', array( $this, 'rest_estimate' ) );
	}

	/** Providers of the recommended type, best rated first. */
	public function providers( string $host_type ): array {
		$n = (int) $this->setting( 'providers' );
		if ( $n < 1 || ! class_exists( '\TLDers\Hosting\Provider' ) ) {
			return array();
		}
		$out = array();
		foreach ( \TLDers\Hosting\Provider::query( array( 'type' => $host_type, 'limit' => $n ) ) as $p ) {
			$out[] = array(
				'name'   => $p['name'],
				'slug'   => $p['slug'],
				'url'    => $p['url'],
				'visit'  => $p['visit_url'],
				'price'  => Format::price( $p['price_from'], $p['currency'], $p['billing'] ),
				'rating' => '' === $p['rating'] ? null : (float) $p['rating'],
				'aff'    => '' !== (string) get_post_meta( $p['id'], '_tlders_host_affiliate_url', true ),
			);
		}
		return $out;
	}

	public function rest_estimate( WP_REST_Request $request ): array {
		$r              = Calculator::estimate( $request->get_query_params() );
		$r['bandwidth_label'] = Calculator::size( $r['bandwidth'] );
		$r['price_label']     = Format::price( $r['price'][0], 'USD' ) . '–' . Format::price( $r['price'][1], 'USD', 'mo' );
		$r['plans']           = array_map( static fn( $p ) => $p[0], Calculator::plan_types( $r['inputs']['preset'] ) );
		$r['providers']       = $this->providers( $r['host_type'] );
		return $r;
	}

	public function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'type' => 'wordpress', 'visitors' => 10000, 'preset' => '' ), $atts, 'tlders_hosting_calculator' );
		$this->enqueue_assets();
		wp_localize_script(
			'tlders-calculator',
			'TLDersCalc',
			array(
				'i18n' => array(
					'bandwidth' => __( 'Monthly bandwidth', 'tlders-hosting-calculator' ),
					'storage'   => __( 'Storage', 'tlders-hosting-calculator' ),
					'peak'      => __( 'Peak visitors at once', 'tlders-hosting-calculator' ),
					'views'     => __( 'Page views per month', 'tlders-hosting-calculator' ),
					'ram'       => __( 'RAM', 'tlders-hosting-calculator' ),
					'cpu'       => __( 'CPU cores', 'tlders-hosting-calculator' ),
					'price'     => __( 'Typical price', 'tlders-hosting-calculator' ),
					'we'        => __( 'We recommend', 'tlders-hosting-calculator' ),
					'matches'   => __( 'Hosts that fit', 'tlders-hosting-calculator' ),
					'from'      => __( 'from', 'tlders-hosting-calculator' ),
					'visit'     => __( 'Visit', 'tlders-hosting-calculator' ),
				),
			)
		);
		$preset = sanitize_key( (string) $atts['preset'] );
		$types  = Calculator::site_types( $preset );
		$type   = array_key_exists( $atts['type'], $types ) ? $atts['type'] : ( isset( $types['wordpress'] ) ? 'wordpress' : (string) array_key_first( $types ) );
		/**
		 * Form setup: default values, fields to hide (sent with their default) and a title.
		 * TLDers Pro fills this from saved presets ([tlders_hosting_calculator preset="shop"]).
		 */
		$cfg = apply_filters(
			'tlders_calc_form',
			array(
				'title'    => '',
				'defaults' => array( 'type' => $type, 'visitors' => (int) $atts['visitors'], 'pages' => 2.5, 'page_mb' => $types[ $type ][1], 'content' => 1, 'growth' => 20, 'email' => 0 ),
				'hide'     => array(),
			),
			$preset,
			$atts
		);
		$def  = $cfg['defaults'];
		$hide = (array) $cfg['hide'];
		$opts = '';
		foreach ( $types as $key => $t ) {
			$opts .= '<option value="' . esc_attr( $key ) . '" data-mb="' . esc_attr( (string) $t[1] ) . '"' . selected( $def['type'], $key, false ) . '>' . esc_html( $t[0] ) . '</option>';
		}
		$field = static function ( $name, $label, $attrs, $help = '' ) use ( $hide, $def ) {
			if ( in_array( $name, $hide, true ) ) {
				return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $def[ $name ] ) . '">';
			}
			return '<label class="tlders-calc__field"><span>' . esc_html( $label ) . '</span><input name="' . esc_attr( $name ) . '" ' . $attrs . ' value="' . esc_attr( (string) $def[ $name ] ) . '">' . ( $help ? '<small>' . esc_html( $help ) . '</small>' : '' ) . '</label>';
		};

		$html  = '<div class="tlders-tool tlders-calc" data-preset="' . esc_attr( $preset ) . '">' . ( '' !== (string) $cfg['title'] ? '<h2 class="tlders-calc__title">' . esc_html( $cfg['title'] ) . '</h2>' : '' ) . '<form class="tlders-calc__form"><input type="hidden" name="preset" value="' . esc_attr( $preset ) . '">';
		$html .= in_array( 'type', $hide, true )
			? '<input type="hidden" name="type" value="' . esc_attr( $def['type'] ) . '">'
			: '<label class="tlders-calc__field tlders-calc__field--wide"><span>' . esc_html__( 'Type of site', 'tlders-hosting-calculator' ) . '</span><select name="type">' . $opts . '</select></label>';
		$html .= $field( 'visitors', __( 'Visitors per month', 'tlders-hosting-calculator' ), 'type="number" min="0" step="100"' );
		$html .= $field( 'pages', __( 'Pages per visit', 'tlders-hosting-calculator' ), 'type="number" min="1" max="50" step="0.5"' );
		$html .= $field( 'page_mb', __( 'Average page size (MB)', 'tlders-hosting-calculator' ), 'type="number" min="0.1" max="20" step="0.1"', __( 'Including images, scripts and fonts.', 'tlders-hosting-calculator' ) );
		$html .= $field( 'content', __( 'Current files + database (GB)', 'tlders-hosting-calculator' ), 'type="number" min="0" step="0.5"' );
		$html .= $field( 'growth', __( 'Expected growth per year (%)', 'tlders-hosting-calculator' ), 'type="number" min="0" max="1000" step="5"' );
		$html .= $field( 'email', __( 'Email accounts on the host', 'tlders-hosting-calculator' ), 'type="number" min="0" max="1000" step="1"' );
		$html .= '</form><div class="tlders-calc__out" aria-live="polite"></div></div>';
		do_action( 'tlders_calc_rendered', $preset );
		return $html;
	}

	protected function render_settings_extra(): void {
		/** TLDers Pro adds its tools for this plugin here. */
		do_action( 'tlders_calculator_settings_extra', $this );
		foreach ( array_keys( $this->pro_features() ) as $id ) {
			if ( ! Features::can_use( $id ) ) {
				echo Features::locked( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in locked().
			}
		}
	}
}
