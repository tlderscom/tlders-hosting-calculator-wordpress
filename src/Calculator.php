<?php
namespace TLDers\HostingCalc;

defined( 'ABSPATH' ) || exit;

/**
 * Hosting requirement and cost estimate. Deliberately simple, explainable rules of thumb.
 */
final class Calculator {

	public static function site_types( string $preset = '' ): array {
		return apply_filters(
			'tlders_calc_site_types',
			array(
				'static'    => array( __( 'Static site / landing page', 'tlders-hosting-calculator' ), 1.0, 0.1 ),
				'blog'      => array( __( 'Blog or brochure site', 'tlders-hosting-calculator' ), 1.8, 0.6 ),
				'wordpress' => array( __( 'WordPress site with plugins', 'tlders-hosting-calculator' ), 2.2, 1.0 ),
				'shop'      => array( __( 'Online shop (WooCommerce etc.)', 'tlders-hosting-calculator' ), 2.8, 2.0 ),
				'app'       => array( __( 'Web app / SaaS', 'tlders-hosting-calculator' ), 1.5, 1.5 ),
			), // [ label, default page size MB, server load weight ]
			$preset
		);
	}

	public static function plan_types( string $preset = '' ): array {
		return apply_filters(
			'tlders_calc_plan_types',
			array(
				'shared'    => array( __( 'Shared hosting', 'tlders-hosting-calculator' ), 'shared', 2, 12 ),
				'managed'   => array( __( 'Managed WordPress hosting', 'tlders-hosting-calculator' ), 'wordpress', 10, 35 ),
				'vps'       => array( __( 'VPS', 'tlders-hosting-calculator' ), 'vps', 15, 70 ),
				'cloud'     => array( __( 'Cloud hosting', 'tlders-hosting-calculator' ), 'cloud', 40, 200 ),
				'dedicated' => array( __( 'Dedicated server', 'tlders-hosting-calculator' ), 'dedicated', 100, 400 ),
			), // [ label, TLDers hosting type slug, typical min USD/mo, typical max USD/mo ]
			$preset
		);
	}

	/**
	 * The rules of thumb behind the estimate. Filter "tlders_calc_rules" to change them.
	 *
	 * - headroom: bandwidth safety margin; seconds: time on a page; peak: peak traffic vs average;
	 * - mailbox_gb, storage_headroom, min_storage: storage estimate;
	 * - limits: [ plan => [ max load, max bandwidth GB ] ], checked in order (the last plan takes the rest);
	 * - load_per_gb_ram, load_per_vcpu: sizing for VPS and bigger plans.
	 */
	public static function rules( string $preset = '' ): array {
		return apply_filters(
			'tlders_calc_rules',
			array(
				'headroom'         => 1.25,
				'seconds'          => 60,
				'peak'             => 5,
				'mailbox_gb'       => 2,
				'storage_headroom' => 1.5,
				'min_storage'      => 5,
				'limits'           => array( 'shared' => array( 8, 150 ), 'managed' => array( 25, 600 ), 'vps' => array( 120, 3000 ), 'cloud' => array( 500, INF ) ),
				'load_per_gb_ram'  => 15,
				'load_per_vcpu'    => 30,
			),
			$preset
		);
	}

	/** Clamp and default the inputs. */
	public static function inputs( array $in ): array {
		$preset = sanitize_key( (string) ( $in['preset'] ?? '' ) );
		$types  = self::site_types( $preset );
		$type   = isset( $types[ $in['type'] ?? '' ] ) ? $in['type'] : ( isset( $types['wordpress'] ) ? 'wordpress' : (string) array_key_first( $types ) );
		$num   = static fn( $v, $min, $max, $def ) => (float) ( is_numeric( $v ) ? max( $min, min( $max, (float) $v ) ) : $def );
		return array(
			'preset'   => $preset,
			'type'     => $type,
			'visitors' => (int) $num( $in['visitors'] ?? '', 0, 100000000, 10000 ),
			'pages'    => $num( $in['pages'] ?? '', 1, 50, 2.5 ),
			'page_mb'  => $num( $in['page_mb'] ?? '', 0.1, 20, $types[ $type ][1] ),
			'content'  => $num( $in['content'] ?? '', 0, 10000, 1 ),
			'growth'   => $num( $in['growth'] ?? '', 0, 1000, 20 ),
			'email'    => (int) $num( $in['email'] ?? '', 0, 1000, 0 ),
		);
	}

