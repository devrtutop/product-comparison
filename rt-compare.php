<?php
/**
 * Plugin Name:       RT Compare
 * Description:       Compare products from product cards and single product pages via AJAX.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            RT
 * Text Domain:       rt-compare
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.0
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'RT_COMPARE_VERSION' ) ) {
	return;
}

define( 'RT_COMPARE_VERSION', '1.0.0' );
define( 'RT_COMPARE_FILE', __FILE__ );
define( 'RT_COMPARE_DIR', __DIR__ );
define( 'RT_COMPARE_URL', plugin_dir_url( __FILE__ ) );

register_activation_hook(
	RT_COMPARE_FILE,
	static function () {
		rt_compare_ensure_page();
		flush_rewrite_rules();
	}
);

add_action( 'before_woocommerce_init', static function () {
	if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', RT_COMPARE_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', RT_COMPARE_FILE, true );
} );

add_action( 'plugins_loaded', static function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	require_once RT_COMPARE_DIR . '/includes/class-store.php';
	require_once RT_COMPARE_DIR . '/includes/class-ajax.php';
	require_once RT_COMPARE_DIR . '/includes/class-frontend.php';
	require_once RT_COMPARE_DIR . '/includes/class-plugin.php';

	RT_Compare_Plugin::init();
}, 20 );

/**
 * Create the public /compare/ page when missing.
 */
function rt_compare_ensure_page(): int {
	$page = get_page_by_path( 'compare' );
	if ( $page instanceof WP_Post ) {
		return (int) $page->ID;
	}

	$page_id = wp_insert_post(
		[
			'post_title'   => __( 'Compare', 'rt-compare' ),
			'post_name'    => 'compare',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_content' => '',
		],
		true
	);

	if ( is_wp_error( $page_id ) || ! $page_id ) {
		return 0;
	}

	update_post_meta( (int) $page_id, '_wp_page_template', 'page-compare.php' );

	return (int) $page_id;
}

/**
 * Current visitor compare product IDs.
 *
 * @return int[]
 */
function rt_compare_ids(): array {
	return class_exists( 'RT_Compare_Store', false ) ? RT_Compare_Store::ids() : [];
}

/**
 * Whether a product is in the current visitor compare list.
 *
 * @param int $product_id Product ID.
 */
function rt_compare_has( int $product_id ): bool {
	return class_exists( 'RT_Compare_Store', false ) && RT_Compare_Store::has( $product_id );
}

/**
 * Public compare page URL.
 */
function rt_compare_url(): string {
	return class_exists( 'RT_Compare_Frontend', false ) ? RT_Compare_Frontend::page_url() : '';
}

/**
 * Toggle button markup.
 *
 * @param int   $product_id Product ID.
 * @param array $args       {
 *     @type string $class      Extra CSS classes.
 *     @type bool   $show_label Whether to print a visible label.
 * }
 */
function rt_compare_button( int $product_id, array $args = [] ): void {
	if ( class_exists( 'RT_Compare_Frontend', false ) ) {
		RT_Compare_Frontend::render_button( $product_id, $args );
	}
}

/**
 * Compare table for the theme page template.
 */
function rt_compare_render(): void {
	if ( class_exists( 'RT_Compare_Frontend', false ) ) {
		RT_Compare_Frontend::render_page();
	}
}
