<?php
namespace TLDers\HostingCalc;

defined( 'ABSPATH' ) || exit;

/**
 * Hosting requirement and cost estimate. Deliberately simple, explainable rules of thumb.
 */
final class Calculator {

	public static function site_types(): array {
		return array(
			'static'    => array( __( 'Static site / landing page', 'tlders-hosting-calculator' ), 1.0, 0.1 ),
			'blog'      => array( __( 'Blog or brochure site', 'tlders-hosting-calculator' ), 1.8, 0.6 ),
			'wordpress' => array( __( 'WordPress site with plugins', 'tlders-hosting-calculator' ), 2.2, 1.0 ),
			'shop'      => array( __( 'Online shop (WooCommerce etc.)', 'tlders-hosting-calculator' ), 2.8, 2.0 ),
			'app'       => array( __( 'Web app / SaaS', 'tlders-hosting-calculator' ), 1.5, 1.5 ),
		); // [ label, default page size MB, server load weight ]
	}

	public static function plan_types(): array {
		return array(
			'shared'    => array( __( 'Shared hosting', 'tlders-hosting-calculator' ), 'shared', 2, 12 ),
			'managed'   => array( __( 'Managed WordPress hosting', 'tlders-hosting-calculator' ), 'wordpress', 10, 35 ),
			'vps'       => array( __( 'VPS', 'tlders-hosting-calculator' ), 'vps', 15, 70 ),
			'cloud'     => array( __( 'Cloud hosting', 'tlders-hosting-calculator' ), 'cloud', 40, 200 ),
			'dedicated' => array( __( 'Dedicated server', 'tlders-hosting-calculator' ), 'dedicated', 100, 400 ),
		); // [ label, TLDers hosting type slug, typical min USD/mo, typical max USD/mo ]
	}

	/** Clamp and default the inputs. */
	public static function inputs( array $in ): array {
		$types = self::site_types();
		$type  = isset( $types[ $in['type'] ?? '' ] ) ? $in['type'] : 'wordpress';
		$num   = static fn( $v, $min, $max, $def ) => (float) ( is_numeric( $v ) ? max( $min, min( $max, (float) $v ) ) : $def );
		return array(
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
		$types = self::site_types();
		$grow  = 1 + $in['growth'] / 100;

		$pageviews = $in['visitors'] * $in['pages'];
		// Monthly transfer with 25% headroom, grown over a year.
		$bandwidth = $pageviews * $in['page_mb'] / 1024 * 1.25 * $grow;
		// Average simultaneous visitors at peak: 60 s per page view, peak traffic 5× the average.
		$peak = (int) ceil( $pageviews / ( 30 * 24 * 3600 ) * 60 * 5 * $grow );
		$load = $peak * $types[ $in['type'] ][2];
		// Storage: content + 2 GB per mailbox, grown, with 50% headroom; at least 5 GB.
		$storage = max( 5, ( $in['content'] + $in['email'] * 2 ) * $grow * 1.5 );

		$reasons = array();
		if ( $load < 8 && $bandwidth < 150 ) {
			$plan = in_array( $in['type'], array( 'wordpress', 'shop' ), true ) && $load >= 3 ? 'managed' : 'shared';
		} elseif ( $load < 25 && $bandwidth < 600 ) {
			$plan = in_array( $in['type'], array( 'wordpress', 'blog', 'shop' ), true ) ? 'managed' : 'vps';
		} elseif ( $load < 120 && $bandwidth < 3000 ) {
			$plan = 'vps';
		} elseif ( $load < 500 ) {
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

		$ram  = 'shared' === $plan ? null : max( 1, (int) ceil( 1 + $load / 15 ) );
		$vcpu = 'shared' === $plan ? null : max( 1, (int) ceil( $load / 30 ) );
		$p    = self::plan_types()[ $plan ];

		return array(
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
		);
	}

	public static function size( float $gb ): string {
		return $gb >= 1000 ? number_format_i18n( $gb / 1024, 1 ) . ' TB' : number_format_i18n( $gb, $gb < 10 ? 1 : 0 ) . ' GB';
	}
}
