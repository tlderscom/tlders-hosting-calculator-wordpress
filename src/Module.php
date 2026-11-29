<?php
namespace TLDers\HostingCalc;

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
		return '0.1.0';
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
		$r['providers']       = $this->providers( $r['host_type'] );
		return $r;
	}

	public function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'type' => 'wordpress', 'visitors' => 10000 ), $atts, 'tlders_hosting_calculator' );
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
		$types = '';
		foreach ( Calculator::site_types() as $key => $t ) {
			$types .= '<option value="' . esc_attr( $key ) . '" data-mb="' . esc_attr( (string) $t[1] ) . '"' . selected( $atts['type'], $key, false ) . '>' . esc_html( $t[0] ) . '</option>';
		}
		$field = static fn( $name, $label, $attrs, $help = '' ) => '<label class="tlders-calc__field"><span>' . esc_html( $label ) . '</span><input name="' . esc_attr( $name ) . '" ' . $attrs . '>' . ( $help ? '<small>' . esc_html( $help ) . '</small>' : '' ) . '</label>';

		$html  = '<div class="tlders-tool tlders-calc"><form class="tlders-calc__form">';
		$html .= '<label class="tlders-calc__field tlders-calc__field--wide"><span>' . esc_html__( 'Type of site', 'tlders-hosting-calculator' ) . '</span><select name="type">' . $types . '</select></label>';
		$html .= $field( 'visitors', __( 'Visitors per month', 'tlders-hosting-calculator' ), 'type="number" min="0" step="100" value="' . esc_attr( (string) (int) $atts['visitors'] ) . '"' );
		$html .= $field( 'pages', __( 'Pages per visit', 'tlders-hosting-calculator' ), 'type="number" min="1" max="50" step="0.5" value="2.5"' );
		$html .= $field( 'page_mb', __( 'Average page size (MB)', 'tlders-hosting-calculator' ), 'type="number" min="0.1" max="20" step="0.1" value="' . esc_attr( (string) Calculator::site_types()[ array_key_exists( $atts['type'], Calculator::site_types() ) ? $atts['type'] : 'wordpress' ][1] ) . '"', __( 'Including images, scripts and fonts.', 'tlders-hosting-calculator' ) );
		$html .= $field( 'content', __( 'Current files + database (GB)', 'tlders-hosting-calculator' ), 'type="number" min="0" step="0.5" value="1"' );
		$html .= $field( 'growth', __( 'Expected growth per year (%)', 'tlders-hosting-calculator' ), 'type="number" min="0" max="1000" step="5" value="20"' );
		$html .= $field( 'email', __( 'Email accounts on the host', 'tlders-hosting-calculator' ), 'type="number" min="0" max="1000" step="1" value="0"' );
		$html .= '</form><div class="tlders-calc__out" aria-live="polite"></div></div>';
		return $html;
	}
}