	public static function estimate( array $raw ): array {
		$in    = self::inputs( $raw );
		$types = self::site_types( $in['preset'] );
		$plans = self::plan_types( $in['preset'] );
		$rule  = self::rules( $in['preset'] );
		$grow  = 1 + $in['growth'] / 100;

		$pageviews = $in['visitors'] * $in['pages'];
		// Monthly transfer with 25% headroom, grown over a year.
		$bandwidth = $pageviews * $in['page_mb'] / 1024 * $rule['headroom'] * $grow;
		// Average simultaneous visitors at peak: 60 s per page view, peak traffic 5× the average.
		$peak = (int) ceil( $pageviews / ( 30 * 24 * 3600 ) * $rule['seconds'] * $rule['peak'] * $grow );
		$load = $peak * $types[ $in['type'] ][2];
		// Storage: content + 2 GB per mailbox, grown, with 50% headroom; at least 5 GB.
		$storage = max( $rule['min_storage'], ( $in['content'] + $in['email'] * $rule['mailbox_gb'] ) * $grow * $rule['storage_headroom'] );

		$reasons = array();
		$lim = $rule['limits'];
		if ( isset( $lim['shared'] ) && $load < $lim['shared'][0] && $bandwidth < $lim['shared'][1] ) {
			$plan = in_array( $in['type'], array( 'wordpress', 'shop' ), true ) && $load >= 3 ? 'managed' : 'shared';
		} elseif ( isset( $lim['managed'] ) && $load < $lim['managed'][0] && $bandwidth < $lim['managed'][1] ) {
			$plan = in_array( $in['type'], array( 'wordpress', 'blog', 'shop' ), true ) ? 'managed' : 'vps';
		} elseif ( isset( $lim['vps'] ) && $load < $lim['vps'][0] && $bandwidth < $lim['vps'][1] ) {
			$plan = 'vps';
		} elseif ( isset( $lim['cloud'] ) && $load < $lim['cloud'][0] ) {
			$plan = 'cloud';
		} else {
			$plan = 'dedicated';
		}
		if ( 'shop' === $in['type'] && 'shared' === $plan ) {
			$plan      = 'managed';
			$reasons[] = __( 'Online shops need reliable speed at checkout, so we suggest at least managed hosting.', 'tlders-hosting-calculator' );
		}
		if ( 'app' === $in['type'] && in_array( $plan, array( 'shared', 'managed' ), true ) ) {
			$plan      = 'vps';
			$reasons[] = __( 'Web apps usually need their own server environment (VPS or cloud).', 'tlders-hosting-calculator' );
		}
		/* translators: 1: peak visitors, 2: bandwidth */
		array_unshift( $reasons, sprintf( __( 'About %1$d visitors at the same time at peak and %2$s of traffic per month.', 'tlders-hosting-calculator' ), max( 1, $peak ), self::size( $bandwidth ) ) );
		if ( $bandwidth > 1000 ) {
			$reasons[] = __( 'With this much traffic, a CDN will cut bandwidth costs and speed up your site worldwide.', 'tlders-hosting-calculator' );
		}

		$ram  = 'shared' === $plan ? null : max( 1, (int) ceil( 1 + $load / max( 1, $rule['load_per_gb_ram'] ) ) );
		$vcpu = 'shared' === $plan ? null : max( 1, (int) ceil( $load / max( 1, $rule['load_per_vcpu'] ) ) );
		$p    = $plans[ $plan ] ?? self::plan_types()[ $plan ];

		return apply_filters(
			'tlders_calc_estimate',
			array(
				'inputs'     => $in,
				'pageviews'  => (int) round( $pageviews ),
				'bandwidth'  => round( $bandwidth, 1 ),
				'storage'    => (int) ceil( $storage ),
				'peak'       => max( 1, $peak ),
				'plan'       => $plan,
				'plan_label' => $p[0],
				'host_type'  => $p[1],
				'ram'        => $ram,
				'vcpu'       => $vcpu,
				'price'      => array( $p[2], $p[3] ),
				'reasons'    => $reasons,
			),
			$in
		);
	}

	public static function size( float $gb ): string {
		return $gb >= 1000 ? number_format_i18n( $gb / 1024, 1 ) . ' TB' : number_format_i18n( $gb, $gb < 10 ? 1 : 0 ) . ' GB';
	}
}
