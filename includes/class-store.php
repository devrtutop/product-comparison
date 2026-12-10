<?php
defined( 'ABSPATH' ) || exit;

final class RT_Compare_Store {

	public const META_KEY  = '_rt_compare';
	public const COOKIE    = 'rt_compare';
	public const MAX_ITEMS = 4;

	/**
	 * Normalized IDs for this request.
	 *
	 * @var int[]|null
	 */
	private static $cache = null;

	/**
	 * ID => true lookup for has().
	 *
	 * @var array<int, true>|null
	 */
	private static $lookup = null;

	/**
	 * Product IDs for the current visitor (no extra DB query).
	 *
	 * @return int[]
	 */
	public static function ids(): array {
		if ( self::$cache !== null ) {
			return self::$cache;
		}

		self::$cache  = self::read_fresh();
		self::$lookup = null;

		return self::$cache;
	}

	/**
	 * Apply several add/remove operations against the latest stored list.
	 *
	 * @param int[] $add    Product IDs to add.
	 * @param int[] $remove Product IDs to remove.
	 * @return array{ids: int[], count: int, skipped: int}
	 */
	public static function sync( array $add, array $remove ): array {
		$ids     = self::read_fresh();
		$skipped = 0;

		foreach ( $add as $product_id ) {
			$catalog_id = self::catalog_product_id( (int) $product_id );
			if ( ! $catalog_id || in_array( $catalog_id, $ids, true ) ) {
				continue;
			}
			if ( count( $ids ) >= self::MAX_ITEMS ) {
				$skipped++;
				continue;
			}
			array_unshift( $ids, $catalog_id );
		}

		foreach ( $remove as $product_id ) {
			$catalog_id = self::catalog_product_id( (int) $product_id );
			if ( ! $catalog_id ) {
				$catalog_id = absint( $product_id );
			}
			$ids = array_values( array_diff( $ids, [ $catalog_id ] ) );
		}

		$ids = self::normalize( $ids );
		self::persist( $ids );
		self::$cache  = $ids;
		self::$lookup = array_fill_keys( $ids, true );

		return [
			'ids'     => $ids,
			'count'   => count( $ids ),
			'skipped' => $skipped,
		];
	}

	public static function has( int $product_id ): bool {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return false;
		}

		if ( self::$lookup === null ) {
			self::$lookup = array_fill_keys( self::ids(), true );
		}

		return isset( self::$lookup[ $product_id ] );
	}

	/**
	 * Add or remove a product. When $wanted is null, the ID is toggled.
	 *
	 * @return array{product_id: int, in: bool, ids: int[], count: int}|\WP_Error
	 */
	public static function toggle( int $product_id, ?bool $wanted = null ) {
		$product_id = self::catalog_product_id( $product_id );

		if ( ! $product_id ) {
			return new WP_Error(
				'rt_compare_invalid_product',
				__( 'This product cannot be added to compare.', 'rt-compare' )
			);
		}

		$ids    = self::read_fresh();
		$exists = in_array( $product_id, $ids, true );
		$wanted = $wanted === null ? ! $exists : $wanted;

		if ( $wanted && ! $exists && count( $ids ) >= self::MAX_ITEMS ) {
			return new WP_Error(
				'rt_compare_max',
				sprintf(
					/* translators: %d: maximum number of products */
					__( 'You can compare up to %d products.', 'rt-compare' ),
					self::MAX_ITEMS
				)
			);
		}

		$synced = $wanted
			? self::sync( [ $product_id ], [] )
			: self::sync( [], [ $product_id ] );

		return [
			'product_id' => $product_id,
			'in'         => $wanted,
			'ids'        => $synced['ids'],
			'count'      => $synced['count'],
		];
	}

	/**
	 * Visible product IDs for the compare page. Does not rewrite storage.
	 *
	 * @return int[]
	 */
	public static function published_ids(): array {
		$keep = [];

		foreach ( self::ids() as $id ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			if ( in_array( $product->get_status(), [ 'trash', 'auto-draft' ], true ) ) {
				continue;
			}
			$keep[] = $id;
		}

		return $keep;
	}

	/**
	 * Merge guest cookie IDs into the logged-in user list.
	 */
	public static function merge_cookie_into_user( int $user_id ): void {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return;
		}

		$merged = self::normalize(
			array_merge( self::cookie_ids(), self::user_ids( $user_id ) )
		);

		update_user_meta( $user_id, self::META_KEY, $merged );
		self::set_cookie( [] );
		self::$cache  = $merged;
		self::$lookup = array_fill_keys( $merged, true );
	}

	/**
	 * @return int[]
	 */
	private static function read_fresh(): array {
		if ( is_user_logged_in() ) {
			$user_id    = get_current_user_id();
			$user_ids   = self::user_ids( $user_id );
			$cookie_ids = self::cookie_ids();
			$ids        = self::normalize( array_merge( $cookie_ids, $user_ids ) );

			if ( $cookie_ids && $ids !== self::normalize( $user_ids ) ) {
				update_user_meta( $user_id, self::META_KEY, $ids );
			}

			return $ids;
		}

		return self::normalize( self::cookie_ids() );
	}

	/**
	 * @param int[] $ids Product IDs.
	 */
	private static function persist( array $ids ): void {
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), self::META_KEY, $ids );
		}

		self::set_cookie( $ids );
	}

	/**
	 * @return int[]
	 */
	private static function user_ids( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::META_KEY, true );

		return is_array( $stored ) ? $stored : [];
	}

	/**
	 * @return int[]
	 */
	private static function cookie_ids(): array {
		if ( empty( $_COOKIE[ self::COOKIE ] ) || ! is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return [];
		}

		$parts = explode( ',', wp_unslash( $_COOKIE[ self::COOKIE ] ) );

		return array_map( 'absint', $parts );
	}

	/**
	 * @param int[] $ids Product IDs.
	 */
	private static function set_cookie( array $ids ): void {
		$value   = implode( ',', array_map( 'absint', $ids ) );
		$expire  = $ids ? time() + ( MONTH_IN_SECONDS * 3 ) : time() - HOUR_IN_SECONDS;
		$path    = '/';
		$domain  = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';
		$options = [
			'expires'  => $expire,
			'path'     => $path,
			'domain'   => $domain,
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		];

		if ( $ids ) {
			$_COOKIE[ self::COOKIE ] = $value;
		} else {
			unset( $_COOKIE[ self::COOKIE ] );
			$value = '';
		}

		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $value, $options );
		}
	}

	/**
	 * Unique positive IDs, newest first, capped.
	 *
	 * @param mixed $ids Raw IDs.
	 * @return int[]
	 */
	private static function normalize( $ids ): array {
		if ( ! is_array( $ids ) ) {
			return [];
		}

		$clean = [];
		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( $id && ! isset( $clean[ $id ] ) ) {
				$clean[ $id ] = $id;
			}
		}

		return array_slice( array_values( $clean ), 0, self::MAX_ITEMS );
	}

	/**
	 * Resolve a request ID to a catalog product.
	 */
	private static function catalog_product_id( int $product_id ): int {
		$product_id = absint( $product_id );
		if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return 0;
		}

		$status = $product->get_status();
		if ( in_array( $status, [ 'trash', 'auto-draft' ], true ) ) {
			return 0;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent_id = (int) $product->get_parent_id();
			return $parent_id > 0 ? $parent_id : (int) $product->get_id();
		}

		return (int) $product->get_id();
	}
}
