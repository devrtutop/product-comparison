<?php
defined( 'ABSPATH' ) || exit;

final class RT_Compare_Ajax {

	public const ACTION     = 'rt_compare_set';
	public const REST_NS    = 'rt-compare/v1';
	public const REST_ROUTE = '/item';
	public const REST_SYNC  = '/sync';
	public const REST_LIST  = '/products';

	public static function init(): void {
		add_action( 'wp_ajax_' . self::ACTION, [ __CLASS__, 'handle' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, [ __CLASS__, 'handle' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'register_rest' ] );
	}

	public static function url(): string {
		return admin_url( 'admin-ajax.php' );
	}

	public static function rest_url(): string {
		return rest_url( self::REST_NS . self::REST_ROUTE );
	}

	public static function sync_url(): string {
		return rest_url( self::REST_NS . self::REST_SYNC );
	}

	public static function products_url(): string {
		return rest_url( self::REST_NS . self::REST_LIST );
	}

	public static function register_rest(): void {
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE,
			[
				'methods'             => 'POST',
				'callback'            => [ __CLASS__, 'rest_item' ],
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			self::REST_NS,
			self::REST_SYNC,
			[
				'methods'             => 'POST',
				'callback'            => [ __CLASS__, 'rest_sync' ],
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			self::REST_NS,
			self::REST_LIST,
			[
				'methods'             => 'GET',
				'callback'            => [ __CLASS__, 'rest_products' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_sync( $request ) {
		$add    = self::int_list( $request->get_param( 'add' ) );
		$remove = self::int_list( $request->get_param( 'remove' ) );
		$result = RT_Compare_Store::sync( $add, $remove );

		return rest_ensure_response(
			[
				'success' => true,
				'data'    => [
					'ids'     => array_values( array_map( 'intval', $result['ids'] ) ),
					'count'   => (int) $result['count'],
					'skipped' => (int) $result['skipped'],
					'max'     => RT_Compare_Store::MAX_ITEMS,
					'items'   => RT_Compare_Frontend::bar_items( $result['ids'] ),
				],
			]
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_products( $request ) {
		$ids = self::int_list( $request->get_param( 'ids' ) );
		if ( ! $ids ) {
			$ids = RT_Compare_Store::published_ids();
		}

		return rest_ensure_response(
			[
				'success' => true,
				'data'    => [
					'items' => RT_Compare_Frontend::bar_items( $ids ),
				],
			]
		);
	}

	/**
	 * @param mixed $value Raw list.
	 * @return int[]
	 */
	private static function int_list( $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'absint', $value ) ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_item( $request ) {
		$product_id = absint( $request->get_param( 'productId' ) );
		$wanted     = $request->get_param( 'inCompare' );
		$wanted     = filter_var( $wanted, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );

		return rest_ensure_response( self::payload( $product_id, $wanted ) );
	}

	public static function handle(): void {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			self::respond(
				false,
				[
					'code'    => 'invalid_nonce',
					'message' => __( 'Please refresh the page and try again.', 'rt-compare' ),
				]
			);
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$wanted     = true;

		if ( isset( $_POST['set'] ) && $_POST['set'] !== '' ) {
			$wanted = (string) wp_unslash( $_POST['set'] ) === '1';
		}

		self::respond_from_result( $product_id, $wanted );
	}

	/**
	 * @return array{success: bool, data: array<string, mixed>}
	 */
	private static function payload( int $product_id, ?bool $wanted ): array {
		$result = RT_Compare_Store::toggle( $product_id, $wanted === null ? true : $wanted );

		if ( is_wp_error( $result ) ) {
			return [
				'success' => false,
				'data'    => [
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
					'ids'     => array_values( array_map( 'intval', RT_Compare_Store::ids() ) ),
					'count'   => count( RT_Compare_Store::ids() ),
					'max'     => RT_Compare_Store::MAX_ITEMS,
				],
			];
		}

		return [
			'success' => true,
			'data'    => [
				'productId' => (int) $result['product_id'],
				'inCompare' => ! empty( $result['in'] ),
				'ids'       => array_values( array_map( 'intval', $result['ids'] ) ),
				'count'     => (int) $result['count'],
				'max'       => RT_Compare_Store::MAX_ITEMS,
				'items'     => RT_Compare_Frontend::bar_items( $result['ids'] ),
			],
		];
	}

	private static function respond_from_result( int $product_id, ?bool $wanted ): void {
		$payload = self::payload( $product_id, $wanted );
		self::respond( $payload['success'], $payload['data'] );
	}

	/**
	 * @param array<string, mixed> $data Payload.
	 */
	private static function respond( bool $success, array $data ): void {
		wp_send_json(
			[
				'success' => $success,
				'data'    => $data,
			]
		);
	}
}
