<?php
/**
 * Plugin Name:       TLDers Hosting Calculator
 * Plugin URI:        https://tlders.com/
 * Description:       Estimate hosting requirements and costs: bandwidth, storage, peak load, the right hosting type and matching providers. Shortcode: [tlders_hosting_calculator]
 * Version:           0.2.2
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  tlders-core
 * Author:            TLDers
 * License:           GPL-2.0-or-later
 * Text Domain:       tlders-hosting-calculator
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'tlders_core_loaded',
	static function (): void {
		if ( version_compare( TLDERS_CORE_VERSION, '0.4.0', '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Hosting Calculator needs TLDers Core 0.4.0 or newer. Please update TLDers Core.', 'tlders-hosting-calculator' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/src/Calculator.php';
		require_once __DIR__ . '/src/Module.php';
		( new TLDers\HostingCalc\Module( __FILE__ ) )->boot();
	},
	20 // After TLDers Hosting Affiliates, which supplies matching providers.
);

add_action(
	'admin_notices',
	static function (): void {
		if ( ! did_action( 'tlders_core_loaded' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Hosting Calculator requires the TLDers Core plugin.', 'tlders-hosting-calculator' ) . '</p></div>';
		}
	}
);
