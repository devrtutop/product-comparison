<?php
defined( 'ABSPATH' ) || exit;

final class RT_Compare_Plugin {

	public static function init(): void {
		RT_Compare_Ajax::init();
		RT_Compare_Frontend::init();

		add_action( 'init', [ __CLASS__, 'maybe_ensure_page' ], 20 );
		add_action( 'wp_login', [ __CLASS__, 'on_login' ], 10, 2 );
		add_action( 'user_register', [ __CLASS__, 'on_register' ] );
	}

	public static function maybe_ensure_page(): void {
		$page_id = 0;
		$page    = get_page_by_path( 'compare' );

		if ( $page instanceof WP_Post ) {
			$page_id = (int) $page->ID;
		} else {
			$page_id = rt_compare_ensure_page();
		}

		if ( $page_id && get_post_meta( $page_id, '_wp_page_template', true ) !== 'page-compare.php' ) {
			update_post_meta( $page_id, '_wp_page_template', 'page-compare.php' );
		}
	}

	/**
	 * @param string  $user_login Username.
	 * @param WP_User $user       User.
	 */
	public static function on_login( $user_login, $user ): void {
		unset( $user_login );

		if ( $user instanceof WP_User ) {
			RT_Compare_Store::merge_cookie_into_user( (int) $user->ID );
		}
	}

	public static function on_register( $user_id ): void {
		RT_Compare_Store::merge_cookie_into_user( (int) $user_id );
	}
}
